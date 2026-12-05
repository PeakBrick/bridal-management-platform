@php
    $chartId = 'line-chart-'.\Illuminate\Support\Str::random(8);
    $columnWidth = count($columns) > 1 ? 100 / (count($columns) - 1) : 100;
@endphp

<div x-data="{ active: null }" {{ $attributes->class(['flex flex-col gap-4']) }}>
    @if (count($plottedSeries) > 1)
        <ul class="flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-stone-500">
            @foreach ($plottedSeries as $series)
                <li wire:key="{{ $chartId }}-legend-{{ $loop->index }}" class="flex items-center gap-2">
                    <svg class="h-2 w-4" viewBox="0 0 16 8" aria-hidden="true">
                        <line x1="1" y1="4" x2="15" y2="4" stroke="{{ $series['color'] }}" stroke-width="2.5" stroke-linecap="round" @if ($series['dashed']) stroke-dasharray="3 3" @endif />
                    </svg>
                    {{ $series['name'] }}
                </li>
            @endforeach
        </ul>
    @endif

    <div class="flex gap-3">
        {{-- Y axis --}}
        <div class="relative w-9 shrink-0 text-right text-[0.6875rem] text-stone-400 tabular-nums" aria-hidden="true">
            @foreach ($gridLines as $line)
                <span wire:key="{{ $chartId }}-y-{{ $loop->index }}" class="absolute right-0 -translate-y-1/2" style="top: {{ $line['position'] }}%">{{ $line['label'] }}</span>
            @endforeach
        </div>

        <div class="relative min-w-0 flex-1">
            <div class="relative h-60 sm:h-64" x-on:mouseleave="active = null">
                @foreach ($gridLines as $line)
                    <div wire:key="{{ $chartId }}-grid-{{ $loop->index }}" @class(['absolute inset-x-0 border-t', 'border-stone-200' => $loop->last, 'border-dashed border-stone-100' => ! $loop->last]) style="top: {{ $line['position'] }}%"></div>
                @endforeach

                {{-- Hover band --}}
                <template x-if="active !== null">
                    <div class="pointer-events-none absolute inset-y-0 -translate-x-1/2 rounded-md bg-linear-to-b from-brand-100/0 via-brand-100/60 to-brand-100/0" :style="`left: ${@js(array_column($columns, 'x'))[active]}%; width: {{ min(12, $columnWidth * 0.7) }}%`"></div>
                </template>

                <svg viewBox="0 0 100 100" preserveAspectRatio="none" class="absolute inset-0 size-full overflow-visible" role="img" aria-label="{{ implode(', ', array_column($plottedSeries, 'name')) }}">
                    <defs>
                        @foreach ($plottedSeries as $series)
                            <linearGradient id="{{ $chartId }}-fill-{{ $loop->index }}" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="{{ $series['color'] }}" stop-opacity="0.18" />
                                <stop offset="100%" stop-color="{{ $series['color'] }}" stop-opacity="0" />
                            </linearGradient>
                        @endforeach
                    </defs>

                    @foreach ($plottedSeries as $series)
                        @unless ($series['dashed'])
                            <path d="{{ $series['area'] }}" fill="url(#{{ $chartId }}-fill-{{ $loop->index }})" />
                        @endunless
                        <path
                            d="{{ $series['path'] }}"
                            fill="none"
                            stroke="{{ $series['color'] }}"
                            stroke-width="2.5"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            vector-effect="non-scaling-stroke"
                            @if ($series['dashed']) stroke-dasharray="5 5" @endif
                        />
                    @endforeach
                </svg>

                {{-- Points (HTML so they stay round when the SVG stretches) --}}
                @foreach ($columns as $columnIndex => $column)
                    @foreach ($plottedSeries as $series)
                        <span
                            wire:key="{{ $chartId }}-dot-{{ $columnIndex }}-{{ $loop->index }}"
                            x-show="active === {{ $columnIndex }}"
                            x-cloak
                            class="pointer-events-none absolute size-2.5 -translate-1/2 rounded-full border-2 bg-white"
                            style="left: {{ $column['x'] }}%; top: {{ $series['points'][$columnIndex]['y'] ?? 100 }}%; border-color: {{ $series['color'] }}"
                        ></span>
                    @endforeach
                @endforeach

                {{-- Hit areas --}}
                @foreach ($columns as $columnIndex => $column)
                    <div
                        wire:key="{{ $chartId }}-hit-{{ $columnIndex }}"
                        x-on:mouseenter="active = {{ $columnIndex }}"
                        class="absolute inset-y-0 -translate-x-1/2"
                        style="left: {{ $column['x'] }}%; width: {{ $columnWidth }}%"
                    ></div>
                @endforeach

                {{-- Tooltips --}}
                @foreach ($columns as $columnIndex => $column)
                    <div
                        wire:key="{{ $chartId }}-tip-{{ $columnIndex }}"
                        x-show="active === {{ $columnIndex }}"
                        x-cloak
                        x-transition.opacity.duration.100ms
                        class="pointer-events-none absolute z-10 -mt-3 -translate-y-full {{ $column['tooltipAlign'] }}"
                        style="left: {{ $column['x'] }}%; top: {{ $column['tooltipTop'] }}%"
                    >
                        <div class="min-w-28 rounded-xl bg-white px-3 py-2 shadow-lg ring-1 ring-stone-900/5">
                            <p class="text-[0.6875rem] font-medium text-stone-400">{{ $column['label'] }}</p>
                            @foreach ($plottedSeries as $series)
                                <p class="flex items-center justify-between gap-3 text-xs">
                                    <span class="flex items-center gap-1.5 text-stone-500">
                                        <span class="size-1.5 rounded-full" style="background: {{ $series['color'] }}"></span>
                                        {{ $series['name'] }}
                                    </span>
                                    <span class="font-semibold text-stone-900 tabular-nums">{{ $series['formatted'][$columnIndex] ?? '–' }}</span>
                                </p>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- X axis --}}
            <div class="relative mt-3 h-4 text-[0.6875rem] text-stone-400" aria-hidden="true">
                @foreach ($columns as $column)
                    @if ($column['visible'])
                        <span wire:key="{{ $chartId }}-x-{{ $loop->index }}" class="absolute whitespace-nowrap {{ $column['tooltipAlign'] }}" style="left: {{ $column['x'] }}%">{{ $column['label'] }}</span>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
</div>
