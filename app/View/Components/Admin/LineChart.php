<?php

namespace App\View\Components\Admin;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Number;
use Illuminate\View\Component;

/**
 * Responsive, dependency-free SVG line chart.
 *
 * Geometry is computed on a 0–100 grid so the SVG can stretch to any size
 * while text (axes, tooltips) stays in HTML and never distorts.
 */
class LineChart extends Component
{
    /**
     * Default series colours, in order.
     *
     * @var list<string>
     */
    public const array PALETTE = [
        'var(--color-brand-500)',
        'var(--color-brand-300)',
        'var(--color-stone-400)',
        'var(--color-brand-700)',
    ];

    /**
     * Number of horizontal grid steps above the baseline.
     */
    public const int GRID_STEPS = 4;

    public float $axisMax;

    /**
     * @var list<array{name: string, color: string, dashed: bool, points: list<array{x: float, y: float}>, path: string, area: string, formatted: list<string>}>
     */
    public array $plottedSeries = [];

    /**
     * @var list<array{label: string, position: float}>
     */
    public array $gridLines = [];

    /**
     * @var list<array{label: string, x: float, visible: bool, tooltipTop: float, tooltipAlign: string}>
     */
    public array $columns = [];

    /**
     * @param  list<string>  $labels  One label per x position.
     * @param  list<array{name: string, values: list<int|float>, color?: string, dashed?: bool}>  $series
     * @param  string|null  $currency  When set, values are formatted as money in this currency.
     * @param  int  $maxXLabels  Thin out x-axis labels beyond this count.
     */
    public function __construct(
        public array $labels,
        public array $series,
        public ?string $currency = null,
        public int $maxXLabels = 8,
    ) {
        $this->axisMax = self::niceAxisMax($this->largestValue());
        $this->gridLines = $this->buildGridLines();
        $this->plottedSeries = $this->buildSeries();
        $this->columns = $this->buildColumns();
    }

    /**
     * Round a maximum value up to a "nice" number divisible into GRID_STEPS steps.
     */
    public static function niceAxisMax(float $value): float
    {
        if ($value <= 0) {
            return (float) self::GRID_STEPS;
        }

        $rawStep = $value / self::GRID_STEPS;
        $magnitude = 10 ** floor(log10($rawStep));
        $normalised = $rawStep / $magnitude;

        $niceStep = match (true) {
            $normalised <= 1 => 1,
            $normalised <= 2 => 2,
            $normalised <= 2.5 => 2.5,
            $normalised <= 5 => 5,
            default => 10,
        };

        return $niceStep * $magnitude * self::GRID_STEPS;
    }

    /**
     * Build a smooth cubic Bézier path through the given points (Catmull-Rom).
     *
     * @param  list<array{x: float, y: float}>  $points
     */
    public static function smoothPath(array $points): string
    {
        $count = count($points);

        if ($count === 0) {
            return '';
        }

        if ($count === 1) {
            return sprintf('M %1$.3f %2$.3f L %1$.3f %2$.3f', $points[0]['x'], $points[0]['y']);
        }

        $path = sprintf('M %.3f %.3f', $points[0]['x'], $points[0]['y']);

        for ($index = 0; $index < $count - 1; $index++) {
            $previous = $points[max(0, $index - 1)];
            $current = $points[$index];
            $next = $points[$index + 1];
            $afterNext = $points[min($count - 1, $index + 2)];

            $controlOneY = max(0, min(100, $current['y'] + ($next['y'] - $previous['y']) / 6));
            $controlTwoY = max(0, min(100, $next['y'] - ($afterNext['y'] - $current['y']) / 6));

            $path .= sprintf(
                ' C %.3f %.3f %.3f %.3f %.3f %.3f',
                $current['x'] + ($next['x'] - $previous['x']) / 6,
                $controlOneY,
                $next['x'] - ($afterNext['x'] - $current['x']) / 6,
                $controlTwoY,
                $next['x'],
                $next['y'],
            );
        }

        return $path;
    }

    public function formatValue(int|float $value): string
    {
        return $this->currency
            ? (string) Number::currency($value, in: $this->currency, precision: 0)
            : (string) Number::format($value, maxPrecision: 1);
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        return view('components.admin.line-chart');
    }

    private function largestValue(): float
    {
        $values = array_merge(...array_map(fn (array $series): array => $series['values'], $this->series ?: [['values' => [0]]]));

        return (float) max([0, ...$values]);
    }

    private function xPosition(int $index): float
    {
        $count = count($this->labels);

        return $count <= 1 ? 50.0 : $index / ($count - 1) * 100;
    }

    /**
     * @return list<array{label: string, position: float}>
     */
    private function buildGridLines(): array
    {
        $lines = [];

        for ($step = self::GRID_STEPS; $step >= 0; $step--) {
            $value = $this->axisMax / self::GRID_STEPS * $step;

            $lines[] = [
                'label' => (string) Number::abbreviate($value, maxPrecision: 1),
                'position' => 100 - ($step / self::GRID_STEPS * 100),
            ];
        }

        return $lines;
    }

    /**
     * @return list<array{name: string, color: string, dashed: bool, points: list<array{x: float, y: float}>, path: string, area: string, formatted: list<string>}>
     */
    private function buildSeries(): array
    {
        return array_map(function (array $series, int $seriesIndex): array {
            $points = [];

            foreach ($series['values'] as $index => $value) {
                $points[] = [
                    'x' => $this->xPosition($index),
                    'y' => 100 - ($value / $this->axisMax * 100),
                ];
            }

            $path = self::smoothPath($points);
            $area = $points === [] ? '' : sprintf('%s L %.3f 100 L %.3f 100 Z', $path, end($points)['x'], $points[0]['x']);

            return [
                'name' => $series['name'],
                'color' => $series['color'] ?? self::PALETTE[$seriesIndex % count(self::PALETTE)],
                'dashed' => $series['dashed'] ?? false,
                'points' => $points,
                'path' => $path,
                'area' => $area,
                'formatted' => array_map($this->formatValue(...), $series['values']),
            ];
        }, $this->series, array_keys($this->series));
    }

    /**
     * @return list<array{label: string, x: float, visible: bool, tooltipTop: float, tooltipAlign: string}>
     */
    private function buildColumns(): array
    {
        $count = count($this->labels);
        $labelEvery = (int) max(1, ceil($count / max(1, $this->maxXLabels)));

        $columns = [];

        foreach ($this->labels as $index => $label) {
            $x = $this->xPosition($index);
            $highestPoint = min(array_map(fn (array $series): float => $series['points'][$index]['y'] ?? 100, $this->plottedSeries ?: [['points' => []]]));

            $columns[] = [
                'label' => $label,
                'x' => $x,
                'visible' => $index % $labelEvery === 0 || $index === $count - 1 && $count <= $this->maxXLabels,
                'tooltipTop' => $highestPoint,
                'tooltipAlign' => match (true) {
                    $x < 15 => 'translate-x-0',
                    $x > 85 => '-translate-x-full',
                    default => '-translate-x-1/2',
                },
            ];
        }

        return $columns;
    }
}
