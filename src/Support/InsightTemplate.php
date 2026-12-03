<?php

namespace CarlJanzell\FilamentInsights\Support;

use CarlJanzell\FilamentInsights\FilamentInsightsPlugin;
use Closure;
use Illuminate\Support\Str;

class InsightTemplate
{
    /**
     * All available templates (built-in smart blueprints + plugin-registered templates).
     *
     * @return array<string, array{
     *     id: string,
     *     name: string,
     *     description: string,
     *     icon: string,
     *     scope: string,
     *     widgets?: array<int, array<string, mixed>>|Closure
     * }>
     */
    public static function all(): array
    {
        $templates = [
            'observatory' => [
                'id' => 'observatory',
                'name' => 'Executive Observatory',
                'description' => 'Hero banner with live metrics, breakdown charts, directory table, and footer note.',
                'icon' => 'heroicon-m-sparkles',
                'scope' => 'Full page',
            ],
            'snapshot_section' => [
                'id' => 'snapshot_section',
                'name' => 'Snapshot & Cards',
                'description' => 'A ready-made section pairing a Donut share ring with Metric Cards.',
                'icon' => 'heroicon-m-squares-2x2',
                'scope' => 'Section',
            ],
            'trends_section' => [
                'id' => 'trends_section',
                'name' => 'Trends & Distribution',
                'description' => 'A ready-made section combining an Area trend chart with a Distribution bar list.',
                'icon' => 'heroicon-m-presentation-chart-line',
                'scope' => 'Section',
            ],
            'directory_section' => [
                'id' => 'directory_section',
                'name' => 'Summary & Directory',
                'description' => 'A ready-made section with a KPI counter, grouped summary table, and searchable records table.',
                'icon' => 'heroicon-m-table-cells',
                'scope' => 'Section',
            ],
        ];

        $custom = rescue(
            fn (): array => FilamentInsightsPlugin::get()->getTemplates(),
            [],
            report: false,
        );

        foreach ($custom as $index => $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $id = is_string($entry['id'] ?? null) && $entry['id'] !== ''
                ? $entry['id']
                : 'custom_'.$index;

            $templates[$id] = [
                'id' => $id,
                'name' => (string) ($entry['name'] ?? Str::headline($id)),
                'description' => (string) ($entry['description'] ?? 'Custom pre-made dashboard section template.'),
                'icon' => is_string($entry['icon'] ?? null) && $entry['icon'] !== ''
                    ? $entry['icon']
                    : 'heroicon-m-rectangle-stack',
                'scope' => (string) ($entry['scope'] ?? 'Custom'),
                'widgets' => $entry['widgets'] ?? [],
            ];
        }

        return $templates;
    }

    /**
     * Generates the concrete list of section + widget configs for a chosen template and data source.
     *
     * @return list<array<string, mixed>>
     */
    public static function build(
        string $templateId,
        ?string $resource,
        ?InsightQuery $insights,
        string $sourceLabel,
    ): array {
        $all = static::all();
        $definition = $all[$templateId] ?? null;

        if ($definition === null) {
            return [];
        }

        if (isset($definition['widgets'])) {
            $resolved = $definition['widgets'] instanceof Closure
                ? ($definition['widgets'])($resource, $insights, $sourceLabel)
                : $definition['widgets'];

            return is_array($resolved) ? array_values(array_filter($resolved, 'is_array')) : [];
        }

        $groups = $insights?->options('group', includeRelated: false) ?? [];
        $dates = $insights?->options('date', includeRelated: false) ?? [];
        $numerics = $insights?->options('numeric', includeRelated: false) ?? [];
        $displayCols = $insights?->defaultDisplayColumns(4) ?? [];

        $firstGroup = array_key_first($groups);
        $firstGroupLabel = $firstGroup !== null ? ($groups[$firstGroup] ?? Str::headline((string) $firstGroup)) : null;
        $firstDate = array_key_first($dates);
        $firstNumeric = array_key_first($numerics);
        $firstNumericLabel = $firstNumeric !== null ? ($numerics[$firstNumeric] ?? Str::headline((string) $firstNumeric)) : null;

        $lowerSource = Str::lower($sourceLabel);

        return match ($templateId) {
            'observatory' => static::buildObservatory(
                $resource,
                $sourceLabel,
                $lowerSource,
                $firstGroup,
                $firstGroupLabel,
                $displayCols,
            ),
            'snapshot_section' => static::buildSnapshotSection(
                $resource,
                $sourceLabel,
                $firstGroup,
                $firstGroupLabel,
                $displayCols,
            ),
            'trends_section' => static::buildTrendsSection(
                $resource,
                $sourceLabel,
                $firstDate,
                $firstGroup,
                $firstGroupLabel,
            ),
            'directory_section' => static::buildDirectorySection(
                $resource,
                $sourceLabel,
                $firstGroup,
                $firstGroupLabel,
                $firstNumeric,
                $firstNumericLabel,
                $displayCols,
            ),
            default => [],
        };
    }

    /**
     * @param  list<string>  $displayCols
     * @return list<array<string, mixed>>
     */
    protected static function buildObservatory(
        ?string $resource,
        string $sourceLabel,
        string $lowerSource,
        ?string $firstGroup,
        ?string $firstGroupLabel,
        array $displayCols,
    ): array {
        $widgets = [];

        $heroMetrics = [];
        if ($resource !== null) {
            $heroMetrics[] = [
                'source' => 'model',
                'resource' => $resource,
                'label' => "Total {$sourceLabel}",
            ];
        }

        $widgets[] = [
            'type' => 'hero',
            'variant' => 'banner',
            'eyebrow' => 'Live Dashboard',
            'label' => "{$sourceLabel} Observatory",
            'highlight' => $sourceLabel,
            'description' => "Centralized overview of {$lowerSource}, category distributions, and live operational records.",
            'metrics' => $heroMetrics,
            'span' => 12,
            'surface' => 'transparent',
        ];

        $widgets[] = [
            'type' => 'section',
            'label' => "{$sourceLabel} Snapshot",
            'description' => 'Key totals and proportional breakdown across categories.',
            'icon' => 'heroicon-m-chart-bar',
        ];

        if ($firstGroup !== null) {
            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "{$sourceLabel} Share by {$firstGroupLabel}",
                'span' => 6,
                'aggregate' => 'count',
                'chart' => 'doughnut',
                'group_by' => $firstGroup,
                'limit' => 8,
                'surface' => 'transparent',
            ];

            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "{$sourceLabel} by {$firstGroupLabel}",
                'span' => 6,
                'aggregate' => 'count',
                'chart' => 'cards',
                'group_by' => $firstGroup,
                'limit' => 8,
                'surface' => 'transparent',
            ];
        } else {
            $widgets[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => "Total {$sourceLabel}",
                'span' => 4,
                'aggregate' => 'count',
                'icon' => 'heroicon-m-chart-bar',
            ];
        }

        $widgets[] = [
            'type' => 'section',
            'label' => 'Comparison & Records',
            'description' => "Compare top groups and browse recent {$lowerSource}.",
            'icon' => 'heroicon-m-folder',
            'collapsible' => true,
        ];

        if ($firstGroup !== null) {
            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "Top {$sourceLabel} by {$firstGroupLabel}",
                'span' => $displayCols !== [] ? 6 : 12,
                'aggregate' => 'count',
                'chart' => 'horizontal_bar',
                'group_by' => $firstGroup,
                'limit' => 8,
            ];
        }

        if ($displayCols !== []) {
            $widgets[] = [
                'type' => 'table',
                'table_mode' => 'records',
                'resource' => $resource,
                'label' => "{$sourceLabel} Directory",
                'span' => $firstGroup !== null ? 6 : 12,
                'columns' => $displayCols,
                'limit' => 8,
                'searchable' => true,
            ];
        }

        $widgets[] = [
            'type' => 'note',
            'note_style' => 'footer',
            'label' => 'Data Source',
            'body' => "Live metrics calculated directly from {$sourceLabel} records.",
            'span' => 12,
        ];

        return $widgets;
    }

    /**
     * @param  list<string>  $displayCols
     * @return list<array<string, mixed>>
     */
    protected static function buildSnapshotSection(
        ?string $resource,
        string $sourceLabel,
        ?string $firstGroup,
        ?string $firstGroupLabel,
        array $displayCols,
    ): array {
        $widgets = [
            [
                'type' => 'section',
                'label' => "{$sourceLabel} Snapshot",
                'description' => 'Proportional breakdown paired with quick metric cards.',
                'icon' => 'heroicon-m-sparkles',
            ],
        ];

        if ($firstGroup !== null) {
            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "Share by {$firstGroupLabel}",
                'span' => 6,
                'aggregate' => 'count',
                'chart' => 'doughnut',
                'group_by' => $firstGroup,
                'limit' => 8,
                'surface' => 'transparent',
            ];

            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "{$sourceLabel} by {$firstGroupLabel}",
                'span' => 6,
                'aggregate' => 'count',
                'chart' => 'cards',
                'group_by' => $firstGroup,
                'limit' => 8,
                'surface' => 'transparent',
            ];
        } else {
            $widgets[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => "Total {$sourceLabel}",
                'span' => 4,
                'aggregate' => 'count',
            ];

            if ($displayCols !== []) {
                $widgets[] = [
                    'type' => 'table',
                    'table_mode' => 'records',
                    'resource' => $resource,
                    'label' => "Recent {$sourceLabel}",
                    'span' => 8,
                    'columns' => $displayCols,
                    'limit' => 6,
                    'searchable' => true,
                ];
            }
        }

        return $widgets;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected static function buildTrendsSection(
        ?string $resource,
        string $sourceLabel,
        ?string $firstDate,
        ?string $firstGroup,
        ?string $firstGroupLabel,
    ): array {
        $widgets = [
            [
                'type' => 'section',
                'label' => "{$sourceLabel} Trends & Distribution",
                'description' => 'Track changes over time and compare leading categories.',
                'icon' => 'heroicon-m-bolt',
            ],
        ];

        if ($firstDate !== null) {
            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "{$sourceLabel} Over Time",
                'span' => $firstGroup !== null ? 8 : 12,
                'aggregate' => 'count',
                'chart' => 'area',
                'group_by' => '@month',
                'date_column' => $firstDate,
            ];
        } else {
            $widgets[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => "Total {$sourceLabel}",
                'span' => $firstGroup !== null ? 4 : 12,
                'aggregate' => 'count',
            ];
        }

        if ($firstGroup !== null) {
            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "{$firstGroupLabel} Distribution",
                'span' => $firstDate !== null ? 4 : 8,
                'aggregate' => 'count',
                'chart' => 'distribution',
                'group_by' => $firstGroup,
                'limit' => 8,
            ];
        }

        return $widgets;
    }

    /**
     * @param  list<string>  $displayCols
     * @return list<array<string, mixed>>
     */
    protected static function buildDirectorySection(
        ?string $resource,
        string $sourceLabel,
        ?string $firstGroup,
        ?string $firstGroupLabel,
        ?string $firstNumeric,
        ?string $firstNumericLabel,
        array $displayCols,
    ): array {
        $widgets = [
            [
                'type' => 'section',
                'label' => "{$sourceLabel} Summary & Directory",
                'description' => 'Totals by category alongside a searchable record directory.',
                'icon' => 'heroicon-m-document-text',
            ],
            [
                'type' => 'stat',
                'resource' => $resource,
                'label' => "Total {$sourceLabel}",
                'span' => $firstGroup !== null ? 4 : 12,
                'aggregate' => 'count',
                'icon' => 'heroicon-m-folder',
            ],
        ];

        if ($firstGroup !== null) {
            $summaryWidget = [
                'type' => 'table',
                'table_mode' => 'summary',
                'resource' => $resource,
                'label' => $firstNumeric !== null
                    ? "{$firstNumericLabel} by {$firstGroupLabel}"
                    : "{$sourceLabel} by {$firstGroupLabel}",
                'span' => 8,
                'aggregate' => $firstNumeric !== null ? 'sum' : 'count',
                'group_by' => $firstGroup,
                'show_total' => true,
            ];

            if ($firstNumeric !== null) {
                $summaryWidget['column'] = $firstNumeric;
            }

            $widgets[] = $summaryWidget;
        }

        if ($displayCols !== []) {
            $widgets[] = [
                'type' => 'table',
                'table_mode' => 'records',
                'resource' => $resource,
                'label' => "{$sourceLabel} List",
                'span' => 12,
                'columns' => $displayCols,
                'limit' => 10,
                'searchable' => true,
            ];
        }

        return $widgets;
    }
}
