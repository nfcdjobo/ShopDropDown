<?php

namespace App\Services\Payment;

use App\Exceptions\CinetPayException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Client de l'API CinetPay v1 (https://api.cinetpay.net en test, https://api.cinetpay.co en production).
 *
 *   POST /v1/oauth/login        {api_key, api_password}      → access_token (JWT, ~23 h)
 *   POST /v1/payment            (Bearer)                      → payment_url, payment_token, notify_token…
 *   GET  /v1/payment/{id}       (Bearer)                      → status (SUCCESS, FAILED, PENDING…)
 *
 * Le jeton est mis en cache (chiffré) et renouvelé automatiquement s'il a expiré.
 * Les identifiants ne sont jamais écrits dans les journaux.
 */
class CinetPayClient
{
    public const TOKEN_CACHE_KEY = 'cinetpay.access_token';

    /** Codes de réponse CinetPay → statut */
    public const API_CODES = [
        200  => 'OK',
        100  => 'SUCCESS',
        -1   => 'OPERATION_ERROR',
        404  => 'NOT_FOUND',
        1005 => 'INVALID_CREDENTIALS',
        1004 => 'INVALID_PARAMS',
        1003 => 'EXPIRED_TOKEN',
        1002 => 'INVALID_TOKEN',
        1200 => 'TRANSACTION_EXIST',
        2001 => 'INITIATED',
        2002 => 'PENDING',
        2003 => 'EXPIRED',
        2004 => 'OTP_ERROR',
        2008 => 'OTP_EXPIRED',
        2005 => 'INSUFFICIENT_BALANCE',
        2006 => 'USER_NOT_FOUND',
        2007 => 'USER_IS_BLOCKED',
        2010 => 'FAILED',
        2011 => 'NOT_ALLOWED',
    ];

    public function isConfigured(): bool
    {
        return filled(config('payment.cinetpay.base_url'))
            && filled(config('payment.cinetpay.api_key'))
            && filled(config('payment.cinetpay.api_password'));
    }

    /**
     * Initialise un paiement. Retourne la réponse brute de CinetPay.
     *
     * @throws CinetPayException
     */
    public function initialize(array $payload): array
    {
        return $this->send('POST', '/v1/payment', $payload);
    }

    /**
     * Statut d'un paiement (par merchant_transaction_id, transaction_id ou payment_token).
     * Retourne ['status' => 'SUCCESS'|'FAILED'|'PENDING'|…, 'code' => int, 'data' => réponse brute].
     *
     * @throws CinetPayException
     */
    public function status(string $identifier): array
    {
        $data = $this->send('GET', '/v1/payment/' . rawurlencode($identifier), null, allowBusinessCodes: true);

        return [
            'status' => self::statusOf($data),
            'code'   => isset($data['code']) ? (int) $data['code'] : null,
            'data'   => $data,
        ];
    }

    /** Statut lisible d'une réponse CinetPay (champ status, sinon déduit du code). */
    public static function statusOf(array $data): string
    {
        $status = $data['status'] ?? ($data['data']['status'] ?? null);

        if (is_string($status) && $status !== '') {
            return strtoupper($status);
        }

        $code = isset($data['code']) ? (int) $data['code'] : null;

        return self::API_CODES[$code] ?? 'UNKNOWN';
    }

    /**
     * Diagnostic : envoie une demande de paiement et renvoie la réponse brute (statut HTTP + début du corps).
     *
     * @throws CinetPayException si la connexion (jeton) échoue
     */
    public function probe(array $payload): array
    {
        $response = $this->request('POST', '/v1/payment', $payload, $this->token());

        return ['http' => $response->status(), 'body' => $this->snippet($response)];
    }

    public function forgetToken(): void
    {
        Cache::forget(self::TOKEN_CACHE_KEY);
    }

    /* --------------------------------------------------------------------
     | Interne
     | --------------------------------------------------------------------*/

    /**
     * @throws CinetPayException
     */
    private function send(string $method, string $path, ?array $body = null, bool $allowBusinessCodes = false, bool $retried = false): array
    {
        if (!$this->isConfigured()) {
            throw new CinetPayException('CinetPay n\'est pas configuré (CINETPAY_BASE_URL, BARRISERVICES_API_KEY, BARRISERVICES_API_PASSWORD).');
        }

        try {
            $token = $this->token();
        } catch (CinetPayException $e) {
            // Sans jeton, la demande n'a jamais été envoyée : aucune transaction n'a pu être créée
            throw new CinetPayException($e->getMessage(), uncertain: false, apiCode: $e->apiCode, apiStatus: $e->apiStatus ?? 'AUTH_FAILED');
        }

        $response = $this->request($method, $path, $body, $token);
        $data     = $this->decode($response, $path);
        $code     = isset($data['code']) ? (int) $data['code'] : null;

        // Jeton expiré ou refusé : on le renouvelle une fois
        if (!$retried && ($response->status() === 401 || in_array($code, [1002, 1003], true))) {
            $this->forgetToken();

            return $this->send($method, $path, $body, $allowBusinessCodes, retried: true);
        }

        if ($response->serverError()) {
            Log::error('CinetPay : erreur serveur', ['path' => $path, 'http' => $response->status(), 'body' => $this->snippet($response)]);
            throw new CinetPayException("CinetPay indisponible ({$response->status()}).", uncertain: true, apiCode: $code);
        }

        if (in_array($code, [1002, 1003, 1005, 2011], true) || $response->status() === 401 || $response->status() === 403) {
            Log::critical('CinetPay : accès refusé', ['path' => $path, 'http' => $response->status(), 'code' => $code]);
            throw new CinetPayException('Accès à CinetPay refusé (identifiants ou adresse IP non autorisée).', apiCode: $code, apiStatus: self::statusOf($data));
        }

        if (!$allowBusinessCodes && ($response->clientError() || !in_array($code, [null, 200, 100, 2001, 2002], true))) {
            $status = self::statusOf($data);
            Log::warning('CinetPay : demande refusée', [
                'path'        => $path,
                'http'        => $response->status(),
                'code'        => $code,
                'status'      => $status,
                'description' => $data['description'] ?? $data['message'] ?? null,
                'details'     => $data['details'] ?? $data['errors'] ?? null,
            ]);
            $why = $data['description'] ?? $data['message'] ?? null;
            throw new CinetPayException("CinetPay a refusé la demande ({$status})" . (is_string($why) ? " : {$why}" : '.'), apiCode: $code, apiStatus: $status);
        }

        return $data;
    }

    /**
     * @throws CinetPayException
     */
    private function request(string $method, string $path, ?array $body, ?string $token): Response
    {
        $url = config('payment.cinetpay.base_url') . $path;

        try {
            $client = Http::acceptJson()
                ->asJson()
                ->withUserAgent('ShopDropDown/1.0')
                ->timeout((int) config('payment.cinetpay.timeout', 20))
                ->connectTimeout(10);

            if ($token) {
                $client = $client->withToken($token);
            }

            return $method === 'GET' ? $client->get($url) : $client->post($url, $body ?? []);
        } catch (RequestException $e) {
            // Réponse d'erreur (ou refus d'un proxy) : traitée comme une réponse normale plus bas
            return $e->response;
        } catch (ConnectionException $e) {
            Log::warning('CinetPay : délai dépassé ou réseau indisponible', ['path' => $path, 'error' => $e->getMessage()]);
            throw new CinetPayException('CinetPay ne répond pas pour le moment.', uncertain: true);
        } catch (Throwable $e) {
            Log::warning('CinetPay : erreur réseau', ['path' => $path, 'error' => $e->getMessage()]);
            throw new CinetPayException('CinetPay ne répond pas pour le moment.', uncertain: true);
        }
    }

    /**
     * @throws CinetPayException
     */
    private function decode(Response $response, string $path): array
    {
        $data = $response->json();

        if (is_array($data)) {
            return $data;
        }

        Log::warning('CinetPay : réponse illisible', ['path' => $path, 'http' => $response->status(), 'body' => $this->snippet($response)]);

        // Erreur 4xx sans JSON : la demande a été refusée, rien n'a été créé chez CinetPay
        if ($response->clientError()) {
            return [
                'code'        => $response->status() === 404 ? 404 : -1,
                'status'      => $response->status() === 404 ? 'NOT_FOUND' : 'HTTP_' . $response->status(),
                'description' => $this->snippet($response),
            ];
        }

        throw new CinetPayException('Réponse illisible de CinetPay.', uncertain: true);
    }

    /** Début de la réponse brute, pour le diagnostic (sans jeton). */
    private function snippet(Response $response): string
    {
        $body = preg_replace('/("?(access_token|notify_token|payment_token)"?\s*[:=]\s*")[^"]+/i', '$1***', (string) $response->body());

        return mb_substr(trim(strip_tags((string) $body)), 0, 500);
    }

    /**
     * Jeton d'accès (mis en cache chiffré).
     *
     * @throws CinetPayException
     */
    private function token(): string
    {
        $cached = Cache::get(self::TOKEN_CACHE_KEY);
        if (is_string($cached)) {
            try {
                return Crypt::decryptString($cached);
            } catch (Throwable) {
                $this->forgetToken();
            }
        }

        $response = $this->request('POST', '/v1/oauth/login', [
            'api_key'      => (string) config('payment.cinetpay.api_key'),
            'api_password' => (string) config('payment.cinetpay.api_password'),
        ], null);

        $data  = $this->decode($response, '/v1/oauth/login');
        $token = $data['access_token'] ?? ($data['data']['access_token'] ?? null);

        if (!is_string($token) || $token === '') {
            Log::critical('CinetPay : authentification refusée', ['http' => $response->status(), 'code' => $data['code'] ?? null]);
            throw new CinetPayException(
                'Authentification CinetPay refusée : vérifiez BARRISERVICES_API_KEY et BARRISERVICES_API_PASSWORD.',
                uncertain: $response->serverError(),
                apiCode: isset($data['code']) ? (int) $data['code'] : null,
            );
        }

        $ttl = (int) config('payment.cinetpay.token_ttl_seconds', 82500);
        if (isset($data['expires_in']) && (int) $data['expires_in'] > 120) {
            $ttl = min($ttl, (int) $data['expires_in'] - 60);
        }

        Cache::put(self::TOKEN_CACHE_KEY, Crypt::encryptString($token), $ttl);

        return $token;
    }
}
