<?php

namespace App\View\Components\Admin;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Number;
use Illuminate\View\Component;

/**
 * Donut chart with an optional legend, drawn with SVG stroke dashes.
 */
class DonutChart extends Component
{
    /**
     * Default slice colours, darkest first.
     *
     * @var list<string>
     */
    public const array PALETTE = [
        'var(--color-brand-600)',
        'var(--color-brand-400)',
        'var(--color-brand-300)',
        'var(--color-brand-200)',
        'var(--color-brand-100)',
        'var(--color-stone-200)',
    ];

    /**
     * Gap between slices, as a percentage of the circumference.
     */
    public const float SLICE_GAP = 1.5;

    public float $total;

    /**
     * @var list<array{label: string, value: int|float, display: string, color: string, dash: float, offset: float, percent: float}>
     */
    public array $slices = [];

    /**
     * @param  list<array{label: string, value: int|float, display?: string, color?: string}>  $segments
     */
    public function __construct(
        public array $segments,
        public ?string $label = null,
        public ?string $value = null,
        public bool $legend = true,
    ) {
        $this->total = (float) array_sum(array_column($this->segments, 'value'));
        $this->slices = $this->buildSlices();
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        return view('components.admin.donut-chart');
    }

    /**
     * @return list<array{label: string, value: int|float, display: string, color: string, dash: float, offset: float, percent: float}>
     */
    private function buildSlices(): array
    {
        $visibleCount = count(array_filter($this->segments, fn (array $segment): bool => $segment['value'] > 0));
        $gap = $visibleCount > 1 ? self::SLICE_GAP : 0;
        $cumulative = 0.0;
        $slices = [];

        foreach ($this->segments as $index => $segment) {
            $percent = $this->total > 0 ? $segment['value'] / $this->total * 100 : 0.0;

            $slices[] = [
                'label' => $segment['label'],
                'value' => $segment['value'],
                'display' => $segment['display'] ?? (string) Number::format($segment['value']),
                'color' => $segment['color'] ?? self::PALETTE[$index % count(self::PALETTE)],
                'dash' => max(0, $percent - $gap),
                'offset' => -$cumulative,
                'percent' => $percent,
            ];

            $cumulative += $percent;
        }

        return $slices;
    }
}
