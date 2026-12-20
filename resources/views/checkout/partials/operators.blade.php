{{--
    Choix du moyen de paiement CinetPay (Orange Money, MTN, Moov, Wave).
    Variables : $operators (code => libellé), $selectedOperator (code ou null).
    Rien n'est affiché si la liste est vide (le client choisit alors sur la page CinetPay).
--}}
@php
    $operatorStyles = [
        'OM_CI'   => ['bg' => '#FF7900', 'fg' => '#fff', 'short' => 'OM'],
        'MTN_CI'  => ['bg' => '#FFCC00', 'fg' => '#000', 'short' => 'MTN'],
        'MOOV_CI' => ['bg' => '#0066B3', 'fg' => '#fff', 'short' => 'Moov'],
        'WAVE_CI' => ['bg' => '#1DC8F2', 'fg' => '#fff', 'short' => 'Wave'],
    ];
@endphp
@if (!empty($operators))
    <div x-data="{ operator: @js($selectedOperator ?? null) }">
        <p class="block text-xs uppercase tracking-wider font-semibold text-ink-muted mb-2">Moyen de paiement *</p>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
            @foreach ($operators as $code => $label)
                @php $st = $operatorStyles[$code] ?? ['bg' => '#1a1a1a', 'fg' => '#fff', 'short' => mb_substr($label, 0, 4)]; @endphp
                <label class="flex flex-col items-center gap-1.5 p-3 rounded-xl ring-1 cursor-pointer transition text-center"
                       :class="operator === '{{ $code }}' ? 'ring-2 ring-terracotta-500 bg-terracotta-50/40' : 'ring-ink/10 hover:ring-ink/20'">
                    <input type="radio" name="operator" value="{{ $code }}" x-model="operator" class="sr-only" {{ ($selectedOperator ?? null) === $code ? 'checked' : '' }}>
                    <span class="w-10 h-10 rounded-full flex items-center justify-center text-[11px] font-bold"
                          style="background: {{ $st['bg'] }}; color: {{ $st['fg'] }}">{{ $st['short'] }}</span>
                    <span class="text-xs font-semibold">{{ $label }}</span>
                </label>
            @endforeach
        </div>
        @error('operator')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
    </div>
@endif
