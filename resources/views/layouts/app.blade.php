<!DOCTYPE html>
<html lang="fr" class="scroll-smooth theme-sdd">
<head>
    {{-- ═══════════════════════════════════════════════════════════════ CONFIGURATION DE BASE ═══════════════════════════════════════════════════════════════ --}}
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">

    {{-- ═══════════════════════════════════════════════════════════════ PRÉPARATION DES DONNÉES SEO ═══════════════════════════════════════════════════════════════ --}}
    @php
        $siteName        = $banniere?->appelation ?? config('app.name', 'Shop DropDown');
        $siteSlogan      = $banniere?->slogan ?? 'Produits soigneusement sélectionnés, livrés rapidement en Côte d\'Ivoire.';
        $rawTitle        = trim($__env->yieldContent('title'));
        $pageTitle       = $rawTitle ? $rawTitle.' | '.$siteName : $siteName;
        $pageDescription = trim($__env->yieldContent('meta_description')) ?: $siteSlogan;
        $pageKeywords    = trim($__env->yieldContent('meta_keywords')) ?: 'boutique en ligne, e-commerce, Côte d\'Ivoire, Abidjan, livraison, paiement à la livraison, '.$siteName;

        $logoUrl = Storage::url($banniere?->logo ?? 'images/icons/icon-192.png');
        $isAdmin         = auth()->check() && in_array(auth()->user()->role->value, ['admin', 'super_admin'], true);
        $pageImage       = trim($__env->yieldContent('meta_image')) ?: $logoUrl;
        $pageUrl         = url()->current();
        $canonicalUrl    = trim($__env->yieldContent('canonical')) ?: $pageUrl;
        $pageType        = trim($__env->yieldContent('og_type')) ?: 'website';
        $robotsContent   = trim($__env->yieldContent('robots')) ?: 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';
        $themeColor      = '#C2410C';

        // ─── JSON-LD : Organisation ──────────────────────────────────────
        $orgSchema = [
            '@context'           => 'https://schema.org',
            '@type'              => 'OnlineStore',
            'name'               => $siteName,
            'description'        => $pageDescription,
            'url'                => url('/'),
            'email'              => $banniere?->email ?? 'contact@barriservices.com',
            'telephone'          => $banniere?->telephone_principal ?? '+2250708948093',
            'currenciesAccepted' => 'XOF',
            'paymentAccepted'    => 'Cash on Delivery, Mobile Money',
            'address'            => [
                '@type'           => 'PostalAddress',
                'addressLocality' => 'Abidjan',
                'addressRegion'   => 'Abidjan',
                'addressCountry'  => 'CI',
            ],
            'areaServed' => [
                '@type' => 'Country',
                'name'  => "Côte d'Ivoire",
            ],
        ];

        if ($banniere?->slogan) {
            $orgSchema['alternateName'] = $banniere->slogan;
        }

        if ($logoUrl) {
            $orgSchema['logo']  = ['@type' => 'ImageObject', 'url' => $logoUrl];
            $orgSchema['image'] = $logoUrl;
        }

        $contactPoints = [[
            '@type'             => 'ContactPoint',
            'telephone'         => $banniere?->telephone_principal ?? '+2250708948093',
            'contactType'       => 'customer service',
            'areaServed'        => 'CI',
            'availableLanguage' => ['French'],
        ]];

        if ($banniere?->numero_whatsapp) {
            $contactPoints[] = [
                '@type'             => 'ContactPoint',
                'telephone'         => $banniere->numero_whatsapp,
                'contactType'       => 'customer support',
                'availableLanguage' => ['French'],
            ];
        }

        $orgSchema['contactPoint'] = $contactPoints;

        if ($banniere?->lien_whatsapp) {
            $orgSchema['sameAs'] = [$banniere->lien_whatsapp];
        }

        // ─── JSON-LD : Site web ──────────────────────────────────────────
        $websiteSchema = [
            '@context'         => 'https://schema.org',
            '@type'            => 'WebSite',
            'name'             => $siteName,
            'url'              => url('/'),
            'inLanguage'       => 'fr-CI',
            'potentialAction'  => [
                '@type'       => 'SearchAction',
                'target'      => [
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => url('/').'/?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    @endphp

    {{-- ═══════════════════════════════════════════════════════════════ SEO PRIMAIRE ═══════════════════════════════════════════════════════════════ --}}
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <meta name="keywords" content="{{ $pageKeywords }}">
    <meta name="author" content="{{ $siteName }}">
    <meta name="publisher" content="{{ $siteName }}">
    <meta name="copyright" content="© {{ date('Y') }} {{ $siteName }}">

    <meta name="robots" content="{{ $robotsContent }}">
    <meta name="googlebot" content="index, follow">
    <meta name="bingbot" content="index, follow">

    <link rel="canonical" href="{{ $canonicalUrl }}">
    <link rel="alternate" hreflang="fr-CI" href="{{ $canonicalUrl }}">
    <link rel="alternate" hreflang="x-default" href="{{ $canonicalUrl }}">

    {{-- ═══════════════════════════════════════════════════════════════ GÉOLOCALISATION ═══════════════════════════════════════════════════════════════ --}}
    <meta name="geo.region" content="CI-AB">
    <meta name="geo.placename" content="Abidjan">
    <meta name="geo.position" content="5.3599517;-4.0082563">
    <meta name="ICBM" content="5.3599517, -4.0082563">

    {{-- ═══════════════════════════════════════════════════════════════ OPEN GRAPH ═══════════════════════════════════════════════════════════════ --}}
    <meta property="og:type" content="{{ $pageType }}">
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:url" content="{{ $pageUrl }}">
    <meta property="og:image" content="{{ $pageImage }}">
    <meta property="og:image:secure_url" content="{{ $pageImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $pageTitle }}">
    <meta property="og:locale" content="fr_CI">
    <meta property="og:locale:alternate" content="fr_FR">
    @yield('og_extra')

    {{-- ═══════════════════════════════════════════════════════════════ TWITTER / X CARDS ═══════════════════════════════════════════════════════════════ --}}
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $pageDescription }}">
    <meta name="twitter:image" content="{{ $pageImage }}">
    <meta name="twitter:image:alt" content="{{ $pageTitle }}">
    @yield('twitter_extra')

    {{-- ═══════════════════════════════════════════════════════════════ FAVICONS ═══════════════════════════════════════════════════════════════ --}}



    {{-- Icônes PNG statiques (requises pour l'installation PWA) --}}

    <link rel="icon" type="image/png" sizes="32x32" href="{{ Storage::url($banniere?->logo ?? 'images/icons/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ Storage::url($banniere?->logo ?? 'images/icons/icon-192.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ Storage::url($banniere?->logo ?? 'images/icons/apple-touch-icon.png') }}">
    <link rel="shortcut icon" href="{{ Storage::url($banniere?->logo ?? 'images/icons/favicon-32.png') }}">

    {{-- ═══════════════════════════════════════════════════════════════ PWA & APPARENCE MOBILE ═══════════════════════════════════════════════════════════════ --}}
    <meta name="theme-color" content="{{ $themeColor }}">
    <meta name="msapplication-TileColor" content="{{ $themeColor }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="{{ $siteName }}">
    <meta name="application-name" content="{{ $siteName }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="format-detection" content="telephone=yes">
    <meta name="color-scheme" content="light">
    <link rel="manifest" href="{{ route('pwa.manifest') }}">

    {{-- ═══════════════════════════════════════════════════════════════ PERFORMANCE — DNS PREFETCH & PRECONNECT ═══════════════════════════════════════════════════════════════ --}}
    <link rel="dns-prefetch" href="//fonts.googleapis.com">
    <link rel="dns-prefetch" href="//fonts.gstatic.com">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    {{-- ═══════════════════════════════════════════════════════════════ GOOGLE FONTS ═══════════════════════════════════════════════════════════════ --}}
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,600;12..96,700;12..96,800&family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;0,800;1,400&display=swap" rel="stylesheet">

    {{-- ═══════════════════════════════════════════════════════════════ ASSETS APPLICATION ═══════════════════════════════════════════════════════════════ --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    {{-- ═══════════════════════════════════════════════════════════════ DONNÉES STRUCTURÉES (JSON-LD) ═══════════════════════════════════════════════════════════════ --}}
    <script type="application/ld+json">
        {!! json_encode($orgSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
    </script>

    <script type="application/ld+json">
        {!! json_encode($websiteSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
    </script>

    @stack('json-ld')

    {{-- ═══════════════════════════════════════════════════════════════ VÉRIFICATION DES MOTEURS DE RECHERCHE ═══════════════════════════════════════════════════════════════ --}}
    @if(config('services.google.site_verification'))
        <meta name="google-site-verification" content="{{ config('services.google.site_verification') }}">
    @endif

    @if(config('services.bing.site_verification'))
        <meta name="msvalidate.01" content="{{ config('services.bing.site_verification') }}">
    @endif

    {{-- ═══════════════════════════════════════════════════════════════ META PIXEL ═══════════════════════════════════════════════════════════════ --}}
    @include('components.meta-pixel')

    {{-- ═══════════════════════════════════════════════════════════════ SDK GLOBAL Shop DropDown ═══════════════════════════════════════════════════════════════ --}}
    <script>
        window.SD = window.SD || {};

        window.SD.routes = {
            cartStore:   @json(route('cart.store')),
            cartSummary: @json(route('cart.summary')),
        };

        // La logique (addToCart, toast, updateCartUI) vit dans resources/js/app.js.
        // Tant que ce fichier n'est pas chargé, les clics sont mis en file d'attente puis rejoués.
        window.SD._queue = [];
        window.SD.addToCart = function () { window.SD._queue.push(arguments); };
    </script>

    @stack('head')
</head>

@php
    // Nom de marque façon logo : premier mot en encre, la suite en orange (« Shop » + « DropDown »)
    $brandParts = preg_split('/\s+/u', trim($siteName), 2);
    $brandMain  = $brandParts[0] ?? $siteName;
    $brandSub   = $brandParts[1] ?? null;
    $brandInitial = mb_strtoupper(mb_substr($siteName, 0, 1));
    $hasCustomLogo = (bool) $banniere?->logo;

    $waNumber = $banniere?->numero_whatsapp ? preg_replace('/[^0-9]/', '', $banniere->numero_whatsapp) : null;
    $waLink   = $waNumber ? 'https://wa.me/'.$waNumber : ($banniere?->lien_whatsapp ?: null);

    $navLinks = [
        ['Boutique',        route('home'),               'fa-store'],
        ['Coups de cœur',   route('home').'#featured',   'fa-heart'],
        ['À propos',        route('home').'#about',      'fa-star'],
        ['Contact',         route('home').'#contact',    'fa-headset'],
    ];
@endphp

<body class="antialiased bg-ivory-50 text-ink" x-data="{ mobileMenu: false, scrolled: false }"
      @scroll.window.passive="scrolled = window.scrollY > 24"
      :class="{ 'overflow-hidden lg:overflow-auto': mobileMenu }">

    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] focus:bg-terracotta-600 focus:text-white focus:px-4 focus:py-2 focus:rounded-full focus:font-semibold">Aller au contenu</a>

    {{-- =============== BANDEAU D'ANNONCES (défilant) =============== --}}
    <div class="bg-terracotta-600 text-[11px] sm:text-xs font-medium text-white overflow-hidden">
        <div class="flex w-max animate-marquee hover:[animation-play-state:paused]">
            @for($r = 0; $r < 2; $r++)
                <ul class="flex shrink-0 items-center gap-10 px-5 h-9" @if($r) aria-hidden="true" @endif>
                    <li class="flex items-center gap-2"><i class="fa-solid fa-truck-fast text-white/80"></i> Livraison rapide partout en Côte d'Ivoire</li>
                    <li class="flex items-center gap-2"><i class="fa-solid fa-square text-[6px] text-white/50"></i></li>
                    <li class="flex items-center gap-2"><i class="fa-solid fa-hand-holding-dollar text-white/80"></i> Paiement à la livraison</li>
                    <li class="flex items-center gap-2"><i class="fa-solid fa-square text-[6px] text-white/50"></i></li>
                    <li class="flex items-center gap-2"><i class="fa-solid fa-bolt text-white/80"></i> Commande express, sans compte</li>
                    <li class="flex items-center gap-2"><i class="fa-solid fa-square text-[6px] text-white/50"></i></li>
                    <li class="flex items-center gap-2"><i class="fa-solid fa-arrow-rotate-left text-white/80"></i> Retour sous 7 jours</li>
                    <li class="flex items-center gap-2"><i class="fa-solid fa-square text-[6px] text-white/50"></i></li>
                    <li class="flex items-center gap-2"><i class="fa-brands fa-whatsapp text-white/80"></i> Service client réactif sur WhatsApp</li>
                    <li class="flex items-center gap-2"><i class="fa-solid fa-square text-[6px] text-white/50"></i></li>
                </ul>
            @endfor
        </div>
    </div>

    {{-- =============== NAVIGATION =============== --}}
    <header class="sticky top-0 z-40 bg-white/85 backdrop-blur-xl border-b transition-all duration-300"
            :class="scrolled ? 'border-ink/10 shadow-[0_12px_30px_-22px_rgba(31,20,14,.45)]' : 'border-transparent'">
        <nav class="relative max-w-7xl mx-auto px-4 lg:px-10 h-16 lg:h-[4.5rem] flex items-center justify-between gap-4" aria-label="Navigation principale">

            <a href="{{ route('home') }}" class="flex items-center gap-2.5 group min-w-0" aria-label="{{ $siteName }} - Retour à l'accueil">
                @if($hasCustomLogo)
                    <img src="{{ $logoUrl }}" alt="" width="44" height="44"
                         class="shrink-0 w-10 h-10 lg:w-11 lg:h-11 rounded-[24%] object-cover shadow-[0_8px_18px_-10px_rgba(194,65,12,.9)] transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-105">
                @else
                    <span class="brand-mark shrink-0 w-10 h-10 lg:w-11 lg:h-11 text-xl lg:text-2xl transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-105" aria-hidden="true">{{ $brandInitial }}</span>
                @endif
                <span class="font-display font-extrabold text-xl lg:text-2xl tracking-tight leading-none truncate">
                    <span class="text-ink">{{ $brandMain }}</span>@if($brandSub) <span class="text-terracotta-600">{{ $brandSub }}</span>@endif
                </span>
            </a>

            <div class="hidden lg:flex items-center gap-1 p-1 rounded-full bg-ivory-100/80 ring-1 ring-ink/5">
                @foreach($navLinks as [$label, $url])
                    <a href="{{ $url }}"
                       class="px-4 h-9 inline-flex items-center rounded-full text-sm font-semibold transition-colors
                              {{ $loop->first && request()->routeIs('home') ? 'bg-white text-terracotta-600 shadow-soft' : 'text-ink-soft hover:text-terracotta-600 hover:bg-white/70' }}"
                       @if($loop->first && request()->routeIs('home')) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </div>

            <div class="flex items-center gap-1.5 lg:gap-2.5">

                @auth
                    <div x-data="{ open: false }" @click.outside="open = false" class="relative hidden sm:block">
                        <button @click="open = !open"
                                class="inline-flex items-center gap-2 h-10 pl-1 pr-3 rounded-full text-sm font-semibold text-ink hover:bg-ivory-100 ring-1 ring-ink/10 transition-colors"
                                :aria-expanded="open" aria-haspopup="true">
                            <span class="w-8 h-8 rounded-full bg-terracotta-600 text-white flex items-center justify-center text-xs font-bold">
                                {{ auth()->user()->initials }}
                            </span>
                            <span class="hidden xl:inline">{{ auth()->user()->first_name ?: 'Mon compte' }}</span>
                            <i class="fa-solid fa-chevron-down text-[10px] transition-transform" :class="open ? 'rotate-180' : ''"></i>
                        </button>

                        <div x-show="open" x-cloak x-transition.origin.top.right
                             class="absolute right-0 mt-3 w-64 bg-white text-ink rounded-2xl shadow-[0_24px_60px_-20px_rgba(31,20,14,.35)] ring-1 ring-ink/5 overflow-hidden">
                            <div class="px-4 py-4 bg-brand relative overflow-hidden">
                                <div class="absolute inset-0 bg-circuit opacity-70" aria-hidden="true"></div>
                                <p class="relative text-[11px] uppercase tracking-widest text-white/75">Connecté en tant que</p>
                                <p class="relative mt-0.5 text-sm font-semibold truncate">{{ auth()->user()->email }}</p>
                            </div>

                            @if($isAdmin)
                                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-ivory-100 transition-colors">
                                    <i class="fa-solid fa-gauge-high text-terracotta-600 w-4"></i> Tableau de bord
                                </a>
                            @endif
                            <a href="{{ route('customer.dashboard') }}" class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-ivory-100 transition-colors">
                                <i class="fa-solid fa-user text-terracotta-600 w-4"></i> Mon compte
                            </a>
                            <a href="{{ route('customer.orders.index') }}" class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-ivory-100 transition-colors">
                                <i class="fa-solid fa-bag-shopping text-terracotta-600 w-4"></i> Mes commandes
                            </a>
                            <a href="{{ route('customer.profile.edit') }}" class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-ivory-100 transition-colors">
                                <i class="fa-solid fa-user-pen text-terracotta-600 w-4"></i> Mon profil
                            </a>
                            <form method="POST" action="{{ route('logout') }}" class="border-t border-ink/5">
                                @csrf
                                <button type="submit" class="w-full flex items-center gap-3 px-4 py-3 text-sm text-red-600 hover:bg-red-50 transition-colors">
                                    <i class="fa-solid fa-right-from-bracket w-4"></i> Se déconnecter
                                </button>
                            </form>
                        </div>
                    </div>
                @else
                    <a href="{{ route('checkout.index') }}"
                       class="hidden sm:inline-flex items-center gap-2 h-10 px-3.5 rounded-full text-sm font-semibold text-ink-soft hover:text-terracotta-600 hover:bg-ivory-100 transition-colors">
                        <i class="fa-regular fa-user text-base"></i>
                        <span class="hidden xl:inline">Se connecter</span>
                    </a>
                @endauth

                <a href="{{ route('cart.index') }}"
                   class="btn-primary relative gap-2 px-3.5 lg:px-5 h-10 lg:h-11 rounded-full text-sm"
                   aria-label="Voir mon panier">
                    <i class="fa-solid fa-bag-shopping text-base"></i>
                    <span id="cart-summary-label" class="hidden sm:inline">{{ $cart->formatted_subtotal ?? '0 FCFA' }}</span>
                    <span id="cart-badge"
                          class="{{ isset($cart) && $cart->items_count > 0 ? 'flex' : 'hidden' }} absolute -top-1.5 -right-1.5 min-w-5 h-5 px-1 bg-night-900 text-white text-[10px] font-bold rounded-full items-center justify-center ring-2 ring-white">
                        {{ $cart->items_count ?? '' }}
                    </span>
                </a>

                <button @click="mobileMenu = true"
                        class="lg:hidden w-10 h-10 inline-flex items-center justify-center rounded-full text-ink hover:bg-ivory-100"
                        aria-label="Ouvrir le menu">
                    <i class="fa-solid fa-bars-staggered text-xl"></i>
                </button>
            </div>
        </nav>
    </header>

    {{-- =============== MOBILE DRAWER =============== --}}
    <div x-show="mobileMenu" x-cloak class="fixed inset-0 z-50 lg:hidden" x-transition.opacity>
        <div @click="mobileMenu = false" class="absolute inset-0 bg-night-950/60 backdrop-blur-sm"></div>

        <aside class="absolute top-0 right-0 h-full w-full sm:w-96 bg-ivory-50 text-ink shadow-2xl flex flex-col overflow-hidden"
               x-show="mobileMenu" x-transition:enter="transition ease-out duration-300"
               x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
               x-transition:leave="transition ease-in duration-200" x-transition:leave-start="translate-x-0"
               x-transition:leave-end="translate-x-full">

            <div class="relative bg-brand overflow-hidden">
                <div class="absolute inset-0 bg-circuit opacity-80 pointer-events-none" aria-hidden="true"></div>
                <div class="relative flex items-center justify-between px-6 h-16">
                    <span class="flex items-center gap-2.5">
                        <span class="w-9 h-9 rounded-[24%] bg-white text-terracotta-600 flex items-center justify-center font-display font-extrabold text-lg" aria-hidden="true">{{ $brandInitial }}</span>
                        <span class="font-display font-extrabold text-xl tracking-tight text-white">{{ $siteName }}</span>
                    </span>
                    <button @click="mobileMenu = false"
                            class="w-10 h-10 inline-flex items-center justify-center rounded-full text-white hover:bg-white/15"
                            aria-label="Fermer le menu">
                        <i class="fa-solid fa-xmark text-xl"></i>
                    </button>
                </div>
            </div>

            <nav class="relative flex-1 overflow-y-auto px-5 py-6 flex flex-col gap-2" aria-label="Navigation mobile">
                @foreach($navLinks as [$label, $url, $icon])
                    <a @click="mobileMenu = false" href="{{ $url }}"
                       class="group p-3 rounded-2xl bg-white ring-1 ring-ink/5 flex items-center gap-4 text-lg font-display font-bold hover:ring-terracotta-300 hover:text-terracotta-600 transition">
                        <span class="hex w-11 h-11 bg-terracotta-50 group-hover:bg-terracotta-600 group-hover:text-white flex items-center justify-center text-sm text-terracotta-600 transition-colors">
                            <i class="fa-solid {{ $icon }}"></i>
                        </span>
                        <span class="flex-1">{{ $label }}</span>
                        <i class="fa-solid fa-arrow-right text-sm text-ink/30 group-hover:translate-x-1 group-hover:text-terracotta-600 transition"></i>
                    </a>
                @endforeach

                <div class="mt-6 flex flex-col gap-3">
                    @auth
                        @if($isAdmin)
                            <a href="{{ route('admin.dashboard') }}" class="btn-night px-5 py-3 rounded-full text-center text-sm">
                                <i class="fa-solid fa-gauge-high mr-2"></i> Tableau de bord
                            </a>
                        @endif
                        <a href="{{ route('customer.dashboard') }}" class="btn-night px-5 py-3 rounded-full text-center text-sm">
                            <i class="fa-solid fa-user mr-2"></i> Mon compte
                        </a>
                    @else
                        <a href="{{ route('checkout.index') }}" class="btn-night px-5 py-3 rounded-full text-center text-sm">
                            <i class="fa-solid fa-right-to-bracket mr-2"></i> Se connecter
                        </a>
                    @endauth
                    <button type="button" data-pwa-install style="display:none"
                            class="btn-ghost px-5 py-3 rounded-full text-center text-sm">
                        <i class="fa-solid fa-mobile-screen-button mr-2"></i> Installer l'application
                    </button>
                    <a href="{{ route('cart.index') }}" class="btn-primary px-5 py-3.5 rounded-full text-center text-sm">
                        <i class="fa-solid fa-bag-shopping mr-2"></i>
                        Voir mon panier
                        @if (isset($cart) && $cart->items_count > 0)
                            · {{ $cart->items_count }}
                        @endif
                    </a>
                </div>
            </nav>

            <div class="relative px-6 py-5 border-t border-ink/5 text-xs text-ink-muted flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-terracotta-600"></i>
                Livraison partout en Côte d'Ivoire
            </div>
        </aside>
    </div>

    {{-- =============== FLASH MESSAGES =============== --}}
    @if (session()->hasAny(['success', 'error', 'warning']))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4500)" x-transition
             class="fixed top-28 right-5 z-50 max-w-sm">
            @if (session('success'))
                <div class="bg-white border-l-4 border-jade-500 text-ink rounded-2xl shadow-lift px-5 py-4 flex items-start gap-3">
                    <i class="fa-solid fa-circle-check text-lg mt-0.5 text-jade-500"></i>
                    <p class="text-sm font-medium">{{ session('success') }}</p>
                </div>
            @elseif(session('error'))
                <div class="bg-white border-l-4 border-red-500 text-ink rounded-2xl shadow-lift px-5 py-4 flex items-start gap-3">
                    <i class="fa-solid fa-triangle-exclamation text-lg mt-0.5 text-red-500"></i>
                    <p class="text-sm font-medium">{{ session('error') }}</p>
                </div>
            @elseif(session('warning'))
                <div class="bg-white border-l-4 border-terracotta-500 text-ink rounded-2xl shadow-lift px-5 py-4 flex items-start gap-3">
                    <i class="fa-solid fa-circle-info text-lg mt-0.5 text-terracotta-600"></i>
                    <p class="text-sm font-medium">{{ session('warning') }}</p>
                </div>
            @endif
        </div>
    @endif

    <main id="contenu">
        @yield('content')
    </main>

    {{-- =============== BOUTON WHATSAPP FLOTTANT =============== --}}
    @if($waLink && !request()->routeIs('products.show', 'checkout.*', 'cart.*'))
        <a href="{{ $waLink }}" target="_blank" rel="noopener"
           class="group fixed bottom-5 left-5 z-30 flex items-center gap-2 h-14 pl-4 pr-4 rounded-full bg-[#25D366] text-white shadow-[0_12px_30px_-8px_rgba(37,211,102,.7)] hover:pr-5 transition-all"
           aria-label="Nous écrire sur WhatsApp">
            <span class="absolute inset-0 rounded-full bg-[#25D366] animate-ping opacity-25" aria-hidden="true"></span>
            <i class="relative fa-brands fa-whatsapp text-2xl"></i>
            <span class="relative max-w-0 overflow-hidden whitespace-nowrap text-sm font-semibold group-hover:max-w-40 transition-all duration-300">Une question ?</span>
        </a>
    @endif

    {{-- =============== FOOTER =============== --}}
    <footer id="contact" class="relative {{ request()->routeIs('home') ? '' : 'mt-24' }}">

        {{-- Carte d'appel à l'action, posée à cheval sur le pied de page --}}
        <div class="relative z-10 max-w-7xl mx-auto px-4 lg:px-10">
            <div class="relative bg-brand rounded-[2rem] overflow-hidden px-6 py-8 lg:px-12 lg:py-10 flex flex-col lg:flex-row lg:items-center gap-6 lg:gap-10 shadow-[0_30px_60px_-30px_rgba(194,65,12,.9)]">
                <div class="absolute inset-0 bg-circuit opacity-90 pointer-events-none" aria-hidden="true"></div>
                <div class="absolute -right-10 -bottom-16 w-56 h-56 rounded-[30%] bg-white/10 rotate-12 pointer-events-none" aria-hidden="true"></div>
                <div class="relative flex-1">
                    <p class="eyebrow text-white/80">{{ $siteName }}</p>
                    <h3 class="mt-2 font-display font-extrabold text-3xl lg:text-[2.6rem] leading-[1.05] tracking-tight">
                        Commandez aujourd'hui, recevez vite.
                    </h3>
                    <p class="mt-2 text-white/80 max-w-xl">Livraison partout en Côte d'Ivoire avec soin et rapidité. Paiement à la livraison, sans friction.</p>
                </div>
                <div class="relative flex flex-wrap gap-3">
                    <a href="{{ route('home') }}#featured" class="btn-light gap-2 h-12 px-6 rounded-full text-sm">
                        <i class="fa-solid fa-bag-shopping"></i> Voir la boutique
                    </a>
                    @if($waLink)
                        <a href="{{ $waLink }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 h-12 px-6 rounded-full bg-night-900 text-white text-sm font-semibold hover:bg-night-700 transition">
                            <i class="fa-brands fa-whatsapp text-lg text-[#25D366]"></i> WhatsApp
                        </a>
                    @endif
                </div>
            </div>
        </div>

        <div class="relative bg-night text-white -mt-20 pt-28 overflow-hidden">
            <div class="absolute inset-0 bg-dots opacity-[.15] mask-fade-b pointer-events-none" aria-hidden="true"></div>

            {{-- Garanties --}}
            <div class="relative max-w-7xl mx-auto px-5 lg:px-10 pb-10 grid grid-cols-2 lg:grid-cols-4 gap-4 lg:gap-6 border-b border-white/10">
                @foreach([
                    ['fa-truck-fast',         'Livraison rapide',      'Abidjan & toute la Côte d\'Ivoire'],
                    ['fa-hand-holding-dollar','Paiement à la livraison','Vous payez à la réception'],
                    ['fa-arrow-rotate-left',  'Retour sous 7 jours',   'Achetez l\'esprit tranquille'],
                    ['fa-headset',            'Support réactif',       'Une équipe à votre écoute'],
                ] as [$icon, $title, $text])
                    <div class="flex items-center gap-3">
                        <span class="hex shrink-0 w-12 h-12 bg-terracotta-600/20 ring-1 ring-terracotta-400/30 flex items-center justify-center text-gold-300">
                            <i class="fa-solid {{ $icon }}"></i>
                        </span>
                        <span>
                            <strong class="block text-sm font-semibold">{{ $title }}</strong>
                            <span class="block text-xs text-white/55">{{ $text }}</span>
                        </span>
                    </div>
                @endforeach
            </div>

            <div class="relative max-w-7xl mx-auto px-5 lg:px-10 py-14 lg:py-16 grid md:grid-cols-2 lg:grid-cols-4 gap-12">
                <div class="lg:col-span-2">
                    <p class="flex items-center gap-3">
                        <span class="brand-mark w-12 h-12 text-2xl" aria-hidden="true">{{ $brandInitial }}</span>
                        <span class="font-display font-extrabold text-3xl lg:text-4xl tracking-tight leading-none">
                            {{ $brandMain }}@if($brandSub) <span class="text-gold-400">{{ $brandSub }}</span>@endif
                        </span>
                    </p>
                    <p class="mt-5 text-white/65 max-w-md">{{ $siteSlogan }}</p>
                    @if($waLink)
                        <a href="{{ $waLink }}" target="_blank" rel="noopener" class="mt-6 inline-flex items-center gap-2 h-11 px-5 rounded-full bg-[#25D366] text-white text-sm font-semibold hover:brightness-110 transition">
                            <i class="fa-brands fa-whatsapp text-lg"></i> Écrivez-nous sur WhatsApp
                        </a>
                    @endif
                </div>

                <div>
                    <h4 class="eyebrow text-gold-300 mb-5">Navigation</h4>
                    <ul class="space-y-3 text-sm text-white/75">
                        <li><a href="{{ route('home') }}" class="hover:text-gold-300 transition-colors">Accueil</a></li>
                        <li><a href="{{ route('cart.index') }}" class="hover:text-gold-300 transition-colors">Panier</a></li>
                        <li><a href="{{ route('checkout.index') }}" class="hover:text-gold-300 transition-colors">Commander</a></li>
                        @auth
                            @if($isAdmin)
                                <li><a href="{{ route('admin.dashboard') }}" class="hover:text-gold-300 transition-colors">Tableau de bord</a></li>
                            @endif
                            <li><a href="{{ route('customer.dashboard') }}" class="hover:text-gold-300 transition-colors">Mon compte</a></li>
                        @endauth
                        <li><button type="button" data-pwa-install style="display:none" class="hover:text-gold-300 text-left transition-colors">
                                <i class="fa-solid fa-download mr-1"></i>Installer l'application</button></li>
                    </ul>
                </div>

                <div>
                    <h4 class="eyebrow text-gold-300 mb-5">Contact</h4>
                    <ul class="space-y-3 text-sm text-white/75">
                        <li class="flex items-start gap-3"><i class="fa-solid fa-location-dot mt-1 text-gold-400"></i>Abidjan, Côte d'Ivoire</li>
                        <li class="flex items-start gap-3 break-all"><i class="fa-solid fa-envelope mt-1 text-gold-400"></i>{{ $banniere?->email ?? 'contact@barriservices.com' }}</li>
                        @if($banniere?->telephone_principal)
                            <li class="flex items-start gap-3"><i class="fa-solid fa-phone mt-1 text-gold-400"></i><a href="tel:{{ preg_replace('/\s+/', '', $banniere->telephone_principal) }}" class="hover:text-gold-300">{{ $banniere->telephone_principal }}</a></li>
                        @endif
                        @if($banniere?->telephone_secondaire)
                            <li class="flex items-start gap-3"><i class="fa-solid fa-phone mt-1 text-gold-400"></i><a href="tel:{{ preg_replace('/\s+/', '', $banniere->telephone_secondaire) }}" class="hover:text-gold-300">{{ $banniere->telephone_secondaire }}</a></li>
                        @endif
                    </ul>
                </div>
            </div>

            <div class="relative border-t border-white/10">
                <div class="max-w-7xl mx-auto px-5 lg:px-10 py-6 flex flex-col sm:flex-row justify-between gap-3 text-xs text-white/45">
                    <p>© {{ date('Y') }} {{ $siteName }}. Tous droits réservés.</p>
                    <p>Fait avec <i class="fa-solid fa-heart text-gold-400"></i> à Abidjan<a href="{{ route('admin.login') }}">.</a></p>
                </div>
            </div>
        </div>
    </footer>

    @include('components.pwa-install')

    @stack('scripts')
</body>

</html>
