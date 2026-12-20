@extends('layouts.app')

@section('title', 'Vérification de connexion')
@section('meta_description', 'Saisissez le code de vérification reçu par email pour vous connecter.')
@section('robots', 'noindex, nofollow')

@section('content')

<div class="min-h-[calc(100vh-4rem)] bg-ivory-100 flex items-center justify-center px-5 py-14 lg:py-20">

    <div class="w-full max-w-md"
         x-data="{ wait: {{ (int) $resendIn }}, submitting: false }"
         x-init="setInterval(() => { if (wait > 0) wait-- }, 1000)">

        {{-- ---- Icône + Titre ---- --}}
        <div class="text-center mb-8">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-terracotta-50 ring-1 ring-terracotta-200 mb-5">
                <i class="fa-solid fa-envelope-open-text text-2xl text-terracotta-500"></i>
            </div>
            <h1 class="font-display font-semibold text-3xl lg:text-4xl tracking-tight leading-tight">
                Vérifiez votre <span class="italic text-terracotta-500">email</span>
            </h1>
            <p class="mt-3 text-sm text-ink-muted leading-relaxed max-w-sm mx-auto">
                Nous avons envoyé un code à 6 chiffres à
                <span class="font-semibold text-ink">{{ $maskedEmail }}</span>.
                Il expire dans {{ $ttl }} minutes.
            </p>
        </div>

        {{-- ---- Nouveau code envoyé ---- --}}
        @if(session('status'))
            <div class="mb-6 flex items-start gap-3 rounded-2xl bg-emerald-50 border border-emerald-200 px-4 py-3.5">
                <i class="fa-solid fa-circle-check text-emerald-500 mt-0.5 shrink-0"></i>
                <p class="text-sm text-emerald-800">{{ session('status') }}</p>
            </div>
        @endif

        <div class="bg-white rounded-3xl shadow-soft ring-1 ring-ink/5 p-7 lg:p-9">

            <form method="POST" action="{{ $verifyUrl }}" @submit="submitting = true">
                @csrf

                <label for="code" class="block text-sm font-semibold text-ink mb-1.5">Code de vérification</label>
                <input
                    id="code"
                    name="code"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    pattern="[0-9 ]*"
                    maxlength="7"
                    placeholder="••••••"
                    required
                    autofocus
                    class="w-full h-14 rounded-xl border text-center text-2xl font-semibold tracking-[0.5em] transition-colors
                           @error('code') border-red-400 bg-red-50 focus:ring-red-300 @else border-ink/15 bg-ivory-50 focus:border-terracotta-400 focus:ring-terracotta-100 @enderror
                           focus:outline-none focus:ring-2"
                >
                @error('code')
                    <p class="mt-1.5 text-xs text-red-600 flex items-center gap-1">
                        <i class="fa-solid fa-circle-exclamation text-[11px]"></i>
                        {{ $message }}
                    </p>
                @enderror

                <button type="submit" :disabled="submitting"
                        class="mt-6 w-full h-14 rounded-2xl bg-ink text-ivory-50 font-semibold text-sm hover:bg-terracotta-500 disabled:opacity-60 transition-colors shadow-soft flex items-center justify-center gap-2.5">
                    <i class="fa-solid fa-lock-open"></i>
                    Vérifier et continuer ma commande
                </button>
            </form>

            <div class="mt-5 pt-5 border-t border-ink/5 flex items-center justify-between gap-3 text-xs">
                <form method="POST" action="{{ $resendUrl }}">
                    @csrf
                    <button type="submit" :disabled="wait > 0"
                            class="font-semibold text-terracotta-500 hover:underline disabled:text-ink-muted/60 disabled:no-underline disabled:cursor-not-allowed">
                        <span x-show="wait <= 0">Renvoyer un code</span>
                        <span x-show="wait > 0" x-cloak>Renvoyer dans <span x-text="wait"></span> s</span>
                    </button>
                </form>

                <form method="POST" action="{{ $cancelUrl }}">
                    @csrf
                    <button type="submit" class="text-ink-muted hover:text-ink transition-colors">
                        Utiliser un autre compte
                    </button>
                </form>
            </div>
        </div>

        <p class="mt-6 text-center text-xs text-ink-muted leading-relaxed">
            Rien reçu ? Vérifiez vos courriers indésirables avant de redemander un code.
        </p>
    </div>
</div>

@endsection
