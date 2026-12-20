<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\VisitorDevice;
use App\Models\VisitorEvent;
use App\Models\VisitorPageView;
use App\Models\VisitorSession;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Back-office : statistiques des visiteurs, centrées sur les produits.
 *
 * index()   → chiffres clés, produits les plus vus / cliqués / ajoutés au panier, pages les plus visitées
 *             (temps passé, défilement), recherches, appareils, liste des visiteurs
 * product() → un produit : vues, clics, ajouts au panier, ce qui est cliqué sur sa fiche, visiteurs récents
 * show()    → un visiteur : son appareil et son parcours page par page
 *
 * Les robots (moteurs de recherche, aperçus de liens) sont exclus des statistiques.
 */
class VisitorController extends Controller
{
    private const PERIODS = [
        'today' => "Aujourd'hui",
        '7d'    => '7 jours',
        '30d'   => '30 jours',
        '90d'   => '90 jours',
    ];

    /** Nom lisible des pages de la boutique (nom de route → libellé) */
    public const PAGE_LABELS = [
        'home'                     => 'Accueil / catalogue',
        'products.show'            => 'Fiches produit',
        'cart.index'               => 'Panier',
        'checkout.index'           => 'Finaliser la commande',
        'checkout.two-factor.show' => 'Code de connexion (client)',
        'customer.dashboard'       => 'Mon compte',
        'customer.orders.index'    => 'Mes commandes',
        'customer.orders.show'     => 'Détail d\'une commande',
        'customer.profile.edit'    => 'Mon profil',
        'password.change'          => 'Changement de mot de passe',
        'admin.login'              => 'Connexion back-office (non connecté)',
        'admin.two-factor.show'    => 'Code de connexion back-office',
    ];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'period' => ['nullable', 'in:today,7d,30d,90d'],
            'sort'   => ['nullable', 'in:views,clicks,cart,time'],
            'type'   => ['nullable', 'in:mobile,tablet,desktop,tv,bot'],
            'q'      => ['nullable', 'string', 'max:100'],
            'who'    => ['nullable', 'in:customers,anonymous'],
        ]);

        $period = $filters['period'] ?? '7d';
        $sort = $filters['sort'] ?? 'views';
        $since = $this->since($period);

        // ── Chiffres clés ───────────────────────────────────────────────────
        $pages = $this->humanPageViews($since);

        $sessionTimes = DB::query()->fromSub(
            (clone $pages)->select('pv.visitor_session_id', DB::raw('sum(coalesce(pv.duration_ms, 0)) as total'))->groupBy('pv.visitor_session_id'),
            't'
        );

        $stats = [
            'visitors'      => (clone $pages)->distinct()->count('pv.visitor_device_id'),
            'new_visitors'  => VisitorDevice::where('is_bot', false)->where('first_seen_at', '>=', $since)->count(),
            'visits'        => (clone $pages)->distinct()->count('pv.visitor_session_id'),
            'page_views'    => (clone $pages)->count(),
            'avg_visit_ms'  => (int) $sessionTimes->avg('total'),
            'avg_page_ms'   => (int) (clone $pages)->whereNotNull('pv.duration_ms')->avg('pv.duration_ms'),
            'avg_scroll'    => (int) round((float) (clone $pages)->whereNotNull('pv.max_scroll_percent')->avg('pv.max_scroll_percent')),
            'product_views' => (clone $pages)->whereNotNull('pv.product_id')->count(),
            'add_to_cart'   => $this->humanEvents($since)->where('e.type', 'add_to_cart')->count(),
        ];
        $stats['pages_per_visit'] = $stats['visits'] > 0 ? round($stats['page_views'] / $stats['visits'], 1) : 0;

        // ── Produits ────────────────────────────────────────────────────────
        $products = $this->productStats($since, $sort, 25);

        // ── Pages les plus visitées ─────────────────────────────────────────
        $pageStats = (clone $pages)
            ->select(
                'pv.route_name',
                DB::raw('count(*) as views'),
                DB::raw('count(distinct pv.visitor_device_id) as visitors'),
                DB::raw('avg(pv.duration_ms) as avg_ms'),
                DB::raw('avg(pv.max_scroll_percent) as avg_scroll'),
            )
            ->groupBy('pv.route_name')
            ->orderByDesc('views')
            ->limit(12)
            ->get()
            ->map(fn ($r) => [
                'label'      => self::PAGE_LABELS[$r->route_name] ?? ($r->route_name ? 'Autre page' : 'Page introuvable / autre'),
                'views'      => (int) $r->views,
                'visitors'   => (int) $r->visitors,
                'avg_ms'     => $r->avg_ms !== null ? (int) $r->avg_ms : null,
                'avg_scroll' => $r->avg_scroll !== null ? (int) round($r->avg_scroll) : null,
            ]);

        // ── Recherches ──────────────────────────────────────────────────────
        $searches = (clone $pages)
            ->whereNotNull('pv.search_term')
            ->select('pv.search_term', DB::raw('count(*) as total'))
            ->groupBy('pv.search_term')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        // ── Appareils et provenance ─────────────────────────────────────────
        $activeDevices = VisitorDevice::where('is_bot', false)->where('last_seen_at', '>=', $since);
        $breakdown = [
            'Type d\'appareil' => $this->countBy(clone $activeDevices, 'device_type', [
                'mobile' => 'Mobile', 'tablet' => 'Tablette', 'desktop' => 'Ordinateur', 'tv' => 'TV',
            ]),
            'Système'      => $this->countBy(clone $activeDevices, 'os_name'),
            'Navigateur'   => $this->countBy(clone $activeDevices, 'browser_name'),
            'Marque'       => $this->countBy(clone $activeDevices, 'device_brand'),
        ];

        $topReferrers = VisitorSession::select('referrer_host', DB::raw('count(*) as visits'))
            ->where('started_at', '>=', $since)
            ->whereNotNull('referrer_host')
            ->groupBy('referrer_host')
            ->orderByDesc('visits')
            ->limit(8)
            ->get();

        $bots = VisitorDevice::where('is_bot', true)->where('last_seen_at', '>=', $since)->count();

        // ── Liste des visiteurs ─────────────────────────────────────────────
        $devices = VisitorDevice::with('user')
            ->where('last_seen_at', '>=', $since)
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('device_type', $type))
            ->when(! isset($filters['type']), fn ($q) => $q->where('is_bot', false))
            ->when(($filters['who'] ?? null) === 'customers', fn ($q) => $q->whereNotNull('user_id'))
            ->when(($filters['who'] ?? null) === 'anonymous', fn ($q) => $q->whereNull('user_id'))
            ->when($filters['q'] ?? null, function ($q, $search) {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('last_ip', 'ilike', $like)
                        ->orWhere('device_model', 'ilike', $like)
                        ->orWhere('device_brand', 'ilike', $like)
                        ->orWhere('os_name', 'ilike', $like)
                        ->orWhere('browser_name', 'ilike', $like)
                        ->orWhereHas('user', fn ($u) => $u->where('email', 'ilike', $like)
                            ->orWhere('first_name', 'ilike', $like)
                            ->orWhere('last_name', 'ilike', $like)
                            ->orWhere('phone', 'ilike', $like));
                });
            })
            ->latest('last_seen_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.visitors.index', [
            'filters'      => $filters + ['period' => $period, 'sort' => $sort],
            'periods'      => self::PERIODS,
            'stats'        => $stats,
            'products'     => $products,
            'pageStats'    => $pageStats,
            'searches'     => $searches,
            'breakdown'    => $breakdown,
            'topReferrers' => $topReferrers,
            'bots'         => $bots,
            'devices'      => $devices,
        ]);
    }

    public function product(Request $request, string $product): View
    {
        $product = Product::withTrashed()->findOrFail($product);

        $filters = $request->validate(['period' => ['nullable', 'in:today,7d,30d,90d']]);
        $period = $filters['period'] ?? '30d';
        $since = $this->since($period);

        $views = $this->humanPageViews($since)->where('pv.product_id', $product->id);
        $events = $this->humanEvents($since)->where('e.product_id', $product->id);

        $stats = [
            'views'       => (clone $views)->count(),
            'visitors'    => (clone $views)->distinct()->count('pv.visitor_device_id'),
            'avg_ms'      => (int) (clone $views)->whereNotNull('pv.duration_ms')->avg('pv.duration_ms'),
            'avg_scroll'  => (int) round((float) (clone $views)->whereNotNull('pv.max_scroll_percent')->avg('pv.max_scroll_percent')),
            'opens'       => (clone $events)->where('e.type', 'product_open')->count(),
            'clicks'      => (clone $events)->whereIn('e.type', ['product_action', 'product_option'])->count(),
            'add_to_cart' => (clone $events)->where('e.type', 'add_to_cart')->count(),
            'cart_remove' => (clone $events)->where('e.type', 'cart_remove')->count(),
        ];
        $stats['cart_rate'] = $stats['views'] > 0 ? round($stats['add_to_cart'] * 100 / $stats['views'], 1) : 0;

        // Vues par jour
        $perDay = (clone $views)
            ->select(DB::raw('date(pv.created_at) as day'), DB::raw('count(*) as total'))
            ->groupBy('day')
            ->pluck('total', 'day');
        $days = collect();
        for ($d = $since->copy()->startOfDay(); $d->lte(now()); $d->addDay()) {
            $days->push(['date' => $d->copy(), 'count' => (int) ($perDay[$d->toDateString()] ?? 0)]);
        }

        // Ce qui est cliqué sur la fiche (boutons, photos, tailles…)
        $clicked = (clone $events)
            ->whereIn('e.type', ['product_action', 'product_option'])
            ->whereNotNull('e.label')
            ->select('e.type', 'e.label', DB::raw('count(*) as total'))
            ->groupBy('e.type', 'e.label')
            ->orderByDesc('total')
            ->limit(15)
            ->get();

        // Depuis quelles pages le produit est ouvert
        $openedFrom = (clone $events)
            ->where('e.type', 'product_open')
            ->join('visitor_page_views as src', 'src.id', '=', 'e.visitor_page_view_id')
            ->select('src.route_name', DB::raw('count(*) as total'))
            ->groupBy('src.route_name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => ['label' => self::PAGE_LABELS[$r->route_name] ?? 'Autre page', 'total' => (int) $r->total]);

        $recentViews = VisitorPageView::with('device.user')
            ->where('product_id', $product->id)
            ->where('created_at', '>=', $since)
            ->whereHas('device', fn ($q) => $q->where('is_bot', false))
            ->latest('created_at')
            ->limit(20)
            ->get();

        return view('admin.visitors.product', [
            'product'     => $product,
            'filters'     => ['period' => $period],
            'periods'     => self::PERIODS,
            'stats'       => $stats,
            'days'        => $days,
            'clicked'     => $clicked,
            'openedFrom'  => $openedFrom,
            'recentViews' => $recentViews,
        ]);
    }

    public function show(Request $request, VisitorDevice $device): View
    {
        $device->load('user');

        $sessions = $device->sessions()
            ->latest('started_at')
            ->paginate(15, ['*'], 'visites')
            ->withQueryString();

        $selected = $request->query('visite_id')
            ? $device->sessions()->whereKey($request->query('visite_id'))->first()
            : $sessions->first();

        $timeline = collect();
        if ($selected) {
            $timeline = $selected->pageViews()
                ->with([
                    'product',
                    'events' => fn ($q) => $q->whereIn('type', VisitorEvent::PRODUCT_TYPES)->with('product')->limit(300),
                ])
                ->get();
        }

        return view('admin.visitors.show', [
            'device'   => $device,
            'sessions' => $sessions,
            'selected' => $selected,
            'timeline' => $timeline,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Requêtes
    |--------------------------------------------------------------------------
    */

    /** Pages vues par des humains depuis $since (alias pv). */
    private function humanPageViews(Carbon $since): QueryBuilder
    {
        return DB::table('visitor_page_views as pv')
            ->join('visitor_devices as d', 'd.id', '=', 'pv.visitor_device_id')
            ->where('d.is_bot', false)
            ->where('pv.created_at', '>=', $since);
    }

    /** Actions faites par des humains depuis $since (alias e). */
    private function humanEvents(Carbon $since): QueryBuilder
    {
        return DB::table('visitor_events as e')
            ->join('visitor_devices as d', 'd.id', '=', 'e.visitor_device_id')
            ->where('d.is_bot', false)
            ->where('e.occurred_at', '>=', $since);
    }

    /**
     * Statistiques par produit, triées.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function productStats(Carbon $since, string $sort, int $limit): Collection
    {
        $views = $this->humanPageViews($since)
            ->whereNotNull('pv.product_id')
            ->select(
                'pv.product_id',
                DB::raw('count(*) as views'),
                DB::raw('count(distinct pv.visitor_device_id) as visitors'),
                DB::raw('avg(pv.duration_ms) as avg_ms'),
                DB::raw('avg(pv.max_scroll_percent) as avg_scroll'),
            )
            ->groupBy('pv.product_id')
            ->get()
            ->keyBy('product_id');

        $events = $this->humanEvents($since)
            ->whereNotNull('e.product_id')
            ->select(
                'e.product_id',
                DB::raw("count(*) filter (where e.type = 'product_open') as opens"),
                DB::raw("count(*) filter (where e.type in ('product_action', 'product_option')) as clicks"),
                DB::raw("count(*) filter (where e.type = 'add_to_cart') as carts"),
            )
            ->groupBy('e.product_id')
            ->get()
            ->keyBy('product_id');

        $ids = $views->keys()->merge($events->keys())->unique();
        $models = Product::withTrashed()->whereIn('id', $ids)->get()->keyBy('id');

        $rows = $ids->map(function ($id) use ($views, $events, $models) {
            $v = $views->get($id);
            $e = $events->get($id);
            $viewsCount = (int) ($v->views ?? 0);
            $carts = (int) ($e->carts ?? 0);

            return [
                'product'    => $models->get($id),
                'views'      => $viewsCount,
                'visitors'   => (int) ($v->visitors ?? 0),
                'opens'      => (int) ($e->opens ?? 0),
                'clicks'     => (int) ($e->clicks ?? 0),
                'carts'      => $carts,
                'cart_rate'  => $viewsCount > 0 ? round($carts * 100 / $viewsCount, 1) : null,
                'avg_ms'     => isset($v->avg_ms) ? (int) $v->avg_ms : null,
                'avg_scroll' => isset($v->avg_scroll) ? (int) round($v->avg_scroll) : null,
            ];
        })->filter(fn ($r) => $r['product'] !== null);

        $key = match ($sort) {
            'clicks' => fn ($r) => $r['opens'] + $r['clicks'],
            'cart'   => fn ($r) => $r['carts'],
            'time'   => fn ($r) => $r['avg_ms'] ?? 0,
            default  => fn ($r) => $r['views'],
        };

        return $rows->sortByDesc($key)->take($limit)->values();
    }

    private function since(string $period): Carbon
    {
        return match ($period) {
            'today' => now()->startOfDay(),
            '30d'   => now()->subDays(30)->startOfDay(),
            '90d'   => now()->subDays(90)->startOfDay(),
            default => now()->subDays(7)->startOfDay(),
        };
    }

    /**
     * @return array<int, array{label:string, count:int, percent:float}>
     */
    private function countBy($query, string $column, array $labels = []): array
    {
        $rows = $query->select($column, DB::raw('count(*) as total'))
            ->groupBy($column)
            ->orderByDesc('total')
            ->limit(6)
            ->get();

        $sum = max(1, $rows->sum('total'));

        return $rows->map(fn ($r) => [
            'label'   => $labels[$r->{$column}] ?? ($r->{$column} ?: 'Inconnu'),
            'count'   => (int) $r->total,
            'percent' => round($r->total * 100 / $sum, 1),
        ])->all();
    }
}
