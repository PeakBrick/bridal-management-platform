<div x-data="{ active: null }" {{ $attributes->class(['flex flex-col gap-6']) }}>
    <div class="relative mx-auto aspect-square w-full max-w-52">
        <svg viewBox="0 0 42 42" class="size-full -rotate-90" role="img" aria-label="{{ $label }}">
            <circle cx="21" cy="21" r="15.9155" fill="none" stroke="var(--color-stone-100)" stroke-width="5" />

            @foreach ($slices as $slice)
                @if ($slice['dash'] > 0)
                    <circle
                        wire:key="donut-slice-{{ $loop->index }}"
                        cx="21"
                        cy="21"
                        r="15.9155"
                        fill="none"
                        stroke="{{ $slice['color'] }}"
                        stroke-dasharray="{{ $slice['dash'] }} {{ 100 - $slice['dash'] }}"
                        stroke-dashoffset="{{ $slice['offset'] }}"
                        x-on:mouseenter="active = {{ $loop->index }}"
                        x-on:mouseleave="active = null"
                        class="transition-[stroke-width,opacity] duration-200"
                        :stroke-width="active === {{ $loop->index }} ? 6.5 : 5"
                        :opacity="active === null || active === {{ $loop->index }} ? 1 : 0.45"
                        stroke-width="5"
                    />
                @endif
            @endforeach
        </svg>

        <div class="pointer-events-none absolute inset-0 grid place-items-center text-center">
            <div>
                @if ($label)
                    <p class="text-xs text-stone-500">{{ $label }}</p>
                @endif
                <p class="text-xl font-semibold tracking-tight text-stone-900 tabular-nums">{{ $value ?? \Illuminate\Support\Number::format($total) }}</p>
            </div>
        </div>
    </div>

    @if ($legend)
        <ul class="flex flex-col gap-3">
            @foreach ($slices as $slice)
                <li
                    wire:key="donut-legend-{{ $loop->index }}"
                    x-on:mouseenter="active = {{ $loop->index }}"
                    x-on:mouseleave="active = null"
                    class="flex items-center justify-between gap-3 text-sm transition"
                    :class="active !== null && active !== {{ $loop->index }} && 'opacity-50'"
                >
                    <span class="flex min-w-0 items-center gap-2.5 text-stone-600">
                        <span class="size-2.5 shrink-0 rounded-[3px]" style="background: {{ $slice['color'] }}"></span>
                        <span class="truncate">{{ $slice['label'] }}</span>
                    </span>
                    <span class="flex items-baseline gap-2">
                        <span class="font-semibold text-stone-900 tabular-nums">{{ $slice['display'] }}</span>
                        <span class="w-10 text-right text-xs text-stone-400 tabular-nums">{{ \Illuminate\Support\Number::format($slice['percent'], maxPrecision: 0) }}%</span>
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
