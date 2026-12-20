<?php

namespace App\Http\Controllers;

use App\Enums\PaymentAttemptStatus;
use App\Exceptions\CinetPayException;
use App\Exceptions\PaymentException;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\OrderPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Paiement en ligne CinetPay côté client :
 *   POST  …/{order}/payer          → lance ou reprend le paiement (redirection vers CinetPay)
 *   GET|POST /retour/{reference}   → retour du client après paiement (succès ou échec)
 *   POST  /notification            → notification serveur à serveur de CinetPay
 */
class PaymentController extends Controller
{
    public function __construct(private readonly OrderPaymentService $payments) {}

    /**
     * Le client (propriétaire de la commande) paie ou relance le paiement.
     */
    public function pay(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        $operator = $request->input('operator');
        $operator = is_string($operator) ? strtoupper($operator) : null;

        try {
            $url = $this->payments->start($order, $request->ip(), $operator);
        } catch (PaymentException $e) {
            return redirect()
                ->route('customer.orders.show', $order->order_number)
                ->with('error', $e->getMessage());
        }

        return redirect()->away($url);
    }

    /**
     * Retour du navigateur depuis CinetPay. Ne crédite rien par lui-même :
     * l'état est redemandé à l'API CinetPay.
     */
    public function return(Payment $payment): RedirectResponse
    {
        try {
            $payment = $this->payments->refresh($payment);
        } catch (CinetPayException) {
            // CinetPay injoignable : la tâche planifiée vérifiera plus tard
        }

        $order = Order::withTrashed()->whereKey($payment->order_id)->firstOrFail();

        [$type, $message] = match (true) {
            $payment->status === PaymentAttemptStatus::Success && !$payment->needs_review
                => ['success', 'Paiement reçu, merci ! Votre commande est en cours de traitement.'],
            $payment->status === PaymentAttemptStatus::Success
                => ['warning', 'Paiement reçu. Notre équipe vérifie votre commande et vous contactera.'],
            $payment->isOpen()
                => ['warning', 'Votre paiement est en cours de confirmation. Cette page se mettra à jour dès que CinetPay l\'aura validé.'],
            default
                => ['error', 'Le paiement n\'a pas abouti. Aucun montant n\'a été prélevé : vous pouvez relancer le paiement.'],
        };

        return redirect()
            ->route('customer.orders.show', $order->order_number)
            ->with($type, $message);
    }

    /**
     * Notification de CinetPay (aucune session, aucun jeton CSRF).
     * 200 = traité (même si déjà traité) ; 401 = notification invalide ;
     * 503 = CinetPay injoignable pour la vérification (la notification peut être renvoyée).
     */
    public function notify(Request $request): JsonResponse
    {
        try {
            $payment = $this->payments->handleNotification($request->all());
        } catch (PaymentException) {
            return response()->json(['message' => 'Invalid notification'], 401);
        } catch (CinetPayException $e) {
            Log::warning('CinetPay : notification reçue mais vérification impossible', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'Temporarily unavailable'], 503);
        }

        return response()->json(['message' => 'OK', 'status' => $payment->status->value]);
    }
}
