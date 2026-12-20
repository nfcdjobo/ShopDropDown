@php
    /** @var \App\Models\VisitorEvent $event */
    $name = $event->product?->name;
    [$icon, $text] = match ($event->type) {
        'product_open'   => ['fa-arrow-up-right-from-square text-terracotta-500', 'A ouvert le produit « '.($name ?? $event->label ?? '?').' »'],
        'product_action' => ['fa-hand-pointer text-indigo-600', 'A cliqué sur « '.($event->label ?: 'un élément de la fiche').' »'],
        'product_option' => ['fa-list-check text-indigo-600', 'A choisi « '.$event->label.' »'],
        'add_to_cart'    => ['fa-cart-plus text-emerald-600', 'A ajouté au panier « '.($name ?? '?').' »'.(($event->data['quantity'] ?? 1) > 1 ? ' × '.$event->data['quantity'] : '')],
        'cart_update'    => ['fa-pen text-amber-600', 'A changé la quantité de « '.($name ?? '?').' »'.(isset($event->data['quantity']) ? ' → '.$event->data['quantity'] : '')],
        'cart_remove'    => ['fa-cart-arrow-down text-red-600', 'A retiré du panier « '.($name ?? '?').' »'],
        default          => ['fa-circle text-ink-muted', $event->type_label],
    };
@endphp
<li class="flex items-start gap-3 py-2 px-3 hover:bg-ivory-100/60 rounded-lg">
    <span class="w-14 shrink-0 text-[11px] tabular-nums text-ink-muted pt-0.5">{{ $event->occurred_at->format('H:i:s') }}</span>
    <i class="fa-solid {{ $icon }} w-4 text-center text-xs pt-1"></i>
    <p class="text-sm flex-1 min-w-0 break-words">{{ $text }}</p>
</li>
