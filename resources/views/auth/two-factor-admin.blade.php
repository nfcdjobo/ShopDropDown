<!DOCTYPE html>
<html lang="fr" class="scroll-smooth">
<head>

    @php
        $siteName        = $banniere?->appelation ?? config('app.name', 'Shop DropDown');
        $logoUrl         = Storage::url($banniere?->logo ?? 'images/icons/icon-192.png');
    @endphp

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Vérification en deux étapes — {{ $banniere?->appelation ?? config('app.name', 'Shop DropDown') }}</title>
    <meta name="copyright" content="© {{ date('Y') }} {{ $siteName }}">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="robots" content="noindex, nofollow">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,500;0,9..144,600;0,9..144,700;1,9..144,400&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="icon" type="image/png" sizes="32x32" href="{{ Storage::url($banniere?->logo ?? 'images/icons/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ Storage::url($banniere?->logo ?? 'images/icons/icon-192.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ Storage::url($banniere?->logo ?? 'images/icons/apple-touch-icon.png') }}">
    <link rel="shortcut icon" href="{{  Storage::url($banniere?->logo ?? 'images/icons/favicon-32.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="antialiased min-h-screen bg-ink text-ivory-50"
      x-data="{ wait: {{ (int) $resendIn }}, submitting: false }"
      x-init="setInterval(() => { if (wait > 0) wait-- }, 1000)">

    {{-- Décor de fond --}}
    <div class="fixed inset-0 overflow-hidden pointer-events-none">
        <div class="absolute -top-40 -right-40 w-[600px] h-[600px] rounded-full bg-terracotta-500/10 blur-3xl"></div>
        <div class="absolute -bottom-40 -left-40 w-[500px] h-[500px] rounded-full bg-ivory-50/5 blur-3xl"></div>
    </div>

    <div class="relative min-h-screen flex flex-col items-center justify-center px-5 py-12">

        {{-- Logo --}}
        <div class="mb-10 text-center">
            <div class="inline-flex items-center gap-3">
                <a href="{{ route('home') }}" class="flex items-center gap-2 group" aria-label="{{ $siteName }} - Retour à l'accueil">
                    @if($logoUrl)
                        <img src="{{ $logoUrl }}" alt="" width="32" height="32" class="w-8 h-8 rounded-full object-cover">
                    @else
                        <span class="w-8 h-8 rounded-full bg-ink text-ivory-50 flex items-center justify-center font-display font-bold text-sm" aria-hidden="true">{{ mb_strtoupper(mb_substr($siteName, 0, 1)) }}</span>
                    @endif
                    <span class="font-display text-xl lg:text-2xl font-semibold tracking-tight"> {{ $banniere?->appelation ?? 'Shop DropDown' }}
                </a>
            </div>
        </div>

        {{-- Carte de vérification --}}
        <div class="w-full max-w-md">
            <div class="bg-white/5 backdrop-blur-sm rounded-3xl ring-1 ring-ivory-50/10 p-8 lg:p-10">

                <div class="flex justify-center mb-5">
                    <span class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-terracotta-500/15 ring-1 ring-terracotta-500/30">
                        <i class="fa-solid fa-shield-halved text-xl text-terracotta-500"></i>
                    </span>
                </div>

                <h1 class="font-display text-2xl lg:text-3xl font-semibold text-center mb-2">Vérification en deux étapes</h1>
                <p class="text-sm text-ivory-50/60 text-center mb-8 leading-relaxed">
                    Un code à 6 chiffres vient d'être envoyé à
                    <span class="font-semibold text-ivory-50">{{ $maskedEmail }}</span>.
                    Il expire dans {{ $ttl }} minutes.
                </p>

                {{-- Flash : nouveau code envoyé --}}
                @if(session('status'))
                    <div class="mb-6 bg-emerald-500/10 border border-emerald-500/30 rounded-2xl px-4 py-3 flex items-center gap-3">
                        <i class="fa-solid fa-circle-check text-emerald-400 flex-shrink-0"></i>
                        <p class="text-sm text-emerald-300">{{ session('status') }}</p>
                    </div>
                @endif

                <form method="POST" action="{{ $verifyUrl }}" class="flex flex-col gap-5" @submit="submitting = true">
                    @csrf

                    <div>
                        <label for="code" class="block text-xs uppercase tracking-widest font-semibold text-ivory-50/50 mb-2">Code de vérification</label>
                        <input type="text" name="code" id="code"
                               inputmode="numeric" autocomplete="one-time-code"
                               pattern="[0-9 ]*" maxlength="7"
                               required autofocus
                               placeholder="••••••"
                               class="w-full h-14 rounded-2xl bg-ivory-50/10 border border-ivory-50/10 text-ivory-50 placeholder-ivory-50/30 focus:border-terracotta-500 focus:bg-ivory-50/15 focus:ring-2 focus:ring-terracotta-500/20 outline-none transition text-center text-2xl font-semibold tracking-[0.5em]">
                        @error('code')
                            <p class="mt-1.5 text-xs text-red-400 flex items-center gap-1.5">
                                <i class="fa-solid fa-circle-exclamation text-[10px]"></i>
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <button type="submit" :disabled="submitting"
                            class="w-full h-12 rounded-2xl bg-terracotta-500 hover:bg-terracotta-600 disabled:opacity-60 text-white font-semibold text-sm transition-colors shadow-lg shadow-terracotta-500/25 flex items-center justify-center gap-2.5 mt-1">
                        <i class="fa-solid fa-lock-open"></i>
                        Vérifier et me connecter
                    </button>
                </form>

                {{-- Renvoyer / changer de compte --}}
                <div class="mt-6 flex items-center justify-between gap-3 text-xs">
                    <form method="POST" action="{{ $resendUrl }}">
                        @csrf
                        <button type="submit" :disabled="wait > 0"
                                class="text-terracotta-500 hover:text-terracotta-400 hover:underline disabled:text-ivory-50/30 disabled:no-underline disabled:cursor-not-allowed">
                            <span x-show="wait <= 0">Renvoyer un code</span>
                            <span x-show="wait > 0" x-cloak>Renvoyer dans <span x-text="wait"></span> s</span>
                        </button>
                    </form>

                    <form method="POST" action="{{ $cancelUrl }}">
                        @csrf
                        <button type="submit" class="text-ivory-50/40 hover:text-ivory-50/80 transition-colors">
                            Utiliser un autre compte
                        </button>
                    </form>
                </div>
            </div>

            <p class="mt-6 text-center text-xs text-ivory-50/40 leading-relaxed">
                Rien reçu ? Vérifiez vos courriers indésirables avant de redemander un code.
            </p>
        </div>

        {{-- Footer --}}
        <p class="mt-12 text-[10px] text-ivory-50/20 text-center">
            © {{ date('Y') }} {{ $banniere?->appelation ?? 'Shop DropDown' }} · Accès sécurisé · Toutes les tentatives sont enregistrées
        </p>
    </div>

</body>
</html>
