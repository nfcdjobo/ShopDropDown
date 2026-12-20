<?php

namespace App\Services\VisitorTracking;

use App\Models\Product;
use App\Models\User;
use App\Models\VisitorDevice;
use App\Models\VisitorEvent;
use App\Models\VisitorPageView;
use App\Models\VisitorSession;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enregistre les appareils, visites, pages vues et actions des visiteurs.
 *
 * Côté serveur    : chaque page affichée (avec le produit pour une fiche produit, la recherche tapée)
 *                   et les actions panier (ajout, quantité, retrait) via le middleware TrackVisitor.
 * Côté navigateur : temps passé et défilement de chaque page, ouverture d'un produit, clics et choix
 *                   d'options sur la fiche produit, via public/js/visitor-tracker.js (envoi à /vt/collect).
 *
 * Jamais suivi : administrateurs connectés. Jamais lu : ce que le visiteur tape dans les formulaires.
 */
class VisitorTracker
{
    /** Événements acceptés depuis le navigateur */
    public const CLIENT_EVENTS = ['page_load', 'page_leave', 'product_open', 'product_action', 'product_option'];

    public function __construct(private readonly UserAgentParser $parser)
    {
    }

    /*
    |--------------------------------------------------------------------------
    | Qui est suivi
    |--------------------------------------------------------------------------
    */

    public function enabled(): bool
    {
        return (bool) config('visitor_tracking.enabled', true);
    }

    public function isExcludedUser(?User $user): bool
    {
        return $user !== null && $user->isAdmin();
    }

    public function shouldTrackRequest(Request $request): bool
    {
        if (! $this->enabled() || $request->isMethod('OPTIONS')) {
            return false;
        }

        // Pré-chargements du navigateur : ce ne sont pas de vraies visites
        $purpose = strtolower((string) ($request->header('Sec-Purpose') ?? $request->header('Purpose') ?? $request->header('X-Moz')));
        if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender')) {
            return false;
        }

        $routeName = $request->route()?->getName();
        if ($routeName && in_array($routeName, config('visitor_tracking.ignored_routes', []), true)) {
            return false;
        }

        foreach (config('visitor_tracking.ignored_paths', []) as $pattern) {
            if ($request->is($pattern)) {
                return false;
            }
        }

        return ! $this->isExcludedUser($request->user());
    }

    /*
    |--------------------------------------------------------------------------
    | Requête serveur (middleware)
    |--------------------------------------------------------------------------
    */

    /**
     * Enregistre la requête et, pour une page HTML, injecte le script de suivi.
     */
    public function trackRequest(Request $request, Response $response, float $startedAt): void
    {
        $isPage = $this->isPageView($request, $response);
        $cartAction = $isPage ? null : $this->cartAction($request, $response);

        // Seules les pages et les actions panier sont enregistrées côté serveur
        if (! $isPage && ! $cartAction) {
            return;
        }

        $now = now();
        $user = $request->user();

        [$device, $isNew] = $this->resolveDevice($request, $user, $now);
        [$session, $isNewSession] = $this->resolveSession($device, $request, $user, $now);

        if ($isPage) {
            $pageView = $this->createPageView($device, $session, $request, $response, $user, $startedAt, $now);
            $this->injectScript($response, $pageView);
        } else {
            $this->createCartEvent($device, $session, $request, $cartAction, $now);
        }

        // Cookie posé à la 1re visite, puis renouvelé à chaque nouvelle visite
        if (($isNew || $isNewSession) && ! $device->is_bot) {
            $response->headers->setCookie($this->makeCookie($device->visitor_key));
        }
    }

    /**
     * @return array{0: VisitorDevice, 1: bool}
     */
    public function resolveDevice(Request $request, ?User $user, Carbon $now): array
    {
        $ua = substr((string) $request->userAgent(), 0, 1000);
        $parsed = $this->parser->parse($ua);

        // Les robots n'acceptent pas les cookies : on les reconnaît à leur User-Agent + IP
        $key = $parsed['is_bot']
            ? 'bot:' . substr(hash('sha256', $ua . '|' . $request->ip()), 0, 40)
            : $this->cookieKey($request);

        $device = $key ? VisitorDevice::where('visitor_key', $key)->first() : null;
        $isNew = false;

        if (! $device) {
            $isNew = true;
            $device = new VisitorDevice([
                'visitor_key'   => $key ?: (string) Str::uuid(),
                'first_ip'      => $request->ip(),
                'first_seen_at' => $now,
            ]);
        }

        if ($isNew || $device->user_agent !== $ua) {
            $device->fill(['user_agent' => $ua] + $this->keepClientHints($device, $parsed));
        }

        $device->last_ip = $request->ip();
        $device->last_seen_at = $now;
        $device->country = $this->country($request) ?? $device->country;

        if ($user) {
            $device->user_id = $user->getKey();
        }

        $device->save();

        return [$device, $isNew];
    }

    /**
     * @return array{0: VisitorSession, 1: bool}
     */
    public function resolveSession(VisitorDevice $device, Request $request, ?User $user, Carbon $now): array
    {
        $timeout = (int) config('visitor_tracking.session_timeout_minutes', 30);

        $session = VisitorSession::where('visitor_device_id', $device->id)
            ->where('last_activity_at', '>=', $now->copy()->subMinutes($timeout))
            ->latest('last_activity_at')
            ->first();

        if ($session) {
            $session->last_activity_at = $now;
            if ($user && ! $session->user_id) {
                $session->user_id = $user->getKey();
            }
            $session->save();

            return [$session, false];
        }

        $referrer = $this->externalReferrer($request);

        $session = VisitorSession::create([
            'visitor_device_id' => $device->id,
            'user_id'           => $user?->getKey(),
            'ip'                => $request->ip(),
            'landing_path'      => Str::limit('/' . ltrim($request->path(), '/'), 2040, ''),
            'referrer'          => $referrer ? Str::limit($referrer, 2040, '') : null,
            'referrer_host'     => $referrer ? parse_url($referrer, PHP_URL_HOST) : null,
            'utm_source'        => $this->limitedQuery($request, 'utm_source'),
            'utm_medium'        => $this->limitedQuery($request, 'utm_medium'),
            'utm_campaign'      => $this->limitedQuery($request, 'utm_campaign'),
            'utm_term'          => $this->limitedQuery($request, 'utm_term'),
            'utm_content'       => $this->limitedQuery($request, 'utm_content'),
            'started_at'        => $now,
            'last_activity_at'  => $now,
        ]);

        $device->increment('visits_count');

        return [$session, true];
    }

    public function isPageView(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || $request->ajax() || $request->expectsJson()) {
            return false;
        }

        // Requête fetch() d'un fragment HTML : pas une page
        $dest = $request->header('Sec-Fetch-Dest');
        if ($dest !== null && ! in_array($dest, ['document', 'iframe'], true)) {
            return false;
        }

        if ($response->isRedirection()) {
            return false;
        }

        return str_contains((string) $response->headers->get('Content-Type'), 'text/html');
    }

    private function createPageView(
        VisitorDevice $device,
        VisitorSession $session,
        Request $request,
        Response $response,
        ?User $user,
        float $startedAt,
        Carbon $now,
    ): VisitorPageView {
        $pageView = VisitorPageView::create([
            'visitor_session_id' => $session->id,
            'visitor_device_id'  => $device->id,
            'user_id'            => $user?->getKey(),
            'method'             => 'GET',
            'path'               => Str::limit($this->safePath($request), 2040, ''),
            'query'              => Str::limit($this->safeQueryString($request), 2040, '') ?: null,
            'route_name'         => $request->route()?->getName(),
            'product_id'         => $this->productOfRoute($request),
            'search_term'        => $this->searchTerm($request),
            'status_code'        => $response->getStatusCode(),
            'referrer'           => Str::limit((string) $request->headers->get('referer'), 2040, '') ?: null,
            'server_time_ms'     => (int) round((microtime(true) - $startedAt) * 1000),
            'created_at'         => $now,
            'updated_at'         => $now,
        ]);

        $device->increment('page_views_count');
        $session->increment('page_views_count');

        return $pageView;
    }

    /**
     * Action panier visée par la requête : ['type' => add_to_cart|cart_update|cart_remove, 'product_id' => …, 'quantity' => …]
     */
    private function cartAction(Request $request, Response $response): ?array
    {
        if ($response->getStatusCode() >= 400) {
            return null; // refusée (stock, validation…)
        }

        $route = $request->route()?->getName();

        if ($route === 'cart.store') {
            $productId = $request->input('product_id');

            return is_string($productId) && Str::isUuid($productId)
                ? ['type' => 'add_to_cart', 'product_id' => $productId, 'quantity' => max(1, (int) $request->input('quantity', 1))]
                : null;
        }

        if ($route === 'cart.update' || $route === 'cart.destroy') {
            $item = $request->route('item');
            $productId = $item instanceof Model ? $item->getAttribute('product_id') : null;

            return $productId ? [
                'type'       => $route === 'cart.update' ? 'cart_update' : 'cart_remove',
                'product_id' => $productId,
                'quantity'   => $route === 'cart.update' ? (int) $request->input('quantity') : null,
            ] : null;
        }

        return null;
    }

    private function createCartEvent(VisitorDevice $device, VisitorSession $session, Request $request, array $action, Carbon $now): void
    {
        // Rattache l'action à la page d'où elle vient (en-tête Referer)
        $pageViewId = null;
        $referer = (string) $request->headers->get('referer');
        if ($referer !== '' && parse_url($referer, PHP_URL_HOST) === $request->getHost()) {
            $refPath = '/' . ltrim((string) parse_url($referer, PHP_URL_PATH), '/');
            $pageViewId = VisitorPageView::where('visitor_session_id', $session->id)
                ->where('path', $refPath)
                ->latest('created_at')
                ->value('id');
        }

        $productExists = Product::whereKey($action['product_id'])->exists();

        VisitorEvent::create([
            'visitor_page_view_id' => $pageViewId,
            'visitor_session_id'   => $session->id,
            'visitor_device_id'    => $device->id,
            'product_id'           => $productExists ? $action['product_id'] : null,
            'source'               => 'server',
            'type'                 => $action['type'],
            'data'                 => array_filter(['quantity' => $action['quantity']]),
            'occurred_at'          => $now,
        ]);

        $device->increment('events_count');
        $session->increment('events_count');
        if ($pageViewId) {
            VisitorPageView::whereKey($pageViewId)->increment('events_count');
        }
    }

    /** Produit de la fiche produit affichée. */
    private function productOfRoute(Request $request): ?string
    {
        if ($request->route()?->getName() !== 'products.show') {
            return null;
        }

        $product = $request->route('product');

        return $product instanceof Product ? $product->getKey() : null;
    }

    private function searchTerm(Request $request): ?string
    {
        $q = $request->query('q');
        if (! is_string($q)) {
            return null;
        }
        $q = trim(mb_strtolower(preg_replace('/\s+/', ' ', $q)));

        return $q !== '' ? Str::limit($q, 95, '') : null;
    }

    private function injectScript(Response $response, VisitorPageView $pageView): void
    {
        $content = $response->getContent();
        if (! is_string($content)) {
            return;
        }

        $pos = strripos($content, '</body>');
        if ($pos === false) {
            return;
        }

        $file = public_path('js/visitor-tracker.js');
        $version = is_file($file) ? filemtime($file) : 1;

        $tag = sprintf(
            '<script src="%s" data-pv="%s" data-endpoint="%s" data-flush="%d" data-product-prefix="%s" data-product-page="%d" defer></script>',
            e(asset('js/visitor-tracker.js') . '?v=' . $version),
            e($pageView->id),
            e(route('visitor-tracking.collect', absolute: false)),
            (int) config('visitor_tracking.client.flush_interval_ms', 5000),
            e($this->productPathPrefix()),
            $pageView->product_id ? 1 : 0,
        );

        $response->setContent(substr($content, 0, $pos) . $tag . "\n" . substr($content, $pos));
        $response->headers->remove('Content-Length');
    }

    /*
    |--------------------------------------------------------------------------
    | Événements du navigateur (/vt/collect)
    |--------------------------------------------------------------------------
    */

    /**
     * @param  array<string, mixed>  $payload
     * @return int nombre d'événements enregistrés
     */
    public function recordClientBatch(Request $request, array $payload): int
    {
        if (! $this->enabled() || $this->isExcludedUser($request->user())) {
            return 0;
        }

        $key = $this->cookieKey($request);
        $pvId = $payload['pv'] ?? null;
        if (! $key || ! is_string($pvId) || ! Str::isUuid($pvId)) {
            return 0;
        }

        $pageView = VisitorPageView::with(['device', 'session'])->find($pvId);
        if (! $pageView || $pageView->device?->visitor_key !== $key) {
            return 0; // la page n'appartient pas à cet appareil
        }

        $now = now();
        $device = $pageView->device;
        $session = $pageView->session;

        if (is_array($payload['device'] ?? null)) {
            $this->updateDeviceFromClient($device, $payload['device']);
        }
        if (is_array($payload['page'] ?? null)) {
            $this->updatePageFromClient($pageView, $payload['page']);
        }

        $events = array_slice(is_array($payload['events'] ?? null) ? $payload['events'] : [], 0, (int) config('visitor_tracking.max_events_per_request', 100));
        $rows = [];
        $minTime = $pageView->created_at->copy()->subMinutes(5);
        $slugs = [];

        foreach ($events as $event) {
            $type = is_array($event) && is_string($event['t'] ?? null) ? $event['t'] : null;
            if (! in_array($type, self::CLIENT_EVENTS, true)) {
                continue;
            }

            // Produit visé : la fiche affichée, ou le produit ouvert depuis une carte / un lien
            $productId = null;
            $data = null;
            if ($type === 'product_open') {
                $slug = is_array($event['d'] ?? null) && is_string($event['d']['slug'] ?? null) ? Str::limit($event['d']['slug'], 250, '') : null;
                if (! $slug) {
                    continue;
                }
                $productId = $slugs[$slug] ??= Product::where('slug', $slug)->value('id');
                if (! $productId) {
                    continue;
                }
            } elseif (in_array($type, ['product_action', 'product_option'], true)) {
                $productId = $pageView->product_id;
                if (! $productId) {
                    continue;
                }
            } elseif (is_array($event['d'] ?? null)) {
                $data = array_filter([
                    'navigation'  => is_string($event['d']['navigation'] ?? null) ? Str::limit($event['d']['navigation'], 20, '') : null,
                    'duration_ms' => is_numeric($event['d']['duration_ms'] ?? null) ? (int) $event['d']['duration_ms'] : null,
                    'max_scroll'  => is_numeric($event['d']['max_scroll'] ?? null) ? min(100, (int) $event['d']['max_scroll']) : null,
                ], fn ($v) => $v !== null);
            }

            $occurred = $now;
            if (is_numeric($event['ts'] ?? null)) {
                $ts = Carbon::createFromTimestampMs((int) $event['ts']);
                if ($ts->between($minTime, $now->copy()->addMinute())) {
                    $occurred = $ts;
                }
            }

            $rows[] = [
                'visitor_page_view_id' => $pageView->id,
                'visitor_session_id'   => $session->id,
                'visitor_device_id'    => $device->id,
                'product_id'           => $productId,
                'source'               => 'client',
                'type'                 => $type,
                'target'               => null,
                'label'                => is_scalar($event['l'] ?? null) ? Str::limit(trim((string) $event['l']), 250, '') ?: null : null,
                'data'                 => $data ? json_encode($data) : null,
                'page_time_ms'         => is_numeric($event['pt'] ?? null) ? max(0, min(2_000_000_000, (int) $event['pt'])) : null,
                'occurred_at'          => $occurred->format('Y-m-d H:i:s.v'),
                'created_at'           => $now->format('Y-m-d H:i:s'),
            ];
        }

        DB::transaction(function () use ($rows, $pageView, $session, $device, $now) {
            foreach (array_chunk($rows, 50) as $chunk) {
                VisitorEvent::insert($chunk);
            }

            $count = count($rows);
            if ($count > 0) {
                $pageView->increment('events_count', $count);
                $device->increment('events_count', $count, ['last_seen_at' => $now]);
                $session->increment('events_count', $count, ['last_activity_at' => $now]);
            }
        });

        return count($rows);
    }

    /** @param array<string, mixed> $info */
    private function updateDeviceFromClient(VisitorDevice $device, array $info): void
    {
        $int = fn ($v, $max = 65535) => is_numeric($v) ? max(0, min($max, (int) $v)) : null;
        $str = fn ($v, $len) => is_scalar($v) && $v !== '' ? Str::limit((string) $v, $len, '') : null;

        $values = array_filter([
            'language'        => $str($info['language'] ?? null, 35),
            'languages'       => is_array($info['languages'] ?? null) ? Str::limit(implode(',', array_filter($info['languages'], 'is_string')), 250, '') : null,
            'timezone'        => $str($info['timezone'] ?? null, 64),
            'screen_width'    => $int($info['screen_w'] ?? null),
            'screen_height'   => $int($info['screen_h'] ?? null),
            'pixel_ratio'     => is_numeric($info['dpr'] ?? null) ? round(min(99, (float) $info['dpr']), 2) : null,
            'color_depth'     => $int($info['color_depth'] ?? null, 64),
            'touch'           => isset($info['touch']) ? (bool) $info['touch'] : null,
            'memory_gb'       => is_numeric($info['memory'] ?? null) ? round(min(999, (float) $info['memory']), 2) : null,
            'cpu_cores'       => $int($info['cores'] ?? null, 1024),
            'connection_type' => $str($info['connection'] ?? null, 20),
            'platform'        => $str($info['platform'] ?? null, 60),
            'is_pwa'          => isset($info['pwa']) ? (bool) $info['pwa'] : null,
        ], fn ($v) => $v !== null);

        // Client Hints (Chrome / Android) : modèle exact et version réelle du système
        $model = $str($info['model'] ?? null, 120);
        if ($model && ! $device->device_model) {
            $values['device_model'] = $model;
            $values['device_brand'] = $device->device_brand ?? $this->parser->brandFromModel($model);
        }
        if ($v = $str($info['platform_version'] ?? null, 40)) {
            if ($device->os_name === 'Android' || $device->os_name === 'macOS') {
                $values['os_version'] = $v;
            }
            if ($device->os_name === 'Windows') {
                $values['os_version'] = ((int) $v >= 13) ? '11' : '10';
            }
        }

        $values['client_info'] = $this->sanitizeData($info);

        $device->fill($values)->save();
    }

    /** @param array<string, mixed> $page */
    private function updatePageFromClient(VisitorPageView $pageView, array $page): void
    {
        $int = fn ($v, $max) => is_numeric($v) ? max(0, min($max, (int) $v)) : null;

        if (is_string($page['title'] ?? null) && $page['title'] !== '') {
            $pageView->title = Str::limit(html_entity_decode($page['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'), 250, '');
        }
        if (($v = $int($page['load_ms'] ?? null, 600_000)) !== null) {
            $pageView->load_time_ms = $v;
        }
        if (($v = $int($page['duration_ms'] ?? null, 2_000_000_000)) !== null) {
            $pageView->duration_ms = max((int) $pageView->duration_ms, $v);
        }
        if (($v = $int($page['max_scroll'] ?? null, 100)) !== null) {
            $pageView->max_scroll_percent = max((int) $pageView->max_scroll_percent, $v);
        }
        if (($v = $int($page['vw'] ?? null, 65535)) !== null) {
            $pageView->viewport_width = $v;
        }
        if (($v = $int($page['vh'] ?? null, 65535)) !== null) {
            $pageView->viewport_height = $v;
        }

        if ($pageView->isDirty()) {
            $pageView->save();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Outils
    |--------------------------------------------------------------------------
    */

    /** Début du chemin des fiches produit, ex. « /v3dz-k8m/ » */
    private function productPathPrefix(): string
    {
        $path = route('products.show', ['product' => '__slug__'], false);

        return substr($path, 0, (int) strpos($path, '__slug__'));
    }

    public function cookieKey(Request $request): ?string
    {
        $value = $request->cookie(config('visitor_tracking.cookie.name', 'ads_vid'));

        return is_string($value) && Str::isUuid($value) ? $value : null;
    }

    public function makeCookie(string $key): \Symfony\Component\HttpFoundation\Cookie
    {
        return Cookie::make(
            config('visitor_tracking.cookie.name', 'ads_vid'),
            $key,
            (int) config('visitor_tracking.cookie.minutes', 60 * 24 * 730),
            '/',
            config('session.domain'),
            config('session.secure'),
            true,
            false,
            'lax',
        );
    }

    /** Garde le modèle obtenu par Client Hints si le User-Agent ne le donne plus. */
    private function keepClientHints(VisitorDevice $device, array $parsed): array
    {
        if ($parsed['device_model'] === null && $device->device_model) {
            unset($parsed['device_model'], $parsed['device_brand']);
        }

        return $parsed;
    }

    private function country(Request $request): ?string
    {
        // Renseigné si le site passe derrière Cloudflare (ou un proxy qui ajoute ces en-têtes)
        $c = $request->header('CF-IPCountry') ?? $request->header('X-Country-Code');

        return is_string($c) && preg_match('/^[A-Z]{2}$/i', $c) && strtoupper($c) !== 'XX' ? strtoupper($c) : null;
    }

    private function externalReferrer(Request $request): ?string
    {
        $ref = (string) $request->headers->get('referer');
        if ($ref === '') {
            return null;
        }

        return parse_url($ref, PHP_URL_HOST) === $request->getHost() ? null : $ref;
    }

    private function limitedQuery(Request $request, string $key): ?string
    {
        $v = $request->query($key);

        return is_string($v) && $v !== '' ? Str::limit($v, 115, '') : null;
    }

    /** Chemin de la requête, avec les jetons de l'URL masqués (ex. lien de réinitialisation). */
    public function safePath(Request $request): string
    {
        $path = '/' . ltrim($request->path(), '/');
        $route = $request->route();

        if ($route) {
            foreach ($route->parameters() as $name => $value) {
                if ($this->isMaskedKey($name) && is_string($value) && $value !== '') {
                    $path = str_replace($value, '[masqué]', $path);
                }
            }
        }

        return $path;
    }

    public function safeQueryString(Request $request): string
    {
        $query = $request->query();
        if (! is_array($query) || $query === []) {
            return '';
        }

        array_walk_recursive($query, function (&$v, $k) {
            if ($this->isMaskedKey((string) $k)) {
                $v = '[masqué]';
            }
        });

        return http_build_query($query);
    }


    public function isMaskedKey(string $key): bool
    {
        $key = strtolower($key);

        if (in_array($key, config('visitor_tracking.masked_keys', []), true)) {
            return true;
        }

        return str_contains($key, 'password') || str_contains($key, 'token') || str_contains($key, 'otp');
    }


    /** Nettoie récursivement les données envoyées par le navigateur. */
    private function sanitizeData(array $data, int $depth = 0): array
    {
        $clean = [];
        foreach (array_slice($data, 0, 40, true) as $k => $v) {
            $k = Str::limit((string) $k, 60, '');
            if ($this->isMaskedKey($k)) {
                $clean[$k] = '[masqué]';
            } elseif (is_array($v)) {
                $clean[$k] = $depth < 3 ? $this->sanitizeData($v, $depth + 1) : '[…]';
            } elseif (is_string($v)) {
                $clean[$k] = Str::limit($v, 500);
            } elseif (is_scalar($v) || $v === null) {
                $clean[$k] = $v;
            }
        }

        return $clean;
    }
}
