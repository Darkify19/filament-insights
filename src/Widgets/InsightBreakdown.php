<?php

namespace CarlJanzell\FilamentInsights\Widgets;

use CarlJanzell\FilamentInsights\Support\InsightQuery;
use Filament\Widgets\Widget;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class InsightBreakdown extends Widget
{
    /** Semantic accent => bar hex (mirrors InsightChart editorial accents). */
    protected const ACCENTS = [
        'primary' => '#229A6D',
        'info' => '#0284c7',
        'success' => '#10b981',
        'warning' => '#d97706',
        'danger' => '#ef4444',
        'gray' => '#64748b',
    ];

    /** Locked: column names in here reach SQL. */
    #[Locked]
    public array $config = [];

    #[Locked]
    public string $resource = '';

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

    public function style(): string
    {
        return ($this->config['chart'] ?? 'distribution') === 'cards' ? 'cards' : 'distribution';
    }

    // Overridden as a method rather than declaring `$view`: Filament 3 declares `$view` static, 4 and 5 don't.
    public function render(): View
    {
        return view('filament-insights::widgets.breakdown', $this->getViewData());
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $insights = $this->insightQuery();
        [$labels, $values] = $insights->series($this->config);

        $style = $this->style();
        $currency = InsightQuery::currencyFor($this->config);
        $aggregate = (string) ($this->config['aggregate'] ?? 'count');
        $isAdditive = in_array($aggregate, ['count', 'related_count', 'sum'], true);

        $format = fn (float $value): string => $currency
            ? Number::currency($value, $currency)
            : Number::format($value, maxPrecision: 2);

        $sum = $isAdditive ? array_sum($values) : 0.0;
        $max = $values !== [] ? max($values) : 0.0;

        $palette = InsightChart::paletteColors(is_string($this->config['palette'] ?? null) ? $this->config['palette'] : null);
        $hasCustomColor = is_string($this->config['color'] ?? null) && isset(self::ACCENTS[$this->config['color']]);
        $hasCustomPalette = is_string($this->config['palette'] ?? null) && $this->config['palette'] !== 'default' && isset(InsightChart::PALETTES[$this->config['palette']]);
        $accent = (! $hasCustomColor && $hasCustomPalette)
            ? $palette[0]
            : self::ACCENTS[$hasCustomColor ? $this->config['color'] : 'primary'];

        $unitNoun = match ($aggregate) {
            'sum' => filled($this->config['column'] ?? null)
                ? Str::lower($insights->labelFor((string) $this->config['column']))
                : 'total',
            'related_count' => filled($this->config['column'] ?? null)
                ? Str::lower($insights->labelFor((string) $this->config['column']))
                : 'total',
            default => 'total',
        };

        $items = [];
        foreach ($labels as $index => $label) {
            $value = (float) ($values[$index] ?? 0.0);
            $share = ($isAdditive && $sum > 0) ? round(($value / $sum) * 100, 1) : null;
            $barWidth = $share !== null
                ? min(100.0, max(0.0, $share))
                : ($max > 0 ? min(100.0, max(0.0, round(($value / $max) * 100, 1))) : 0.0);

            $items[] = [
                'label' => $label,
                'value' => $value,
                'formatted' => $format($value),
                'share' => $share,
                'barWidth' => $barWidth,
                'color' => $palette[$index % count($palette)],
            ];
        }

        $showInsight = (bool) ($this->config['show_insight'] ?? true);
        $insightCaption = $showInsight
            ? InsightQuery::leadCaption($labels, $values, $currency, includeShare: $isAdditive)
            : null;

        return [
            'heading' => $this->getHeading(),
            'description' => $this->getDescription(),
            'style' => $style,
            'accent' => $accent,
            'items' => $items,
            'unitNoun' => $unitNoun,
            'totalFormatted' => ($isAdditive && $values !== []) ? $format($sum) : null,
            'itemCount' => count($items),
            'insightCaption' => $insightCaption,
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        $cfg = is_array($params['config'] ?? null) ? $params['config'] : $this->config;

        return view('filament-insights::components.skeleton', [
            'variant' => 'breakdown',
            'chart' => is_string($cfg['chart'] ?? null) ? $cfg['chart'] : 'cards',
        ]);
    }
}
