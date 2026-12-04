<?php

namespace CarlJanzell\FilamentInsights\Widgets;

use CarlJanzell\FilamentInsights\Support\InsightQuery;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class InsightChart extends ChartWidget
{
    /** Cohesive, high-contrast editorial palette (light & dark mode friendly). */
    public const PALETTE = [
        '#1F6E50', // Deep Emerald
        '#8E2949', // Rich Burgundy
        '#E3A018', // Warm Gold
        '#3B74C4', // Steel Blue
        '#B94A76', // Roseberry
        '#7C5CE0', // Soft Violet
        '#E87B35', // Warm Coral
        '#3EB49B', // Seafoam Teal
        '#475569', // Slate
        '#0F766E', // Deep Teal
    ];

    /** Named chart color palette labels offered in the widget builder. */
    public const PALETTE_LABELS = [
        'default' => 'Editorial',
        'emerald' => 'Emerald',
        'ocean' => 'Ocean',
        'sunset' => 'Sunset',
        'monochrome' => 'Monochrome',
        'okabe_ito' => 'Colorblind-Safe',
    ];

    /** Curated multi-series hex palettes (light & dark mode friendly). */
    public const PALETTES = [
        'default' => self::PALETTE,
        'emerald' => ['#065F46', '#059669', '#10B981', '#0D9488', '#14B8A6', '#34D399', '#047857', '#2DD4BF'],
        'ocean' => ['#1E3A8A', '#2563EB', '#0284C7', '#0891B2', '#38BDF8', '#4F46E5', '#6366F1', '#0F766E'],
        'sunset' => ['#9F1239', '#E11D48', '#EA580C', '#D97706', '#F59E0B', '#BE185D', '#7C3AED', '#FB7185'],
        'monochrome' => ['#0F172A', '#334155', '#475569', '#64748B', '#94A3B8', '#1E293B', '#CBD5E1', '#52525B'],
        'okabe_ito' => ['#0072B2', '#E69F00', '#009E73', '#D55E00', '#CC79A7', '#56B4E9', '#F0E442', '#334155'],
    ];

    /**
     * Resolve the ordered hex palette for a widget config.
     *
     * @return list<string>
     */
    public static function paletteColors(?string $palette): array
    {
        if (is_string($palette) && isset(self::PALETTES[$palette])) {
            return self::PALETTES[$palette];
        }

        return self::PALETTE;
    }

    /** Semantic accent => [stroke/border, bar fill, area fill]. */
    protected const ACCENTS = [
        'primary' => ['#229A6D', 'rgba(34, 154, 109, 0.88)', 'rgba(34, 154, 109, 0.18)'],
        'info' => ['#0284c7', 'rgba(2, 132, 199, 0.88)', 'rgba(2, 132, 199, 0.18)'],
        'success' => ['#10b981', 'rgba(16, 185, 129, 0.88)', 'rgba(16, 185, 129, 0.18)'],
        'warning' => ['#d97706', 'rgba(217, 119, 6, 0.88)', 'rgba(217, 119, 6, 0.18)'],
        'danger' => ['#ef4444', 'rgba(239, 68, 68, 0.88)', 'rgba(239, 68, 68, 0.18)'],
        'gray' => ['#64748b', 'rgba(100, 116, 139, 0.88)', 'rgba(100, 116, 139, 0.18)'],
    ];

    /** Locked: column names in here reach SQL. */
    #[Locked]
    public array $config = [];

    #[Locked]
    public string $resource = '';

    /** @var array<string, mixed>|null */
    protected ?array $resolvedSeriesCache = null;

    protected ?InsightQuery $queryCache = null;

    protected function insightQuery(): InsightQuery
    {
        return $this->queryCache ??= new InsightQuery($this->resource);
    }

    public function getHeading(): string
    {
        return (string) ($this->config['label'] ?? '');
    }

    public function getDescription(): string
    {
        $note = trim((string) ($this->config['description'] ?? ''));
        $period = (bool) ($this->config['show_period'] ?? true) ? InsightQuery::describe($this->config) : null;
        $filters = (bool) ($this->config['show_filters'] ?? false) && $this->resource !== ''
            ? $this->insightQuery()->filterSummary($this->config)
            : null;

        return implode(' · ', array_filter([$note !== '' ? $note : null, $period, $filters]));
    }

    // Overridden as methods, not properties: v3 declares these static, v4 and v5 don't.
    protected function getPollingInterval(): ?string
    {
        return null;
    }

    protected function getMaxHeight(): ?string
    {
        $style = $this->chartStyle();
        $height = (string) ($this->config['height'] ?? 'default');

        if ($style === 'horizontal_bar') {
            $count = count($this->resolvedSeries()['labels']);

            return match ($height) {
                'compact' => max(180, min(360, ($count * 28) + 44)).'px',
                'tall' => max(320, min(640, ($count * 40) + 64)).'px',
                default => max(240, min(520, ($count * 34) + 56)).'px',
            };
        }

        if ($this->isRound()) {
            return match ($height) {
                'compact' => '195px',
                'tall' => '320px',
                default => '250px',
            };
        }

        return match ($height) {
            'compact' => '215px',
            'tall' => '400px',
            default => '300px',
        };
    }

    public function chartStyle(): string
    {
        $style = (string) ($this->config['chart'] ?? 'bar');

        return in_array($style, ['bar', 'horizontal_bar', 'stacked_bar', 'line', 'area', 'pie', 'doughnut'], true)
            ? $style
            : 'bar';
    }

    protected function getType(): string
    {
        return match ($this->chartStyle()) {
            'horizontal_bar', 'stacked_bar' => 'bar',
            'area' => 'line',
            default => $this->chartStyle(),
        };
    }

    /**
     * @return array{labels: list<string>, values: list<float>, stacked?: list<array{label: string, data: list<float>}>}
     */
    protected function resolvedSeries(): array
    {
        if ($this->resolvedSeriesCache !== null) {
            return $this->resolvedSeriesCache;
        }

        $insights = $this->insightQuery();

        if ($this->chartStyle() === 'stacked_bar') {
            $stacked = $insights->stackedSeries($this->config);

            return $this->resolvedSeriesCache = [
                'labels' => $stacked['labels'],
                'values' => $stacked['totals'],
                'stacked' => $stacked['series'],
            ];
        }

        [$labels, $values] = $insights->series($this->config);

        return $this->resolvedSeriesCache = [
            'labels' => $labels,
            'values' => $values,
        ];
    }

    protected function getData(): array
    {
        $style = $this->chartStyle();
        $resolved = $this->resolvedSeries();
        $labels = $resolved['labels'];

        $palette = self::paletteColors(is_string($this->config['palette'] ?? null) ? $this->config['palette'] : null);

        if ($style === 'stacked_bar') {
            $datasets = [];
            $seriesList = $resolved['stacked'] ?? [];
            $lastIdx = count($seriesList) - 1;

            foreach ($seriesList as $i => $item) {
                $hex = $palette[$i % count($palette)];
                $datasets[] = [
                    'label' => $item['label'],
                    'data' => $item['data'],
                    'backgroundColor' => $hex,
                    'borderColor' => $hex,
                    'borderWidth' => 0,
                    'borderRadius' => $i === $lastIdx ? ['topLeft' => 5, 'topRight' => 5] : 0,
                    'maxBarThickness' => 54,
                ];
            }

            return [
                'labels' => $labels,
                'datasets' => $datasets,
            ];
        }

        $values = $resolved['values'];
        $dataset = [
            'label' => $this->getHeading(),
            'data' => $values,
        ];

        if ($this->isRound()) {
            $dataset['backgroundColor'] = array_map(
                fn (int $i): string => $palette[$i % count($palette)],
                array_keys($values),
            );
            $dataset['borderWidth'] = 2;
            $dataset['hoverOffset'] = 6;
        } else {
            $hasCustomColor = is_string($this->config['color'] ?? null) && isset(self::ACCENTS[$this->config['color']]);
            $hasCustomPalette = is_string($this->config['palette'] ?? null) && $this->config['palette'] !== 'default' && isset(self::PALETTES[$this->config['palette']]);

            if (! $hasCustomColor && $hasCustomPalette) {
                $border = $palette[0];
                $barFill = $palette[0];
                $areaFill = $palette[0].'2E';
            } else {
                $colorKey = $hasCustomColor ? $this->config['color'] : 'primary';
                [$border, $barFill, $areaFill] = self::ACCENTS[$colorKey];
            }

            $dataset['borderColor'] = $border;

            if ($style === 'bar' || $style === 'horizontal_bar') {
                $dataset['backgroundColor'] = $barFill;
                $dataset['borderWidth'] = 0;
                $dataset['borderRadius'] = 6;
                $dataset['borderSkipped'] = $style === 'horizontal_bar' ? 'left' : 'bottom';
                $dataset['maxBarThickness'] = $style === 'horizontal_bar' ? 24 : 44;
            } else {
                $dataset['backgroundColor'] = $areaFill;
                $dataset['borderWidth'] = 2.5;
                $dataset['fill'] = $style === 'area';
                $dataset['tension'] = 0.35;
                $dataset['pointRadius'] = 3;
                $dataset['pointHoverRadius'] = 6;
                $dataset['pointBackgroundColor'] = $border;
                $dataset['pointBorderColor'] = '#ffffff';
                $dataset['pointBorderWidth'] = 1.5;
            }
        }

        return [
            'labels' => $labels,
            'datasets' => [$dataset],
        ];
    }

    protected function getOptions(): array|RawJs
    {
        $style = $this->chartStyle();
        $currency = InsightQuery::currencyFor($this->config);

        $formatVal = $currency !== null
            ? sprintf(
                "new Intl.NumberFormat(document.documentElement.lang || undefined, { style: 'currency', currency: '%s', currencyDisplay: 'narrowSymbol', maximumFractionDigits: 2 }).format(v)",
                preg_replace('/[^A-Z]/', '', strtoupper($currency)),
            )
            : 'new Intl.NumberFormat(document.documentElement.lang || undefined, { maximumFractionDigits: 2 }).format(v)';

        $formatAxis = $currency !== null
            ? sprintf(
                "new Intl.NumberFormat(document.documentElement.lang || undefined, { style: 'currency', currency: '%s', currencyDisplay: 'narrowSymbol', notation: 'compact' }).format(v)",
                preg_replace('/[^A-Z]/', '', strtoupper($currency)),
            )
            : "new Intl.NumberFormat(document.documentElement.lang || undefined, { notation: 'compact' }).format(v)";

        if ($this->isRound()) {
            $cutout = $style === 'doughnut' ? "cutout: '68%'," : '';

            return RawJs::make("{
                {$cutout}
                maintainAspectRatio: false,
                scales: { x: { display: false }, y: { display: false } },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            label: (ctx) => {
                                const v = Number(ctx.raw || 0);
                                const data = ctx.dataset.data || [];
                                const total = data.reduce((a, b) => a + Number(b || 0), 0);
                                const pct = total > 0 ? ' (' + ((v / total) * 100).toFixed(1) + '%)' : '';
                                return ' ' + ctx.label + ': ' + ({$formatVal}) + pct;
                            },
                        },
                    },
                },
            }");
        }

        if ($style === 'horizontal_bar') {
            return RawJs::make("{
                indexAxis: 'y',
                maintainAspectRatio: false,
                scales: {
                    x: {
                        beginAtZero: true,
                        border: { display: false },
                        grid: { display: true },
                        ticks: { callback: (v) => ({$formatAxis}) },
                    },
                    y: {
                        border: { display: false },
                        grid: { display: false },
                        ticks: {
                            autoSkip: false,
                            callback: function (value) {
                                const lbl = String(this.getLabelForValue(value) || '');
                                return lbl.length > 34 ? lbl.slice(0, 33) + '…' : lbl;
                            },
                        },
                    },
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            title: (items) => items[0]?.label || '',
                            label: (ctx) => {
                                const v = Number(ctx.raw || 0);
                                return ' ' + (ctx.dataset.label ? ctx.dataset.label + ': ' : '') + ({$formatVal});
                            },
                        },
                    },
                },
            }");
        }

        if ($style === 'stacked_bar') {
            return RawJs::make("{
                maintainAspectRatio: false,
                scales: {
                    x: {
                        stacked: true,
                        border: { display: false },
                        grid: { display: false },
                        ticks: {
                            maxRotation: 0,
                            autoSkip: true,
                            callback: function (value) {
                                const lbl = String(this.getLabelForValue(value) || '');
                                return lbl.length > 20 ? lbl.slice(0, 19) + '…' : lbl;
                            },
                        },
                    },
                    y: {
                        stacked: true,
                        beginAtZero: true,
                        border: { display: false },
                        grid: { display: true },
                        ticks: { callback: (v) => ({$formatAxis}) },
                    },
                },
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 8,
                            boxHeight: 8,
                            padding: 14,
                        },
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false,
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            label: (ctx) => {
                                const v = Number(ctx.raw || 0);
                                return ' ' + ctx.dataset.label + ': ' + ({$formatVal});
                            },
                        },
                    },
                },
            }");
        }

        // Modern Vertical Bar, Line, or Area
        return RawJs::make("{
            maintainAspectRatio: false,
            scales: {
                x: {
                    border: { display: false },
                    grid: { display: false },
                    ticks: {
                        maxRotation: 0,
                        minRotation: 0,
                        autoSkip: true,
                        callback: function (value) {
                            const lbl = String(this.getLabelForValue(value) || '');
                            return lbl.length > 18 ? lbl.slice(0, 17) + '…' : lbl;
                        },
                    },
                },
                y: {
                    beginAtZero: true,
                    border: { display: false },
                    grid: { display: true },
                    ticks: { callback: (v) => ({$formatAxis}) },
                },
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    padding: 10,
                    cornerRadius: 8,
                    callbacks: {
                        title: (items) => items[0]?.label || '',
                        label: (ctx) => {
                            const v = Number(ctx.raw || 0);
                            return ' ' + (ctx.dataset.label ? ctx.dataset.label + ': ' : '') + ({$formatVal});
                        },
                    },
                },
            },
        }");
    }

    public function render(): View
    {
        $resolved = $this->resolvedSeries();
        $labels = $resolved['labels'];
        $values = $resolved['values'];
        $style = $this->chartStyle();
        $currency = InsightQuery::currencyFor($this->config);
        $aggregate = (string) ($this->config['aggregate'] ?? 'count');
        $isAdditive = in_array($aggregate, ['count', 'related_count', 'sum'], true);
        $sum = array_sum($values);

        $format = fn (float $v): string => $currency
            ? Number::currency($v, $currency)
            : Number::format($v, maxPrecision: 2);

        $palette = self::paletteColors(is_string($this->config['palette'] ?? null) ? $this->config['palette'] : null);
        $legendItems = [];
        if ($this->isRound() && $labels !== []) {
            foreach ($labels as $i => $label) {
                $val = (float) ($values[$i] ?? 0.0);
                $legendItems[] = [
                    'label' => $label,
                    'color' => $palette[$i % count($palette)],
                    'formatted' => $format($val),
                    'share' => ($isAdditive && $sum > 0) ? round(($val / $sum) * 100, 1) : null,
                ];
            }
        }

        $centerTotal = ($style === 'doughnut' && $isAdditive && $values !== [])
            ? $format($sum)
            : null;

        $centerSubtitle = match ($aggregate) {
            'sum' => filled($this->config['column'] ?? null)
                ? 'Total '.Str::lower($this->insightQuery()->labelFor((string) $this->config['column']))
                : 'Total',
            'related_count' => 'Total related',
            default => 'Total records',
        };

        $showInsight = (bool) ($this->config['show_insight'] ?? true);
        $insightCaption = $showInsight
            ? InsightQuery::leadCaption($labels, $values, $currency, includeShare: $isAdditive && $style !== 'line' && $style !== 'area')
            : null;

        return view('filament-insights::widgets.chart', [
            'heading' => $this->getHeading(),
            'description' => $this->getDescription(),
            'type' => $this->getType(),
            'style' => $style,
            'maxHeight' => $this->getMaxHeight(),
            'cachedData' => $this->getCachedData(),
            'options' => $this->getOptions(),
            'isEmpty' => $labels === [],
            'centerTotal' => $centerTotal,
            'centerSubtitle' => $centerSubtitle,
            'legendItems' => $legendItems,
            'insightCaption' => $insightCaption,
        ]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        $cfg = is_array($params['config'] ?? null) ? $params['config'] : $this->config;

        return view('filament-insights::components.skeleton', [
            'variant' => 'chart',
            'chart' => is_string($cfg['chart'] ?? null) ? $cfg['chart'] : 'bar',
            'height' => is_string($cfg['height'] ?? null) ? $cfg['height'] : null,
        ]);
    }

    protected function isRound(): bool
    {
        return in_array($this->chartStyle(), ['pie', 'doughnut'], true);
    }
}
