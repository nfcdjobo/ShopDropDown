@extends('layouts.app')

@if($isFiltered)
    @section('title', $q !== '' ? 'Recherche : ' . $q : ($activeCategory?->name ?? $selectionLabel))
    {{-- Pages de résultats : utiles aux visiteurs, pas à Google (évite le contenu dupliqué) --}}
    @section('robots', 'noindex, follow')
@else
    @section('title', 'Boutique en ligne — Livraison rapide en Côte d\'Ivoire')
@endif
@section('meta_description', 'Découvrez notre sélection de produits soigneusement choisis. Paiement à la livraison, livraison rapide à Abidjan et partout en Côte d\'Ivoire.')
@section('meta_keywords', 'boutique en ligne Abidjan, e-commerce Côte d\'Ivoire, livraison rapide, paiement à la livraison')

@section('content')

@php
    // Classes des pastilles de catégories
    $chipBase   = 'shrink-0 inline-flex items-center h-9 px-4 rounded-full text-sm font-semibold transition-all whitespace-nowrap';
    $chipActive = 'bg-terracotta-600 text-white shadow-[0_8px_20px_-10px_rgba(194,65,12,.9)]';
    $chipIdle   = 'bg-white text-ink-soft ring-1 ring-ink/10 hover:ring-terracotta-400 hover:text-terracotta-600';
    // Version claire (état vide du catalogue)
    $chipLight  = 'bg-white ring-1 ring-ink/10 hover:ring-terracotta-400 hover:text-terracotta-600';

    $whatsappLink = isset($banniere) ? ($banniere->lien_whatsapp ?? null) : null;
@endphp

{{-- =============== HERO : recherche + catégories + carrousel =============== --}}
<section class="relative bg-ivory-50 overflow-hidden">
    {{-- Décor : halos orange + carrés arrondis (forme du logo) --}}
    <div class="absolute inset-0 bg-dots-ink opacity-60 mask-fade-y pointer-events-none" aria-hidden="true"></div>
    <div class="absolute -top-40 -right-32 w-[34rem] h-[34rem] rounded-full bg-terracotta-200/50 blur-3xl pointer-events-none" aria-hidden="true"></div>
    <div class="absolute -bottom-48 -left-40 w-[30rem] h-[30rem] rounded-full bg-terracotta-100/70 blur-3xl pointer-events-none" aria-hidden="true"></div>
    <span class="hidden lg:block absolute top-16 left-[6%] w-6 h-6 rounded-[30%] bg-terracotta-600/90 rotate-12 animate-float pointer-events-none" aria-hidden="true"></span>
    <span class="hidden lg:block absolute top-40 right-[7%] w-4 h-4 rounded-[30%] border-2 border-terracotta-500 -rotate-12 animate-float pointer-events-none" style="animation-delay:1.2s" aria-hidden="true"></span>

    <div class="relative max-w-7xl mx-auto px-4 lg:px-10 {{ $isFiltered ? 'py-6 lg:py-8' : 'pt-8 lg:pt-12 pb-10 lg:pb-14' }}">

        @unless($isFiltered)
            <div class="text-center max-w-3xl mx-auto mb-6 lg:mb-8">
                <p class="drop-badge animate-drop">
                    <i class="fa-solid fa-angles-down" aria-hidden="true"></i>
                    Bienvenue chez {{ $banniere?->appelation ?? 'Shop DropDown' }}
                </p>
                <h1 class="mt-4 font-display font-extrabold text-[2.1rem] sm:text-5xl lg:text-[4.2rem] leading-[1.02] tracking-tight text-ink">
                    Le meilleur de la boutique,
                    <span class="relative inline-block text-terracotta-600">
                        livré chez vous.
                        <svg class="absolute left-0 -bottom-2 lg:-bottom-3 w-full h-3 lg:h-4 text-terracotta-300" viewBox="0 0 300 12" preserveAspectRatio="none" aria-hidden="true"><path d="M2 9c60-6 140-8 296-3" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></svg>
                    </span>
                </h1>
                <p class="mt-5 text-sm lg:text-lg text-ink-muted">Commandez en quelques secondes, payez à la livraison. Partout en Côte d'Ivoire.</p>
            </div>
        @endunless

        {{-- Recherche --}}
        <form method="GET" action="{{ route('home') }}" role="search"
              class="group relative max-w-3xl mx-auto flex items-stretch rounded-full p-1.5 bg-white shadow-[0_24px_50px_-28px_rgba(31,20,14,.45)] ring-1 ring-ink/10 focus-within:ring-2 focus-within:ring-terracotta-500 transition">
            @if($activeCategory)
                <input type="hidden" name="categorie" value="{{ $activeCategory->id }}">
            @endif
            <label for="q" class="sr-only">Rechercher un produit</label>
            <i class="fa-solid fa-magnifying-glass self-center ml-4 text-ink-muted group-focus-within:text-terracotta-600 transition-colors" aria-hidden="true"></i>
            <input id="q" type="search" name="q" value="{{ $q }}" maxlength="100"
                   enterkeyhint="search" autocomplete="off"
                   placeholder="Que recherchez-vous aujourd'hui ?"
                   class="flex-1 min-w-0 px-3 h-11 lg:h-12 bg-transparent outline-none text-sm lg:text-base text-ink placeholder:text-ink-muted/70">
            <button type="submit" class="btn-primary px-5 lg:px-8 rounded-full text-sm">
                <span class="hidden sm:inline">Rechercher</span>
                <span class="sm:hidden"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>
            </button>
        </form>

        @if($categories->isNotEmpty())
            <nav aria-label="Catégories"
                 class="mt-4 flex gap-2 overflow-x-auto pb-1 -mx-4 px-4 lg:mx-0 lg:px-0 lg:justify-center lg:flex-wrap [scrollbar-width:none]">
                <a href="{{ route('home') }}"
                   class="{{ $chipBase }} {{ !$isFiltered ? $chipActive : $chipIdle }}">
                    <i class="fa-solid fa-border-all mr-1.5 text-xs" aria-hidden="true"></i>Tout
                </a>
                @foreach($categories as $cat)
                    <a href="{{ route('home', ['categorie' => $cat->id]) }}"
                       class="{{ $chipBase }} {{ $activeCategory?->id === $cat->id ? $chipActive : $chipIdle }}">
                        {{ $cat->name }}
                    </a>
                @endforeach
            </nav>
        @endif

        @unless($isFiltered)
        {{-- Carrousel + avantages --}}
        <div class="mt-8 lg:mt-12 grid lg:grid-cols-12 gap-4 lg:gap-5">

            <div class="lg:col-span-9">
                @if($heroProducts->isNotEmpty())
                    <div x-data="heroSlider({{ $heroProducts->count() }})"
                         @mouseenter="stop()" @mouseleave="play()"
                         @touchstart.passive="swipeStart($event)" @touchend.passive="swipeEnd($event)"
                         role="region" aria-roledescription="carrousel" aria-label="Produits à la une"
                         class="relative h-64 sm:h-80 lg:h-[26rem] rounded-[2rem] overflow-hidden bg-brand shadow-[0_40px_80px_-40px_rgba(194,65,12,.85)]">
                        <div class="absolute inset-0 bg-circuit opacity-90 pointer-events-none" aria-hidden="true"></div>

                        @foreach($heroProducts as $idx => $hp)
                            <a href="{{ route('products.show', $hp) }}"
                               @if(!$loop->first) x-cloak @endif
                               x-show="i === {{ $idx }}"
                               x-transition:enter="transition ease-out duration-700"
                               x-transition:enter-start="opacity-0 translate-x-6"
                               x-transition:enter-end="opacity-100 translate-x-0"
                               x-transition:leave="transition ease-in duration-300 absolute inset-0"
                               x-transition:leave-start="opacity-100"
                               x-transition:leave-end="opacity-0"
                               :aria-hidden="i !== {{ $idx }} ? 'true' : 'false'"
                               :tabindex="i === {{ $idx }} ? 0 : -1"
                               class="absolute inset-0 grid grid-cols-5 group">

                                <div class="relative z-10 col-span-3 p-5 sm:p-8 lg:p-12 flex flex-col justify-center text-white">
                                    <span class="self-start inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[10px] sm:text-xs font-bold uppercase tracking-wider
                                                 {{ $hp->on_sale ? 'bg-white text-terracotta-600' : 'bg-white/15 text-white ring-1 ring-white/30' }}">
                                        @if($hp->on_sale)
                                            <i class="fa-solid fa-tag"></i> Promo -{{ $hp->discount_percent }}%
                                        @elseif($hp->is_featured)
                                            <i class="fa-solid fa-heart"></i> Coup de cœur
                                        @else
                                            <i class="fa-solid fa-wand-magic-sparkles"></i> Nouveau
                                        @endif
                                    </span>
                                    <h2 class="mt-3 font-display font-extrabold tracking-tight leading-[1.02] text-xl sm:text-3xl lg:text-[2.7rem] line-clamp-3">
                                        {{ $hp->name }}
                                    </h2>
                                    <p class="mt-2 sm:mt-4 font-display font-extrabold text-xl sm:text-3xl text-white">
                                        {{ $hp->formatted_price }}
                                    </p>
                                    @if($hp->on_sale)
                                        <p class="text-xs sm:text-sm text-white/60 line-through">{{ number_format($hp->compare_price, 0, ',', ' ') }} FCFA</p>
                                    @endif
                                    @php $hpChoice = $hp->hasVariants() || ($hp->isPackage() && (! $hp->relationLoaded('items') || $hp->variantHolders()->isNotEmpty())); @endphp
                                    <div class="mt-4 sm:mt-6 flex flex-wrap items-center gap-2 sm:gap-3">
                                        @if(!$hp->is_sold_out && !$hpChoice)
                                            <button type="button"
                                                    onclick="event.preventDefault(); event.stopPropagation(); SD.addToCart('{{ $hp->id }}', 1, this);"
                                                    class="btn-light gap-2 px-4 sm:px-7 h-10 sm:h-12 rounded-full text-xs sm:text-sm"
                                                    aria-label="Ajouter {{ $hp->name }} au panier">
                                                <i class="fa-solid fa-cart-plus" aria-hidden="true"></i> <span class="sm:hidden">Ajouter</span><span class="hidden sm:inline">Ajouter au panier</span>
                                            </button>
                                        @endif
                                        <span class="{{ !$hp->is_sold_out && !$hpChoice ? 'btn-night hidden sm:inline-flex' : 'btn-light' }} gap-2 px-4 sm:px-6 h-10 sm:h-12 rounded-full text-xs sm:text-sm">
                                            {{ $hpChoice ? ($hp->isPackage() ? 'Voir le pack' : 'Choisir la taille') : "Voir l'offre" }} <i class="fa-solid fa-arrow-right transition-transform group-hover:translate-x-1" aria-hidden="true"></i>
                                        </span>
                                    </div>
                                </div>

                                <div class="col-span-2 relative flex items-center justify-center p-3 sm:p-6 lg:p-8">
                                    {{-- carré arrondi blanc incliné derrière le produit (forme du logo) --}}
                                    <div class="absolute w-[82%] aspect-square rounded-[30%] bg-white/15 rotate-6" aria-hidden="true"></div>
                                    @if($hp->featured_image_url)
                                        <div class="relative w-full max-w-[19rem] aspect-square rounded-[1.75rem] overflow-hidden bg-white ring-4 ring-white shadow-[0_30px_60px_-24px_rgba(60,18,3,.9)] -rotate-3 group-hover:rotate-0 transition-transform duration-700">
                                            <img src="{{ $hp->featured_image_url }}" alt="{{ $hp->name }}"
                                                 @if($loop->first) fetchpriority="high" @else loading="lazy" @endif
                                                 class="w-full h-full object-cover transition-transform duration-[1.5s] group-hover:scale-105">
                                        </div>
                                    @endif
                                </div>
                            </a>
                        @endforeach

                        @if($heroProducts->count() > 1)
                            <button type="button" @click="prev(); play()" aria-label="Produit précédent"
                                    class="hidden sm:flex absolute right-16 bottom-4 z-20 w-10 h-10 rounded-full bg-white/15 text-white ring-1 ring-white/30 backdrop-blur items-center justify-center hover:bg-white hover:text-terracotta-600 transition">
                                <i class="fa-solid fa-chevron-left text-sm" aria-hidden="true"></i>
                            </button>
                            <button type="button" @click="next(); play()" aria-label="Produit suivant"
                                    class="hidden sm:flex absolute right-4 bottom-4 z-20 w-10 h-10 rounded-full bg-white/15 text-white ring-1 ring-white/30 backdrop-blur items-center justify-center hover:bg-white hover:text-terracotta-600 transition">
                                <i class="fa-solid fa-chevron-right text-sm" aria-hidden="true"></i>
                            </button>

                            <div class="absolute bottom-4 left-5 sm:left-8 lg:left-12 z-20 flex gap-1.5">
                                @foreach($heroProducts as $idx => $hp)
                                    <button type="button" @click="i = {{ $idx }}; play()"
                                            :aria-current="i === {{ $idx }} ? 'true' : 'false'"
                                            aria-label="Aller au produit {{ $idx + 1 }}"
                                            class="h-1.5 rounded-full transition-all duration-300"
                                            :class="i === {{ $idx }} ? 'w-8 bg-white' : 'w-1.5 bg-white/40 hover:bg-white/70'"></button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @else
                    <div class="relative h-64 sm:h-80 lg:h-[26rem] rounded-[2rem] overflow-hidden bg-brand flex flex-col items-center justify-center text-center p-8 text-white">
                        <div class="absolute inset-0 bg-circuit opacity-90 pointer-events-none" aria-hidden="true"></div>
                        <p class="relative font-display text-3xl lg:text-5xl font-extrabold tracking-tight">Le shopping, sans friction.</p>
                        <p class="relative mt-3 text-white/80">Nos premiers produits arrivent très vite.</p>
                    </div>
                @endif
            </div>

            {{-- Avantages --}}
            <aside class="lg:col-span-3 grid grid-cols-2 lg:grid-cols-1 gap-3 lg:gap-4">
                @foreach([
                    ['fa-hand-holding-dollar', 'Paiement à la livraison', 'Vous payez à la réception.'],
                    ['fa-truck-fast',          'Livraison rapide',        'Abidjan et toute la Côte d\'Ivoire.'],
                    ['fa-bolt',                'Commande express',        'Sans création de compte.'],
                ] as [$icon, $title, $text])
                    <div class="group bg-white rounded-2xl p-3 lg:p-4 flex items-center gap-3 ring-1 ring-ink/5 shadow-soft hover:ring-terracotta-300 transition">
                        <span class="hex shrink-0 w-10 h-10 lg:w-12 lg:h-12 bg-terracotta-50 text-terracotta-600 group-hover:bg-terracotta-600 group-hover:text-white flex items-center justify-center transition-colors">
                            <i class="fa-solid {{ $icon }}" aria-hidden="true"></i>
                        </span>
                        <span class="min-w-0">
                            <strong class="block text-xs lg:text-sm font-bold leading-tight">{{ $title }}</strong>
                            <span class="hidden sm:block text-[11px] lg:text-xs text-ink-muted">{{ $text }}</span>
                        </span>
                    </div>
                @endforeach

                @if($whatsappLink)
                    <a href="{{ $whatsappLink }}" target="_blank" rel="noopener"
                       class="rounded-2xl p-3 lg:p-4 flex items-center gap-3 bg-[#25D366] text-white hover:brightness-110 transition shadow-[0_12px_30px_-12px_rgba(37,211,102,.8)]">
                        <i class="fa-brands fa-whatsapp text-3xl lg:text-4xl" aria-hidden="true"></i>
                        <span>
                            <strong class="block text-xs lg:text-sm leading-tight">Une question ?</strong>
                            <span class="text-[11px] lg:text-xs text-white/90">Écrivez-nous</span>
                        </span>
                    </a>
                @endif
            </aside>
        </div>
        @endunless
    </div>
</section>

@unless($isFiltered)

{{-- =============== BANDES DE PRODUITS =============== --}}
@foreach([
    ['promos',     'Offres du moment', 'À saisir avant qu\'il ne soit trop tard', 'fa-tag',                  'bg-terracotta-600 text-white', $deals],
    ['nouveautes', 'Nouveautés',       'Tout juste arrivés en boutique',          'fa-wand-magic-sparkles',  'bg-night-900 text-gold-300',   $newArrivals],
    ['favoris',    'Coups de cœur',    'Les préférés de nos clients',             'fa-heart',                'bg-terracotta-100 text-terracotta-600', $favorites],
] as [$key, $title, $subtitle, $icon, $grad, $items])
    @if($items->isNotEmpty())
        <section class="pt-10 lg:pt-14">
            <div class="max-w-7xl mx-auto px-4 lg:px-10">
                <div class="flex items-end justify-between gap-4 mb-5 lg:mb-7">
                    <div class="flex items-center gap-3 lg:gap-4">
                        <span class="hex shrink-0 w-11 h-11 lg:w-14 lg:h-14 {{ $grad }} flex items-center justify-center shadow-soft -rotate-6">
                            <i class="fa-solid {{ $icon }} lg:text-xl" aria-hidden="true"></i>
                        </span>
                        <div>
                            <h2 class="font-display font-extrabold text-2xl lg:text-4xl tracking-tight leading-none">{{ $title }}</h2>
                            <p class="mt-1 text-xs lg:text-sm text-ink-muted">{{ $subtitle }}</p>
                        </div>
                    </div>
                    <a href="{{ route('home', ['selection' => $key]) }}"
                       class="group shrink-0 inline-flex items-center gap-2 h-9 pl-4 pr-1 rounded-full bg-white ring-1 ring-ink/10 text-sm font-semibold hover:ring-terracotta-400 hover:text-terracotta-600 transition">
                        Voir tout
                        <span class="w-7 h-7 rounded-full bg-terracotta-600 text-white flex items-center justify-center group-hover:translate-x-0.5 transition-transform">
                            <i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i>
                        </span>
                    </a>
                </div>

                <div class="flex gap-3 lg:gap-4 overflow-x-auto snap-x snap-mandatory pt-1 pb-4 -mx-4 px-4 lg:mx-0 lg:px-0
                            [scrollbar-width:thin]
                            [&>article]:w-40 sm:[&>article]:w-44 lg:[&>article]:w-52 [&>article]:shrink-0 [&>article]:snap-start">
                    @include('landing.partials.product-cards', ['products' => $items, 'animate' => false])
                </div>
            </div>
        </section>
    @endif
@endforeach

@endunless

{{-- =============== CATALOGUE / RÉSULTATS =============== --}}
<section id="featured" class="py-12 lg:py-16 scroll-mt-24">
    <div class="max-w-7xl mx-auto px-4 lg:px-10">

        <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3 mb-5 lg:mb-8">
            <div>
                @if($isFiltered)
                    <p class="eyebrow text-terracotta-600 mb-2">{{ $q !== '' ? 'Recherche' : 'Sélection' }}</p>
                    <h1 class="font-display font-extrabold text-3xl lg:text-5xl tracking-tight leading-[1]">
                        @if($q !== '')
                            Résultats pour <span class="italic">« {{ $q }} »</span>
                        @else
                            {{ $activeCategory?->name ?? $selectionLabel }}
                        @endif
                    </h1>
                @else
                    <p class="eyebrow text-terracotta-600 mb-2">Le catalogue</p>
                    <h2 class="font-display font-extrabold text-3xl lg:text-5xl tracking-tight">Tous nos <span class="text-terracotta-600">produits</span></h2>
                @endif
                <p class="mt-1.5 text-sm text-ink-muted">
                    {{ $products->total() }} {{ Str::plural('produit', $products->total()) }}
                </p>
            </div>

            {{-- Filtres actifs, retirables un par un --}}
            @if($isFiltered)
                @php
                    $keep = fn (array $drop) => array_filter([
                        'q'         => in_array('q', $drop) ? null : $q,
                        'categorie' => in_array('categorie', $drop) ? null : $activeCategory?->id,
                        'selection' => in_array('selection', $drop) ? null : $selection,
                    ]);
                @endphp
                <div class="flex flex-wrap items-center gap-2">
                    @if($q !== '')
                        <a href="{{ route('home', $keep(['q'])) }}" class="inline-flex items-center gap-2 h-8 px-3 rounded-full bg-terracotta-50 text-terracotta-700 text-xs font-semibold ring-1 ring-terracotta-200 hover:bg-terracotta-600 hover:text-white transition-colors">
                            « {{ Str::limit($q, 24) }} » <i class="fa-solid fa-xmark" aria-label="Retirer"></i>
                        </a>
                    @endif
                    @if($activeCategory)
                        <a href="{{ route('home', $keep(['categorie'])) }}" class="inline-flex items-center gap-2 h-8 px-3 rounded-full bg-terracotta-50 text-terracotta-700 text-xs font-semibold ring-1 ring-terracotta-200 hover:bg-terracotta-600 hover:text-white transition-colors">
                            {{ $activeCategory->name }} <i class="fa-solid fa-xmark" aria-label="Retirer"></i>
                        </a>
                    @endif
                    @if($selection)
                        <a href="{{ route('home', $keep(['selection'])) }}" class="inline-flex items-center gap-2 h-8 px-3 rounded-full bg-terracotta-50 text-terracotta-700 text-xs font-semibold ring-1 ring-terracotta-200 hover:bg-terracotta-600 hover:text-white transition-colors">
                            {{ $selectionLabel }} <i class="fa-solid fa-xmark" aria-label="Retirer"></i>
                        </a>
                    @endif
                    <a href="{{ route('home') }}" class="text-xs font-semibold underline underline-offset-4 hover:text-terracotta-500">Tout effacer</a>
                </div>
            @endif
        </div>

        @if($products->isEmpty())
            <div class="text-center py-16 bg-white rounded-[2rem] ring-1 ring-ink/5 shadow-soft">
                <span class="hex mx-auto w-16 h-16 bg-terracotta-600 text-white flex items-center justify-center">
                    <i class="fa-regular fa-face-smile text-2xl" aria-hidden="true"></i>
                </span>
                @if($isFiltered)
                    <p class="font-display text-2xl mt-4">Aucun produit trouvé</p>
                    <p class="text-ink-muted mt-2 max-w-md mx-auto">Vérifiez l'orthographe ou essayez un mot plus court, ou parcourez une catégorie.</p>
                    <div class="mt-6 flex flex-wrap justify-center gap-2 px-4">
                        @foreach($categories->take(8) as $cat)
                            <a href="{{ route('home', ['categorie' => $cat->id]) }}" class="{{ $chipBase }} {{ $chipLight }}">{{ $cat->name }}</a>
                        @endforeach
                    </div>
                    <a href="{{ route('home') }}" class="btn-primary mt-6 gap-2 px-6 h-11 rounded-full text-sm font-semibold">Voir tous les produits</a>
                @else
                    <p class="font-display text-2xl mt-4">Bientôt dans la boutique</p>
                    <p class="text-ink-muted mt-2">Nos produits arrivent très vite.</p>
                @endif
            </div>
        @else
            <div id="products-grid" class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 sm:gap-4 lg:gap-5">
                @include('landing.partials.product-cards', ['products' => $products, 'animate' => true])
            </div>

            @if($products->hasMorePages())
                <div id="load-more-wrap" class="mt-10 lg:mt-14 text-center">
                    <p id="load-more-status" class="text-sm text-ink-muted mb-4">
                        {{ $products->count() }} sur {{ $products->total() }} produits
                    </p>
                    {{-- Fonctionne aussi sans JavaScript (lien vers la page suivante, indexable) --}}
                    <a id="load-more" href="{{ $products->nextPageUrl() }}#featured"
                       data-next="{{ $products->nextPageUrl() }}"
                       class="btn-ghost gap-2 px-7 h-12 rounded-full font-semibold text-sm">
                        Voir plus de produits
                        <i class="fa-solid fa-chevron-down text-xs" aria-hidden="true"></i>
                    </a>
                </div>
            @endif
        @endif
    </div>
</section>

{{-- =============== À PROPOS / PROMESSE =============== --}}
<section id="about" class="relative bg-white py-20 lg:py-28 overflow-hidden scroll-mt-20">
    <div class="absolute inset-0 bg-dots-ink opacity-50 mask-fade-y pointer-events-none" aria-hidden="true"></div>

    <div class="relative max-w-6xl mx-auto px-5 lg:px-10">
        <div class="text-center max-w-3xl mx-auto">
            <p class="drop-badge reveal">Notre promesse</p>
            <h2 class="mt-4 font-display font-extrabold text-4xl lg:text-[3.4rem] leading-[1.02] tracking-tight reveal" style="transition-delay:.05s">
                Une boutique conçue
                <span class="block text-terracotta-600">pour vous faire gagner du temps.</span>
            </h2>
            <p class="mt-6 text-ink-muted text-lg leading-relaxed reveal" style="transition-delay:.1s">
                Chez {{ $banniere?->appelation ?? 'Shop DropDown' }}, vous n'avez qu'à choisir. Pas de création de compte avant d'acheter,
                pas de paiement anticipé, pas de surprise. Nous préparons, nous livrons, vous payez sur place.
            </p>
        </div>

        <ol class="mt-14 grid sm:grid-cols-2 lg:grid-cols-4 gap-4 lg:gap-5">
            @foreach([
                ['01', 'fa-magnifying-glass',    'Choisissez',      'Parcourez notre sélection et ajoutez vos coups de cœur.'],
                ['02', 'fa-bolt',                'Commandez',       'Quelques secondes suffisent, sans créer de compte.'],
                ['03', 'fa-truck-fast',          'Recevez',         'Nous livrons rapidement, partout en Côte d\'Ivoire.'],
                ['04', 'fa-hand-holding-dollar', 'Payez sur place', 'Vous réglez seulement à la réception du colis.'],
            ] as [$num, $icon, $title, $text])
                <li class="reveal group relative rounded-3xl p-6 bg-ivory-50 ring-1 ring-ink/5 overflow-hidden hover:-translate-y-1 hover:bg-white hover:shadow-lift transition-all duration-500" style="transition-delay: {{ $loop->index * .08 }}s">
                    <span class="absolute right-4 top-3 font-display font-extrabold text-6xl text-terracotta-600/10 group-hover:text-terracotta-600/20 transition-colors" aria-hidden="true">{{ $num }}</span>
                    <span class="hex w-14 h-14 {{ $loop->even ? 'bg-night-900 text-gold-300' : 'bg-terracotta-600 text-white' }} flex items-center justify-center text-lg -rotate-6 group-hover:rotate-0 transition-transform">
                        <i class="fa-solid {{ $icon }}" aria-hidden="true"></i>
                    </span>
                    <h3 class="mt-5 font-display text-xl font-extrabold">{{ $title }}</h3>
                    <p class="mt-2 text-sm text-ink-muted leading-relaxed">{{ $text }}</p>
                    @unless($loop->last)
                        <i class="hidden lg:block absolute -right-3 top-1/2 fa-solid fa-chevron-right text-terracotta-300 text-sm" aria-hidden="true"></i>
                    @endunless
                </li>
            @endforeach
        </ol>

        <div class="mt-12 text-center reveal" style="transition-delay:.15s">
            <a href="#featured" class="btn-primary gap-2 px-8 h-14 rounded-full text-sm">
                Commencer à shopper
                <i class="fa-solid fa-arrow-right"></i>
            </a>
        </div>
    </div>
</section>

@endsection

@push('scripts')
<script>
    // Carrousel du hero : défilement auto (désactivé si « réduire les animations »), flèches, pastilles, glissement tactile
    function heroSlider(total) {
        return {
            i: 0,
            total: total,
            timer: null,
            startX: 0,
            init: function () { this.play(); },
            play: function () {
                if (this.total < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
                this.stop();
                var self = this;
                this.timer = setInterval(function () { self.next(); }, 5000);
            },
            stop: function () { clearInterval(this.timer); },
            next: function () { this.i = (this.i + 1) % this.total; },
            prev: function () { this.i = (this.i - 1 + this.total) % this.total; },
            swipeStart: function (e) { this.startX = e.changedTouches[0].clientX; },
            swipeEnd: function (e) {
                var d = e.changedTouches[0].clientX - this.startX;
                if (Math.abs(d) > 40) { d < 0 ? this.next() : this.prev(); this.play(); }
            },
        };
    }
</script>
<script>
    (function () {
        var btn = document.getElementById('load-more');
        if (!btn) return;

        var grid   = document.getElementById('products-grid');
        var status = document.getElementById('load-more-status');
        var wrap   = document.getElementById('load-more-wrap');
        var original = btn.innerHTML;

        btn.addEventListener('click', async function (e) {
            e.preventDefault();
            var next = btn.dataset.next;
            if (!next) return;

            btn.setAttribute('aria-busy', 'true');
            btn.style.pointerEvents = 'none';
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Chargement…';

            try {
                var res = await fetch(next, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!res.ok) throw new Error('Impossible de charger les produits.');
                var data = await res.json();

                grid.insertAdjacentHTML('beforeend', data.html);
                status.textContent = grid.children.length + ' sur ' + data.total + ' produits';

                if (data.next) {
                    btn.dataset.next = data.next;
                    btn.href = data.next + '#featured';
                    btn.innerHTML = original;
                } else {
                    wrap.remove();            // plus rien à charger
                    return;
                }
            } catch (err) {
                btn.innerHTML = original;
                if (window.SD && SD.toast) SD.toast(err.message || 'Erreur réseau', 'error');
            } finally {
                btn.removeAttribute('aria-busy');
                btn.style.pointerEvents = '';
            }
        });
    })();
</script>
@endpush
