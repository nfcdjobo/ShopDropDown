<?php

namespace App\Actions\Order;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPlan;
use App\Enums\ShippingZone;
use App\Enums\UserRole;
use App\Exceptions\CheckoutException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OrderConfirmationNotification;
use App\Services\Payment\CheckoutPricing;
use App\Services\Payment\PaymentLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Commande saisie par un administrateur (reçue sur WhatsApp, par téléphone, en boutique…).
 *
 * Mêmes règles que le checkout : prix et frais de livraison recalculés côté serveur,
 * stock vérifié sous verrou puis décrémenté, numéro de commande séquentiel. Le paiement
 * éventuellement déjà reçu (mobile money direct, espèces…) est inscrit au registre dans
 * la même transaction : si quoi que ce soit échoue, rien n'est enregistré.
 *
 * Le client n'a pas besoin de compte. S'il en a un (même e-mail, ou même téléphone pour
 * un seul compte client), la commande y est rattachée et apparaît dans son espace.
 */
class CreateManualOrderAction
{
    public function __construct(
        private readonly CheckoutPricing $pricing,
        private readonly PaymentLedger $ledger,
    ) {}

    /**
     * @param array $data données validées (voir StoreManualOrderRequest)
     */
    public function handle(array $data, User $admin, Request $request): Order
    {
        $zone   = ShippingZone::from($data['shipping_zone']);
        $source = OrderSource::from($data['source']);

        $order = DB::transaction(function () use ($data, $admin, $request, $zone, $source) {
            $lines = $this->buildLines($data['items']);
            $cart  = (new Cart())->setRelation('items', $lines);
            $quote = $this->pricing->quote($cart, $zone);

            $subtotal    = (float) $quote['subtotal'];
            $shippingFee = ($data['shipping_fee_mode'] ?? 'auto') === 'custom'
                ? (float) max(0, (int) ($data['shipping_fee'] ?? 0))
                : (float) $quote['shipping_fee'];
            $discount    = (float) min(max(0, (int) ($data['discount'] ?? 0)), $subtotal);
            $total       = $subtotal + $shippingFee - $discount;

            if ($total <= 0) {
                throw new CheckoutException('Le total de la commande doit être supérieur à 0.');
            }

            $customer = $this->findCustomer($data);

            $order = Order::create([
                'user_id'            => $customer?->id,
                'source'             => $source,
                'created_by'         => $admin->id,

                'status'             => OrderStatus::Pending,
                'payment_status'     => PaymentStatus::Unpaid,

                'shipping_full_name' => $data['full_name'],
                'shipping_phone'     => $data['phone'],
                'shipping_email'     => $data['email'] ?? $customer?->email,
                'shipping_country'   => 'CI',
                'shipping_city'      => $data['city'] ?? '',
                'shipping_address'   => $data['address'] ?? '',
                'shipping_notes'     => $data['notes'] ?? null,
                'shipping_zone'      => $zone,

                'subtotal'           => $subtotal,
                'shipping_fee'       => $shippingFee,
                'discount'           => $discount,
                'tax'                => 0,
                'total'              => $total,
                'currency'           => 'XOF',

                // Rien n'est attendu via CinetPay : les sommes reçues sont saisies au registre
                'payment_plan'       => PaymentPlan::OnDelivery,
                'payment_method'     => PaymentMethod::CashOnDelivery,
                'amount_due_online'  => 0,
                'amount_paid'        => 0,
                'payment_expires_at' => null,

                'admin_notes'        => $data['admin_notes'] ?? null,
                'ip_address'         => $request->ip(),
                'user_agent'         => $request->userAgent(),
            ]);

            foreach ($lines as $line) {
                $order->items()->create([
                    ...OrderItem::fromCartItem($line),
                    'shipping_fee' => $quote['lines'][$line->id]['shipping_fee'] ?? 0,
                ]);

                try {
                    $line->product->decrementStock($line->quantity, $line->options['variants'] ?? []);
                } catch (ValidationException) {
                    throw new CheckoutException("Stock insuffisant pour « {$line->product->name} ».");
                }

                $line->product->increment('orders_count', $line->quantity);
            }

            $order->statusHistories()->create([
                'from_status' => null,
                'to_status'   => $order->status->value,
                'note'        => 'Commande saisie par l\'administration (' . $source->label() . ')',
                'changed_by'  => $admin->id,
            ]);

            // Paiement déjà reçu (acompte ou totalité)
            if ((int) ($data['pay_amount'] ?? 0) > 0) {
                $this->ledger->recordManual($order, [
                    'amount'          => (int) $data['pay_amount'],
                    'method'          => $data['pay_method'],
                    'reference'       => $data['pay_reference'] ?? null,
                    'received_at'     => $data['pay_received_at'] ?? null,
                    'note'            => $data['pay_note'] ?? null,
                    'idempotency_key' => (string) Str::uuid(),
                ], $admin);
            }

            return $order->fresh(['items', 'user']);
        });

        if ($order->user && !empty($data['notify_customer'])) {
            $order->user->notify(new OrderConfirmationNotification($order));
        }

        return $order;
    }

    /**
     * Lignes de « panier » en mémoire (non enregistrées) : même calcul que le checkout.
     *
     * @return Collection<int, CartItem>
     */
    private function buildLines(array $items): Collection
    {
        $lines = collect();

        foreach ($items as $i => $row) {
            /** @var Product|null $product */
            $product  = Product::query()->sellable()->whereKey($row['product_id'])->lockForUpdate()->first();
            $quantity = (int) $row['quantity'];

            if (!$product) {
                throw new CheckoutException('Produit introuvable (ligne ' . ($i + 1) . ').');
            }

            try {
                $choices = $product->resolveSelection(array_filter((array) ($row['variants'] ?? [])))->map->id->all();
            } catch (ValidationException $e) {
                throw new CheckoutException(collect($e->errors())->flatten()->first() ?? 'Choix de taille manquant.');
            }

            if (!$product->canBeOrdered($quantity, $choices)) {
                throw new CheckoutException("« {$product->name} » n'est pas disponible dans la quantité demandée ({$quantity}).");
            }

            $line = new CartItem([
                'product_id'    => $product->id,
                'selection_key' => CartItem::selectionKey($choices),
                'options'       => $choices ? ['variants' => $choices] : null,
                'quantity'      => $quantity,
                'unit_price'    => $product->price,
            ]);
            $line->id = (string) Str::uuid();
            $line->setRelation('product', $product);

            $lines->push($line);
        }

        if ($lines->isEmpty()) {
            throw new CheckoutException('Ajoutez au moins un article.');
        }

        return $lines;
    }

    /** Compte client existant : même e-mail, ou même téléphone s'il désigne un seul compte. */
    private function findCustomer(array $data): ?User
    {
        $customers = User::query()->where('role', UserRole::Customer);

        if (!empty($data['email'])) {
            $byEmail = (clone $customers)->whereRaw('lower(email) = ?', [mb_strtolower($data['email'])])->first();
            if ($byEmail) {
                return $byEmail;
            }
        }

        $phone = preg_replace('/\D+/', '', (string) $data['phone']);
        if (strlen($phone) >= 8) {
            $matches = (clone $customers)
                ->whereRaw("regexp_replace(coalesce(phone, ''), '[^0-9]', '', 'g') LIKE ?", ['%' . substr($phone, -10)])
                ->limit(2)->get();

            if ($matches->count() === 1) {
                return $matches->first();
            }
        }

        return null;
    }
}
