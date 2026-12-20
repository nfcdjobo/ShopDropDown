<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentAttemptStatus;
use App\Exceptions\CinetPayException;
use App\Exceptions\PaymentException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Notifications\PaymentReceivedNotification;
use App\Services\Payment\OrderPaymentService;
use App\Services\Payment\PaymentLedger;
use App\Services\Payment\PaymentMethods;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Back-office : registre des paiements.
 *  - liste de tous les paiements (en ligne et saisis), filtres, totaux, export CSV ;
 *  - enregistrement d'un paiement reçu hors plateforme sur une commande ;
 *  - annulation tracée d'un paiement saisi par erreur ;
 *  - vérification des tentatives CinetPay d'une commande.
 */
class PaymentAdminController extends Controller
{
    public function __construct(
        private readonly OrderPaymentService $payments,
        private readonly PaymentLedger $ledger,
    ) {}

    /**
     * GET — tous les paiements, du plus récent au plus ancien.
     */
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $query   = $this->query($filters);

        $payments = (clone $query)
            ->with(['order:id,order_number,shipping_full_name,shipping_phone,total,currency,source', 'recordedBy:id,first_name,last_name', 'voidedBy:id,first_name,last_name'])
            ->orderByDesc(DB::raw('COALESCE(paid_at, created_at)'))
            ->paginate(30)
            ->withQueryString();

        // Totaux encaissés sur la sélection (hors annulés, échecs et doublons)
        $counted = (clone $query)->where('status', PaymentAttemptStatus::Success->value)->where('is_duplicate', false);
        $totals  = [
            'amount'    => (int) (clone $counted)->sum('amount'),
            'count'     => (clone $counted)->count(),
            'online'    => (int) (clone $counted)->where('provider', 'cinetpay')->sum('amount'),
            'manual'    => (int) (clone $counted)->where('provider', 'manual')->sum('amount'),
            'by_method' => (clone $counted)->selectRaw('method, SUM(amount) AS total, COUNT(*) AS n')
                ->groupBy('method')->orderByDesc('total')->get(),
            'review'    => Payment::query()->where('needs_review', true)->count(),
        ];

        return view('admin.payments.index', [
            'payments' => $payments,
            'filters'  => $filters,
            'totals'   => $totals,
            'methods'  => PaymentMethods::manual(),
        ]);
    }

    /**
     * GET — export CSV de la sélection (ouvrable dans Excel).
     */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->query($this->filters($request))
            ->with(['order:id,order_number,shipping_full_name,shipping_phone', 'recordedBy:id,first_name,last_name', 'voidedBy:id,first_name,last_name'])
            ->orderByDesc(DB::raw('COALESCE(paid_at, created_at)'));

        $filename = 'paiements-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM : accents corrects dans Excel
            fputcsv($out, ['Date', 'Commande', 'Client', 'Téléphone', 'Montant', 'Devise', 'Moyen', 'Origine', 'Objet', 'Statut',
                'Référence transaction', 'Référence interne', 'Saisi par', 'Note', 'Annulé le', 'Annulé par', 'Motif annulation'], ';');

            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $p) {
                    /** @var Payment $p */
                    fputcsv($out, [
                        ($p->paid_at ?? $p->created_at)?->format('d/m/Y H:i'),
                        $p->order?->order_number,
                        $p->order?->shipping_full_name,
                        $p->order?->shipping_phone,
                        $p->amount,
                        $p->currency,
                        $p->method_label,
                        $p->provider_label,
                        $p->purpose?->label(),
                        $p->status->label() . ($p->is_duplicate ? ' (doublon)' : ''),
                        $p->provider_transaction_id,
                        $p->reference,
                        $p->recordedBy?->full_name,
                        $p->note,
                        $p->voided_at?->format('d/m/Y H:i'),
                        $p->voidedBy?->full_name,
                        $p->void_reason,
                    ], ';');
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * POST — enregistrer un paiement reçu hors plateforme (espèces, mobile money direct, virement…).
     */
    public function store(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'amount'             => ['required', 'integer', 'min:1', 'max:100000000'],
            'method'             => ['required', 'string', Rule::in(array_keys(PaymentMethods::manual()))],
            'reference'          => ['nullable', 'string', 'max:100', Rule::requiredIf(fn () => in_array($request->input('method'), PaymentMethods::REQUIRES_REFERENCE, true))],
            'received_at'        => ['nullable', 'date', 'before_or_equal:now'],
            'note'               => ['nullable', 'string', 'max:500'],
            'idempotency_key'    => ['required', 'uuid'],
            'ignore_open_online' => ['nullable', 'boolean'],
            'notify_customer'    => ['nullable', 'boolean'],
        ], [
            'reference.required'         => 'Indiquez la référence de la transaction mobile money (reçue par SMS).',
            'received_at.before_or_equal' => 'La date de réception ne peut pas être dans le futur.',
            'idempotency_key.required'   => 'Formulaire expiré : rechargez la page.',
        ], [
            'amount' => 'montant', 'method' => 'moyen de paiement', 'reference' => 'référence', 'received_at' => 'date de réception',
        ]);

        // Un paiement en ligne en cours a peut-être abouti : on demande d'abord à CinetPay
        foreach ($order->payments()->where('provider', 'cinetpay')->open()->get() as $open) {
            try {
                $this->payments->refresh($open, force: true);
            } catch (CinetPayException) {
                // CinetPay injoignable : la tentative reste ouverte, le registre décidera
            }
        }

        try {
            $payment = $this->ledger->recordManual($order, $data, $request->user());
        } catch (PaymentException $e) {
            return back()->withInput()->with('error', $e->getMessage())->withFragment('paiement');
        }

        $order->refresh();

        // Reçu au client (s'il a un compte), seulement pour un nouvel enregistrement
        if ($payment->wasRecentlyCreated && $order->user && $request->boolean('notify_customer')) {
            $order->user->notify(new PaymentReceivedNotification($order, $payment));
        }

        return back()->with('success', 'Paiement de ' . PaymentLedger::money($payment->amount, $payment->currency) . ' enregistré ('
            . $payment->method_label . '). Reste à payer : ' . PaymentLedger::money($order->balance_due, $order->currency) . '.');
    }

    /**
     * POST — annuler un paiement saisi par erreur (la ligne reste dans l'historique).
     */
    public function void(Request $request, Order $order, Payment $payment): RedirectResponse
    {
        abort_unless($payment->order_id === $order->id, 404);

        $data = $request->validate([
            'void_reason' => ['required', 'string', 'max:255'],
        ], ['void_reason.required' => 'Indiquez le motif de l\'annulation.']);

        try {
            $this->ledger->void($payment, $data['void_reason'], $request->user());
        } catch (PaymentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Paiement annulé. Le montant encaissé de la commande a été recalculé.');
    }

    /**
     * POST — redemande à CinetPay l'état des tentatives non réussies de la commande
     * (utile si une notification s'est perdue).
     */
    public function sync(Request $request, Order $order): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $attempts = $order->payments()
            ->where('provider', 'cinetpay')
            ->where('status', '!=', 'success')
            ->where('created_at', '>=', now()->subDays(30))
            ->get();

        $errors = 0;
        foreach ($attempts as $payment) {
            /** @var Payment $payment */
            try {
                $this->payments->refresh($payment, force: true);
            } catch (CinetPayException) {
                $errors++;
            }
        }

        return back()->with(
            $errors ? 'error' : 'success',
            $errors ? 'CinetPay n\'a pas répondu pour certaines vérifications. Réessayez dans un instant.'
                    : ($attempts->isEmpty() ? 'Aucun paiement à vérifier.' : 'Paiements vérifiés auprès de CinetPay.')
        );
    }

    /* ------------------------------------------------------------------ */

    private function filters(Request $request): array
    {
        return $request->validate([
            'q'        => ['nullable', 'string', 'max:100'],
            'origin'   => ['nullable', Rule::in(['cinetpay', 'manual'])],
            'method'   => ['nullable', 'string', 'max:20'],
            'status'   => ['nullable', Rule::in(['counted', 'open', 'failed', 'voided', 'review'])],
            'from'     => ['nullable', 'date'],
            'to'       => ['nullable', 'date'],
        ]);
    }

    private function query(array $filters): Builder
    {
        $query = Payment::query();

        if ($origin = $filters['origin'] ?? null) {
            $query->where('provider', $origin);
        }
        if ($method = $filters['method'] ?? null) {
            $query->where('method', strtoupper($method));
        }

        match ($filters['status'] ?? null) {
            'counted' => $query->counted(),
            'open'    => $query->open(),
            'failed'  => $query->whereIn('status', [PaymentAttemptStatus::Failed->value, PaymentAttemptStatus::Expired->value]),
            'voided'  => $query->where('status', PaymentAttemptStatus::Voided->value),
            'review'  => $query->where('needs_review', true),
            default   => null,
        };

        if ($from = $filters['from'] ?? null) {
            $query->where(DB::raw('COALESCE(paid_at, created_at)'), '>=', Carbon::parse($from)->startOfDay());
        }
        if ($to = $filters['to'] ?? null) {
            $query->where(DB::raw('COALESCE(paid_at, created_at)'), '<=', Carbon::parse($to)->endOfDay());
        }

        if ($q = trim((string) ($filters['q'] ?? ''))) {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
            $query->where(function (Builder $w) use ($like) {
                $w->where('reference', 'ilike', $like)
                  ->orWhere('provider_transaction_id', 'ilike', $like)
                  ->orWhereHas('order', fn (Builder $o) => $o->where('order_number', 'ilike', $like)
                      ->orWhere('shipping_full_name', 'ilike', $like)
                      ->orWhere('shipping_phone', 'ilike', $like));
            });
        }

        return $query;
    }
}
