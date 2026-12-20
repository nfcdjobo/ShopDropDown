{{-- Cartes produit compactes — $products (collection/paginator), $animate (bool : effet reveal) --}}
@foreach($products as $i => $product)
    @php
        $soldOut = $product->is_sold_out;
        $rating  = (float) ($product->rating_value ?? 0);
        // Taille / pointure à choisir : l'ajout se fait depuis la fiche produit
        // (pas de lazy loading : si les sous-produits d'un pack ne sont pas chargés, on renvoie vers la fiche)
        $needsChoice = $product->hasVariants()
            || ($product->isPackage() && (! $product->relationLoaded('items') || $product->variantHolders()->isNotEmpty()));
    @endphp

    <article class="group {{ $animate ? 'reveal' : '' }}"
             @if($animate) style="transition-delay: {{ ($i % 5) * .04 }}s" @endif>
        <a href="{{ route('products.show', $product) }}"
           class="relative flex flex-col h-full bg-white rounded-[1.5rem] ring-1 ring-ink/[.06] overflow-hidden card-glow p-1.5">

            <div class="relative aspect-square bg-ivory-100 rounded-[1.15rem] overflow-hidden">
                @if($product->featured_image_url)
                    <img src="{{ $product->featured_image_url }}"
                         alt="{{ $product->name }}"
                         loading="lazy"
                         class="w-full h-full object-cover group-hover:scale-[1.07] transition-transform duration-700 ease-out {{ $soldOut ? 'grayscale opacity-70' : '' }}">
                @else
                    <div class="w-full h-full flex items-center justify-center text-ink-muted bg-gradient-to-br from-sand-100 to-ivory-200">
                        <i class="fa-regular fa-image text-3xl"></i>
                    </div>
                @endif

                {{-- voile orange au survol --}}
                <div class="absolute inset-0 bg-gradient-to-t from-terracotta-700/35 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-500" aria-hidden="true"></div>

                @if($soldOut)
                    <span class="absolute top-2 left-2 bg-night-900/90 text-white text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-lg backdrop-blur">
                        Épuisé
                    </span>
                @else
                    <div class="absolute top-2 left-2 flex flex-col items-start gap-1">
                        @if($product->on_sale)
                            <span class="bg-terracotta-600 text-white text-[10px] font-extrabold px-2.5 py-1 rounded-lg shadow-[0_4px_14px_-4px_rgba(194,65,12,.8)]">
                                -{{ $product->discount_percent }}%
                            </span>
                        @endif
                        @if($product->is_featured)
                            <span class="bg-white/95 text-terracotta-600 text-[10px] font-bold px-2 py-1 rounded-lg backdrop-blur inline-flex items-center gap-1 shadow-sm">
                                <i class="fa-solid fa-star text-[8px]"></i> Top
                            </span>
                        @endif
                    </div>

                @endif
            </div>

            <div class="flex-1 flex flex-col px-2 pt-2.5 pb-1.5 lg:px-2.5">
                @if($product->category ?? null)
                    <p class="text-[10px] uppercase tracking-widest text-ink-muted font-bold truncate">{{ $product->category->name }}</p>
                @endif
                <h3 class="mt-0.5 text-sm font-semibold leading-snug line-clamp-2 min-h-[2.5rem] group-hover:text-terracotta-600 transition-colors">
                    {{ $product->name }}
                </h3>

                <div class="mt-auto pt-2 flex items-baseline flex-wrap gap-x-2">
                    <p class="font-display font-extrabold text-base lg:text-lg {{ $soldOut ? 'text-ink-muted' : 'text-ink' }}">{{ $product->formatted_price }}</p>
                    @if($product->on_sale && !$soldOut)
                        <p class="text-xs text-ink-muted line-through">{{ number_format($product->compare_price, 0, ',', ' ') }} FCFA</p>
                    @endif
                </div>

                <div class="mt-1 flex items-center gap-2 text-[11px] text-ink-muted min-h-[1rem]">
                    @if($rating > 0 && (int) $product->rating_count > 0)
                        <span class="inline-flex items-center gap-1">
                            <i class="fa-solid fa-star text-amber-400 text-[10px]"></i>
                            <span class="font-semibold text-ink">{{ number_format($rating, 1, ',', '') }}</span>
                            <span>({{ (int) $product->rating_count }})</span>
                        </span>
                    @endif
                    @if(!$soldOut && $product->is_low_stock)
                        <span class="inline-flex items-center gap-1 text-terracotta-600 font-semibold">
                            <i class="fa-solid fa-fire text-[10px]"></i> Plus que {{ $product->stock }}
                        </span>
                    @endif
                </div>

                {{-- Ajout au panier --}}
                @if($soldOut)
                    <span class="mt-3 h-10 rounded-full bg-ivory-100 text-ink-muted text-xs font-semibold inline-flex items-center justify-center gap-2">
                        <i class="fa-solid fa-ban text-[11px]"></i> Épuisé
                    </span>
                @elseif($needsChoice)
                    <span class="mt-3 h-10 rounded-full btn-night text-xs gap-2">
                        @if($product->isPackage())
                            <i class="fa-solid fa-boxes-stacked text-[11px]"></i> Voir le pack
                        @else
                            <i class="fa-solid fa-ruler text-[11px]"></i> Choisir la taille
                        @endif
                    </span>
                @else
                    <button type="button"
                            onclick="event.preventDefault(); event.stopPropagation(); SD.addToCart('{{ $product->id }}', 1, this);"
                            class="btn-primary mt-3 h-10 w-full rounded-full text-xs gap-2"
                            aria-label="Ajouter {{ $product->name }} au panier">
                        <i class="fa-solid fa-cart-plus text-sm"></i> Ajouter au panier
                    </button>
                @endif
            </div>

            {{-- liseré orange en bas, révélé au survol --}}
            <span class="absolute inset-x-6 bottom-0 h-[3px] rounded-t-full bg-terracotta-600 scale-x-0 group-hover:scale-x-100 transition-transform duration-500" aria-hidden="true"></span>
        </a>
    </article>
@endforeach
