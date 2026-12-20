<div class="flex gap-1 bg-white ring-1 ring-ink/5 p-1 rounded-2xl w-fit">
    @foreach($periods as $value => $label)
        <a href="{{ request()->fullUrlWithQuery(['period' => $value, 'page' => null]) }}"
           class="px-4 h-9 inline-flex items-center rounded-xl text-sm font-semibold transition-all
                  {{ $current === $value ? 'bg-ink text-ivory-50 shadow-soft' : 'text-ink-muted hover:text-ink' }}">
            {{ $label }}
        </a>
    @endforeach
</div>
