<?php

namespace CarlJanzell\FilamentInsights\Widgets;

use CarlJanzell\FilamentInsights\Support\InsightQuery;
use Filament\Widgets\Widget;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class InsightTable extends Widget
{
    /** Semantic accent => color for interactive focus/sort highlights and share bars. */
    protected const ACCENTS = [
        'primary' => 'var(--primary-500, #229A6D)',
        'info' => '#0284c7',
        'success' => '#10b981',
        'warning' => '#f59e0b',
        'danger' => '#ef4444',
        'gray' => '#64748b',
    ];

    /** Locked: column names in here reach SQL. */
    #[Locked]
    public array $config = [];

    #[Locked]
    public string $resource = '';

    public string $search = '';

    public ?string $sortColumn = null;

    public ?string $sortDirection = null;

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

    public function sortBy(string $column): void
    {
        if ($this->sortColumn === $column) {
            if ($this->sortDirection === 'asc') {
                $this->sortDirection = 'desc';
            } else {
                // Third click resets cleanly back to the widget's default sorting.
                $this->sortColumn = null;
                $this->sortDirection = null;
            }

            return;
        }

        $this->sortColumn = $column;
        $this->sortDirection = 'asc';
    }

    public function clearSearch(): void
    {
        $this->search = '';
    }

    // Overridden as a method rather than declaring `$view`: Filament 3 declares `$view` static, 4 and 5 don't.
    public function render(): View
    {
        return view('filament-insights::widgets.table', $this->getViewData());
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return $this->getTableData();
    }

    protected function isSummaryMode(): bool
    {
        $mode = $this->config['table_mode'] ?? null;

        if ($mode === 'summary') {
            return true;
        }

        if ($mode === 'records') {
            return false;
        }

        return blank($this->config['columns'] ?? null) && filled($this->config['group_by'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getTableData(): array
    {
        $insights = $this->insightQuery();
        $colorKey = is_string($this->config['color'] ?? null) && isset(self::ACCENTS[$this->config['color']])
            ? $this->config['color']
            : 'primary';
        $accent = self::ACCENTS[$colorKey];

        if ($this->isSummaryMode()) {
            return $this->buildSummaryData($insights, $accent);
        }

        $searchable = (bool) ($this->config['searchable'] ?? true);

        $result = $insights->records(
            $this->config,
            search: $searchable ? $this->search : null,
            sortColumn: $this->sortColumn,
            sortDirection: $this->sortDirection,
        );

        return [
            'mode' => 'records',
            'heading' => $this->getHeading(),
            'description' => $this->getDescription(),
            'searchable' => $searchable,
            'accent' => $accent,
            'columns' => $result['columns'],
            'rows' => $result['rows'],
            'shownCount' => count($result['rows']),
            'totalCount' => $result['totalCount'],
            'sortColumn' => $result['sortColumn'],
            'sortDirection' => $result['sortDirection'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildSummaryData(InsightQuery $insights, string $accent): array
    {
        [$labels, $values] = $insights->series($this->config);
        $currency = InsightQuery::currencyFor($this->config);
        $aggregate = (string) ($this->config['aggregate'] ?? 'count');
        $group = (string) ($this->config['group_by'] ?? '');
        $isTimeline = str_starts_with($group, '@');

        $format = fn (float $value): string => $currency
            ? Number::currency($value, $currency)
            : Number::format($value, maxPrecision: 2);

        $isAdditive = in_array($aggregate, ['count', 'related_count', 'sum'], true);
        $sum = $isAdditive ? array_sum($values) : 0.0;
        $showShare = $isAdditive && $sum > 0 && $values !== [];
        $showTotal = (bool) ($this->config['show_total'] ?? true) && $isAdditive && count($values) > 1;

        $groupHeader = $isTimeline
            ? Str::ucfirst(substr($group, 1))
            : ($group !== '' ? $insights->labelFor($group) : 'Group');

        $column = (string) ($this->config['column'] ?? '');
        $colLabel = $column !== '' ? $insights->labelFor($column) : '';
        $valueHeader = match ($aggregate) {
            'count' => 'Records',
            'related_count' => $colLabel !== '' ? $colLabel : 'Related records',
            'count_distinct' => $colLabel !== '' ? 'Unique '.$colLabel : 'Unique values',
            'sum' => $colLabel !== '' ? $colLabel : 'Total',
            'avg' => $colLabel !== '' ? 'Avg '.$colLabel : 'Average',
            'min' => $colLabel !== '' ? 'Min '.$colLabel : 'Lowest',
            'max' => $colLabel !== '' ? 'Max '.$colLabel : 'Highest',
            default => $colLabel !== '' ? $colLabel : Str::ucfirst($aggregate),
        };

        $rows = [];
        foreach ($labels as $index => $label) {
            $value = (float) ($values[$index] ?? 0.0);
            $rows[] = [
                'rank' => $index + 1,
                'label' => $label,
                'value' => $value,
                'formatted' => $format($value),
                'share' => $showShare ? round(($value / $sum) * 100, 1) : null,
            ];
        }

        return [
            'mode' => 'summary',
            'heading' => $this->getHeading(),
            'description' => $this->getDescription(),
            'searchable' => false,
            'accent' => $accent,
            'groupHeader' => $groupHeader,
            'valueHeader' => $valueHeader,
            'showRank' => ! $isTimeline,
            'showShare' => $showShare,
            'showTotal' => $showTotal,
            'totalFormatted' => $format($sum),
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        $cfg = is_array($params['config'] ?? null) ? $params['config'] : $this->config;

        return view('filament-insights::components.skeleton', [
            'variant' => 'table',
            'height' => is_string($cfg['height'] ?? null) ? $cfg['height'] : null,
        ]);
    }
}
