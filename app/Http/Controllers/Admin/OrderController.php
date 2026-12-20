<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Order\CreateManualOrderAction;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\ShippingZone;
use App\Exceptions\CheckoutException;
use App\Exceptions\PaymentException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreManualOrderRequest;
use App\Http\Requests\Admin\UpdateOrderRequest;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OrderStatusChangedNotification;
use App\Services\Payment\CheckoutPricing;
use App\Services\Payment\PaymentLedger;
use App\Services\Payment\PaymentMethods;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Gestion des commandes côté admin.
 *
 * Les commandes viennent du checkout, ou sont saisies ici par un administrateur
 * (commande reçue sur WhatsApp, par téléphone, en boutique) : create/store.
 *
 * update() gère les transitions de statut (confirm, ship, deliver, cancel),
 * l'attribution à un agent, et les notes internes, via un champ `action`.
 */
class OrderController extends Controller
{
    /**
     * GET /admin/orders — liste paginée avec filtres.
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'status'       => ['nullable', 'string'],
            'assigned_to'  => ['nullable', 'string'], // 'me', 'unassigned', ou UUID
            'q'            => ['nullable', 'string', 'max:100'],
            'from'         => ['nullable', 'date'],
            'to'           => ['nullable', 'date'],
        ]);

        $query = Order::query()
            ->with(['user', 'assignedTo', 'items'])
            ->latest();

        if ($status = $validated['status'] ?? null) {
            if ($status === 'active') {
                $query->active();
            } elseif ($status === 'finalized') {
                $query->finalized();
            } elseif ($enum = OrderStatus::tryFrom($status)) {
                $query->status($enum);
            }
        }

        if ($assigned = $validated['assigned_to'] ?? null) {
            match ($assigned) {
                'me'         => $query->where('assigned_to', $request->user()->id),
                'unassigned' => $query->unassigned(),
                default      => $query->where('assigned_to', $assigned),
            };
        }

        if ($q = $validated['q'] ?? null) {
            $query->search($q);
        }

        if ($from = $validated['from'] ?? null) {
            $query->whereDate('created_at', '>=', $from);
        }

        if ($to = $validated['to'] ?? null) {
            $query->whereDate('created_at', '<=', $to);
        }

        $orders = $query->paginate(20)->withQueryString();

        // Comptage par statut pour les onglets du header
        $counts = [
            'all'        => Order::count(),
            'pending'    => Order::where('status', OrderStatus::Pending)->count(),
            'confirmed'  => Order::where('status', OrderStatus::Confirmed)->count(),
            'processing' => Order::where('status', OrderStatus::Processing)->count(),
            'shipped'    => Order::where('status', OrderStatus::Shipped)->count(),
            'delivered'  => Order::where('status', OrderStatus::Delivered)->count(),
            'cancelled'  => Order::where('status', OrderStatus::Cancelled)->count(),
        ];


        return view('admin.orders.index', [
            'orders'  => $orders,
            'filters' => $validated,
            'counts'  => $counts,
            'admins'  => User::admins()->active()->orderBy('first_name')->get(),
        ]);
    }

    /**
     * GET — saisir une commande reçue sur WhatsApp, par téléphone, en boutique…
     */
    public function create(CheckoutPricing $pricing): View
    {
        $products = Product::query()
            ->sellable()
            ->active()
            ->with([
                'variants' => fn ($q) => $q->where('is_active', true),
                'items.variants' => fn ($q) => $q->where('is_active', true),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => [
                'id'      => $p->id,
                'name'    => $p->name,
                'sku'     => $p->sku,
                'price'   => (int) round((float) $p->price),
                'image'   => $p->featured_image_url,
                'stock'   => $p->track_stock ? (int) $p->stock : null,
                'fees'    => [
                    ShippingZone::Abidjan->value => $pricing->productShippingFee($p, ShippingZone::Abidjan),
                    ShippingZone::Outside->value => $pricing->productShippingFee($p, ShippingZone::Outside),
                ],
                'holders' => $p->variantHolders()->map(fn (Product $h) => [
                    'id'       => $h->id,
                    'name'     => $h->name,
                    // « taille », « couleur » ou « pointure + couleur »
                    'type'     => implode(' + ', array_filter([$h->variant_type, $h->has_colors ? 'couleur' : null])),
                    // Une option par combinaison complète : « 42 · Noir »
                    'variants' => $h->selectableVariants()->map(fn ($v) => [
                        'id'    => $v->id,
                        'value' => $v->shortLabel(),
                        // Le stock est suivi au niveau du produit vendu (un sous-produit n'a pas track_stock)
                        'stock' => $p->track_stock ? (int) $v->stock : null,
                    ])->values(),
                ])->values(),
            ])
            ->values();

        return view('admin.orders.create', [
            'products'       => $products,
            'sources'        => OrderSource::manual(),
            'zones'          => ShippingZone::cases(),
            'methods'        => PaymentMethods::manual(),
            'needsReference' => PaymentMethods::REQUIRES_REFERENCE,
            'combine'        => config('payment.shipping_combine') === 'sum' ? 'sum' : 'max',
        ]);
    }

    /**
     * POST — enregistre la commande saisie (et le paiement déjà reçu, s'il y en a un).
     */
    public function store(StoreManualOrderRequest $request, CreateManualOrderAction $action): RedirectResponse
    {
        $data = $request->validated();

        // Double clic / renvoi du formulaire : une seule commande
        $cacheKey = 'admin-order:' . $data['idempotency_key'];
        if ($number = Cache::get($cacheKey)) {
            return redirect()->route('admin.orders.show', $number);
        }

        $lock = Cache::lock($cacheKey . ':lock', 30);
        if (!$lock->get()) {
            return back()->withInput()->with('error', 'Enregistrement déjà en cours : patientez quelques secondes.');
        }

        try {
            if ($number = Cache::get($cacheKey)) {
                return redirect()->route('admin.orders.show', $number);
            }

            $order = $action->handle($data, $request->user(), $request);
            Cache::put($cacheKey, $order->order_number, now()->addDay());
        } catch (CheckoutException|PaymentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } finally {
            $lock->release();
        }

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('success', "Commande {$order->order_number} enregistrée"
                . ((float) $order->amount_paid > 0 ? ' avec un paiement de ' . PaymentLedger::money($order->amount_paid, $order->currency) : '')
                . ($order->user_id ? ' et rattachée au compte du client.' : '.'));
    }

    /**
     * GET /admin/orders/{order} — détail complet avec timeline.
     */
    public function show(Order $order): View
    {
        $order->load([
            'items.product',
            'statusHistories.changedBy',
            'user',
            'assignedTo',
            'address',
            'payments.recordedBy',
            'payments.voidedBy',
            'createdBy',
        ]);

        return view('admin.orders.show', [
            'order'           => $order,
            'admins'          => User::admins()->active()->orderBy('first_name')->get(),
            'allowedStatuses' => $this->allowedNextStatuses($order),
        ]);
    }

    /**
     * GET /admin/orders/{order}/edit — formulaire d'édition (notes, attribution).
     * Note : on préfère traiter ça dans show(), mais on expose la route par
     * cohérence avec Route::resource.
     */
    public function edit(Order $order): RedirectResponse
    {
        return redirect()->route('admin.orders.show', $order);
    }

    /**
     * PATCH /admin/orders/{order} — dispatch selon `action`.
     *
     * Actions supportées :
     *  - confirm | process | ship | deliver | cancel : transition de statut
     *  - assign     : attribuer la commande à un admin (assigned_to)
     *  - notes      : mettre à jour admin_notes
     */
    public function update(UpdateOrderRequest $request, Order $order): RedirectResponse
    {

        $data   = $request->validated();
        $action = $data['action'];
        $admin  = $request->user();
        $note   = $data['note'] ?? null;

        if ($action === 'confirm' && $order->awaitsOnlinePayment()) {
            return back()->with('error', 'Cette commande attend son paiement en ligne : elle ne peut pas être confirmée avant.');
        }

        
        try {
            $ok = match ($action) {
            'confirm' => $order->confirm($admin, $note),
            'process' => $order->markAsProcessing($admin, $note),
            'ship'    => $order->markAsShipped($admin, $note),
            'deliver' => $this->deliver($order, $admin, $note, $data),
            'cancel'  => $order->cancel($admin, $data['cancellation_reason'] ?? $note),
            'assign'  => $this->handleAssign($order, $data),
            'notes'   => $order->update(['admin_notes' => $data['admin_notes'] ?? null]),
            };
        } catch (PaymentException $e) {
            return back()->with('error', $e->getMessage());
        }


        if ($ok === false) {
            return back()->with('error', 'Transition non autorisée depuis le statut actuel.');
        }

        // Notifier le client à chaque transition de statut (pas pour assign/notes).
        if (in_array($action, ['confirm', 'process', 'ship', 'deliver', 'cancel'], true)
            && $order->user) {
            $order->user->notify(new OrderStatusChangedNotification(
                $order->fresh(),
                $order->getOriginal('status') instanceof OrderStatus
                    ? $order->getOriginal('status')
                    : OrderStatus::tryFrom((string) $order->getOriginal('status')),
            ));
        }

        return back()->with('success', $this->successMessage($action));
    }


    /**
     * DELETE /admin/orders/{order} — soft delete.
     * Réservé au super_admin (à protéger via policy si besoin).
     */
    public function destroy(Request $request, Order $order): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $order->delete();

        return redirect()
            ->route('admin.orders.index')
            ->with('success', "Commande {$order->order_number} archivée.");
    }

    /* --------------------------------------------------------------------
     | Helpers internes
     | --------------------------------------------------------------------*/

    /** Livraison : le reste à payer est inscrit au registre avec le moyen indiqué (ou laissé dû). */
    private function deliver(Order $order, User $admin, ?string $note, array $data): bool
    {
        return $order->markAsDelivered($admin, $note, [
            'method'    => $data['balance_method'] ?? 'CASH',
            'reference' => $data['balance_reference'] ?? null,
        ]);
    }

    private function handleAssign(Order $order, array $data): bool
    {
        $adminId = $data['assigned_to'] ?? null;

        if (!$adminId) {
            $order->update(['assigned_to' => null]);
            return true;
        }

        $admin = User::admins()->active()->whereKey($adminId)->first();
        if (!$admin) {
            return false;
        }

        $order->assignTo($admin);
        return true;
    }

    /** Les statuts vers lesquels on peut transitionner depuis l'état courant. */
    private function allowedNextStatuses(Order $order): array
    {
        return collect(OrderStatus::cases())
            ->filter(fn (OrderStatus $s) => $order->status->canTransitionTo($s))
            // Pas de confirmation tant que le paiement en ligne attendu n'est pas reçu
            ->reject(fn (OrderStatus $s) => $s === OrderStatus::Confirmed && $order->awaitsOnlinePayment())
            ->values()
            ->all();
    }

    private function successMessage(string $action): string
    {
        return match ($action) {
            'confirm' => 'Commande confirmée.',
            'process' => 'Commande passée en préparation.',
            'ship'    => 'Commande marquée comme expédiée.',
            'deliver' => 'Commande marquée comme livrée.',
            'cancel'  => 'Commande annulée et stock remis.',
            'assign'  => 'Commande attribuée.',
            'notes'   => 'Notes mises à jour.',
        };
    }
}
