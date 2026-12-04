<?php

namespace CarlJanzell\FilamentInsights\Support;

use CarlJanzell\FilamentInsights\FilamentInsightsPlugin;
use CarlJanzell\FilamentInsights\Models\InsightDashboard;
use CarlJanzell\FilamentInsights\Widgets\InsightStat;
use Closure;
use Illuminate\Support\Str;

class InsightTemplate
{
    /** Reserved `insight_dashboards.key` used to store user-saved reusable templates (zero migration). */
    public const STORAGE_KEY = '__saved_templates__';

    /** Maximum number of saved custom UI templates persisted in the database. */
    public const MAX_SAVED = 50;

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
                'includes' => ['Hero Banner', '2 Sections', 'Donut Chart', 'Metric Cards', 'Horizontal Bar', 'Directory Table', 'Footer Note'],
                'icon' => 'heroicon-m-sparkles',
                'scope' => 'Full page',
                'recommends_date_filter' => false,
            ],
            'kpi_command' => [
                'id' => 'kpi_command',
                'name' => 'KPI Command Center',
                'description' => 'Compact header, 4-card KPI strip, area trend paired with distribution bars, and searchable directory.',
                'includes' => ['Compact Header', '4× KPI Stat', 'Area Trend', 'Distribution Bars', 'Directory Table'],
                'icon' => 'heroicon-m-bolt',
                'scope' => 'Full page',
                'recommends_date_filter' => true,
            ],
            'editorial_brief' => [
                'id' => 'editorial_brief',
                'name' => 'Editorial Report Brief',
                'description' => 'Centered display headline, key takeaway callout, frameless emerald charts, summary table, and footnote.',
                'includes' => ['Display Hero', 'Callout Note', 'Donut Chart', 'Horizontal Bar', 'Summary Table', 'Footer Note'],
                'icon' => 'heroicon-m-document-text',
                'scope' => 'Full page',
                'recommends_date_filter' => false,
            ],
            'pulse_monitor' => [
                'id' => 'pulse_monitor',
                'name' => 'Activity & Pulse Monitor',
                'description' => 'Split hero with live highlights, 30-day daily activity line chart, trend KPIs, and recent feed.',
                'includes' => ['Split Hero', '30d Line Chart', '2× Trend KPI', 'Category Bar', 'Recent Records Table'],
                'icon' => 'heroicon-m-clock',
                'scope' => 'Full page',
                'recommends_date_filter' => true,
            ],
            'snapshot_section' => [
                'id' => 'snapshot_section',
                'name' => 'Snapshot & Cards',
                'description' => 'A ready-made section pairing a Donut share ring with Metric Cards.',
                'includes' => ['Section', 'Donut Chart', 'Metric Cards'],
                'icon' => 'heroicon-m-squares-2x2',
                'scope' => 'Section',
                'recommends_date_filter' => false,
            ],
            'trends_section' => [
                'id' => 'trends_section',
                'name' => 'Trends & Distribution',
                'description' => 'A ready-made section combining an Area trend chart with a Distribution bar list.',
                'includes' => ['Section', 'Area Trend', 'Distribution Bars'],
                'icon' => 'heroicon-m-presentation-chart-line',
                'scope' => 'Section',
                'recommends_date_filter' => false,
            ],
            'directory_section' => [
                'id' => 'directory_section',
                'name' => 'Summary & Directory',
                'description' => 'A ready-made section with a KPI counter, grouped summary table, and searchable records table.',
                'includes' => ['Section', 'KPI Stat', 'Summary Table', 'Directory Table'],
                'icon' => 'heroicon-m-table-cells',
                'scope' => 'Section',
                'recommends_date_filter' => false,
            ],
            'kpi_strip' => [
                'id' => 'kpi_strip',
                'name' => 'KPI Counter Strip',
                'description' => 'A balanced row of 4 accent-bordered KPI stat cards ready to drop at the top of any tab.',
                'includes' => ['Section', '4× KPI Stat'],
                'icon' => 'heroicon-m-chart-bar',
                'scope' => 'Section',
                'recommends_date_filter' => false,
            ],
            'comparison_matrix' => [
                'id' => 'comparison_matrix',
                'name' => 'Comparison Matrix',
                'description' => 'Colorblind-safe stacked bar comparison paired with a horizontal category ranking.',
                'includes' => ['Section', 'Stacked Bar', 'Horizontal Ranking'],
                'icon' => 'heroicon-m-chart-bar-square',
                'scope' => 'Section',
                'recommends_date_filter' => false,
            ],
            'numeric_breakdown' => [
                'id' => 'numeric_breakdown',
                'name' => 'Totals & Numeric Analysis',
                'description' => 'Sum, average, and peak KPI counters paired with a grouped bar chart and totals summary table.',
                'includes' => ['Section', '3× Numeric KPI', 'Grouped Bar', 'Summary Table'],
                'icon' => 'heroicon-m-banknotes',
                'scope' => 'Section',
                'recommends_date_filter' => false,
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
                'includes' => is_array($entry['includes'] ?? null)
                    ? array_values(array_filter($entry['includes'], 'is_string'))
                    : (is_array($entry['widgets'] ?? null) ? static::summarizeWidgets($entry['widgets']) : []),
                'icon' => is_string($entry['icon'] ?? null) && $entry['icon'] !== ''
                    ? $entry['icon']
                    : 'heroicon-m-rectangle-stack',
                'scope' => (string) ($entry['scope'] ?? 'Custom'),
                'recommends_date_filter' => (bool) ($entry['recommends_date_filter'] ?? false),
                'widgets' => $entry['widgets'] ?? [],
            ];
        }

        foreach (static::saved() as $id => $entry) {
            $templates[$id] = $entry;
        }

        return $templates;
    }

    /**
     * Loads manager-saved custom templates from `insight_dashboards` (key `__saved_templates__`).
     *
     * @return array<string, array{
     *     id: string,
     *     name: string,
     *     description: string,
     *     icon: string,
     *     scope: string,
     *     saved: bool,
     *     recommends_date_filter: bool,
     *     source_resource: ?string,
     *     source_label: ?string,
     *     widgets: list<array<string, mixed>>
     * }>
     */
    public static function saved(): array
    {
        $raw = rescue(
            static fn (): mixed => InsightDashboard::query()
                ->where('key', self::STORAGE_KEY)
                ->value('widgets'),
            null,
            report: false,
        );

        if (! is_array($raw)) {
            return [];
        }

        $saved = [];

        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $id = trim((string) ($entry['id'] ?? ''));
            $name = trim((string) ($entry['name'] ?? ''));
            $widgets = is_array($entry['widgets'] ?? null)
                ? array_values(array_filter($entry['widgets'], 'is_array'))
                : [];

            if ($id === '' || $name === '' || $widgets === []) {
                continue;
            }

            $icon = is_string($entry['icon'] ?? null) && array_key_exists($entry['icon'], InsightStat::ICONS)
                ? $entry['icon']
                : 'heroicon-m-sparkles';

            $saved[$id] = [
                'id' => $id,
                'name' => Str::limit($name, 50, ''),
                'description' => Str::limit(trim((string) ($entry['description'] ?? 'Saved custom dashboard template.')), 160, ''),
                'includes' => static::summarizeWidgets($widgets),
                'icon' => $icon,
                'scope' => 'Saved',
                'saved' => true,
                'recommends_date_filter' => (bool) ($entry['recommends_date_filter'] ?? false),
                'source_resource' => is_string($entry['source_resource'] ?? null) && $entry['source_resource'] !== '' ? $entry['source_resource'] : null,
                'source_label' => is_string($entry['source_label'] ?? null) && $entry['source_label'] !== '' ? $entry['source_label'] : null,
                'widgets' => $widgets,
            ];
        }

        return $saved;
    }

    public static function isSaved(string $templateId): bool
    {
        return array_key_exists($templateId, static::saved());
    }

    /**
     * Saves a manager's custom tab layout as a reusable template (zero migration).
     *
     * @param  list<array<string, mixed>>  $widgets
     * @param  array{description?: ?string, icon?: ?string, recommends_date_filter?: bool, source_resource?: ?string, source_label?: ?string}  $meta
     * @return array<string, mixed>
     */
    public static function saveCustom(string $name, array $widgets, array $meta = []): array
    {
        $cleanName = Str::limit(trim($name), 50, '');
        if ($cleanName === '') {
            $cleanName = 'Custom Template';
        }

        $cleanWidgets = array_values(array_filter($widgets, 'is_array'));
        $existing = static::saved();

        $baseSlug = Str::slug($cleanName, '_');
        if ($baseSlug === '') {
            $baseSlug = 'template';
        }

        $id = 'saved_'.$baseSlug;
        $suffix = 2;
        while (isset($existing[$id])) {
            $id = 'saved_'.$baseSlug.'_'.$suffix;
            $suffix++;
        }

        $widgetCount = count(array_filter(
            $cleanWidgets,
            static fn (array $item): bool => ($item['type'] ?? null) !== 'section',
        ));
        $description = trim((string) ($meta['description'] ?? ''));
        if ($description === '') {
            $description = 'Saved custom layout with '.$widgetCount.' '.($widgetCount === 1 ? 'widget' : 'widgets').'.';
        }

        $icon = is_string($meta['icon'] ?? null) && array_key_exists($meta['icon'], InsightStat::ICONS)
            ? $meta['icon']
            : 'heroicon-m-sparkles';

        $entry = [
            'id' => $id,
            'name' => $cleanName,
            'description' => Str::limit($description, 160, ''),
            'icon' => $icon,
            'scope' => 'Saved',
            'saved' => true,
            'recommends_date_filter' => (bool) ($meta['recommends_date_filter'] ?? false),
            'source_resource' => is_string($meta['source_resource'] ?? null) && $meta['source_resource'] !== '' ? $meta['source_resource'] : null,
            'source_label' => is_string($meta['source_label'] ?? null) && $meta['source_label'] !== '' ? $meta['source_label'] : null,
            'widgets' => $cleanWidgets,
        ];

        $existing[$id] = $entry;
        $persisted = array_slice(array_values($existing), -self::MAX_SAVED);

        InsightDashboard::query()->updateOrCreate(
            ['key' => self::STORAGE_KEY],
            ['widgets' => $persisted],
        );

        return $entry;
    }

    /**
     * Deletes a manager-saved template by its ID.
     */
    public static function deleteCustom(string $templateId): bool
    {
        $existing = static::saved();

        if (! isset($existing[$templateId])) {
            return false;
        }

        unset($existing[$templateId]);

        InsightDashboard::query()->updateOrCreate(
            ['key' => self::STORAGE_KEY],
            ['widgets' => array_values($existing)],
        );

        return true;
    }

    /**
     * Whether a template benefits from automatically enabling the tab's Global Date Filter Bar.
     */
    public static function recommendsDateFilter(string $templateId): bool
    {
        $all = static::all();

        return (bool) ($all[$templateId]['recommends_date_filter'] ?? false);
    }

    /**
     * Generates widgets for one or multiple selected data sources. When multiple models are chosen,
     * combines top Hero live metrics into a single banner and builds per-dataset sections cleanly.
     *
     * @param  list<array{resource: ?string, insights: ?InsightQuery, label: string}>  $sources
     * @return list<array<string, mixed>>
     */
    public static function buildForMultiple(string $templateId, array $sources): array
    {
        if ($sources === []) {
            return static::build($templateId, null, null, 'Records');
        }

        if (count($sources) === 1) {
            $first = $sources[0];

            return static::build($templateId, $first['resource'], $first['insights'], $first['label']);
        }

        $perSource = [];
        foreach ($sources as $src) {
            $built = static::build($templateId, $src['resource'], $src['insights'], $src['label']);
            if ($built !== []) {
                $perSource[] = [
                    'source' => $src,
                    'widgets' => $built,
                ];
            }
        }

        if ($perSource === []) {
            return [];
        }

        $combined = [];
        $hero = null;
        $footer = null;

        // If the template leads with a Hero banner, unify all selected models' live counts into one top Hero.
        $firstWidgets = $perSource[0]['widgets'];
        if (($firstWidgets[0]['type'] ?? null) === 'hero') {
            $hero = $firstWidgets[0];
            $labels = array_values(array_filter(array_map(
                static fn (array $entry): string => trim($entry['source']['label']),
                $perSource,
            )));

            $joinedTitle = count($labels) === 2
                ? $labels[0].' & '.$labels[1]
                : 'Multi-Dataset';
            $hero['label'] = static::replaceSourceLabel(
                (string) ($hero['label'] ?? 'Overview'),
                $perSource[0]['source']['label'],
                $joinedTitle,
            );
            if (isset($hero['highlight']) && is_string($hero['highlight'])) {
                $hero['highlight'] = static::replaceSourceLabel(
                    $hero['highlight'],
                    $perSource[0]['source']['label'],
                    $joinedTitle,
                );
            }
            if (isset($hero['description']) && is_string($hero['description'])) {
                $hero['description'] = 'Unified live overview across '.implode(', ', $labels).'.';
            }

            if (($hero['variant'] ?? 'banner') !== 'header') {
                $metrics = [];
                foreach (array_slice($perSource, 0, 4) as $entry) {
                    if ($entry['source']['resource'] !== null) {
                        $metrics[] = [
                            'source' => 'model',
                            'resource' => $entry['source']['resource'],
                            'label' => 'Total '.$entry['source']['label'],
                        ];
                    }
                }
                if ($metrics !== []) {
                    $hero['metrics'] = $metrics;
                }
            }

            $combined[] = $hero;
        }

        foreach ($perSource as $entry) {
            $src = $entry['source'];
            $items = $entry['widgets'];

            if ($hero !== null && ($items[0]['type'] ?? null) === 'hero') {
                array_shift($items);
            }

            // Hold trailing footer note until the end so we don't repeat it between datasets.
            $last = $items !== [] ? $items[count($items) - 1] : null;
            if ($last !== null && ($last['type'] ?? null) === 'note' && ($last['note_style'] ?? null) === 'footer') {
                $footer = array_pop($items);
            }

            if ($items === []) {
                continue;
            }

            // Ensure each model's block opens with a clear section header.
            if (($items[0]['type'] ?? null) !== 'section') {
                $combined[] = [
                    'type' => 'section',
                    'label' => $src['label'],
                    'description' => 'Live metrics and breakdown for '.Str::lower($src['label']).'.',
                ];
            }

            array_push($combined, ...$items);
        }

        if ($footer !== null) {
            $allLabels = implode(', ', array_map(static fn (array $e): string => $e['source']['label'], $perSource));
            $footer['body'] = "Live metrics calculated directly from {$allLabels} records.";
            $combined[] = $footer;
        }

        return $combined;
    }

    /**
     * Produces human-readable widget chips (e.g. `2× KPI Stat`, `Donut Chart`, `Records Table`)
     * so users know exactly what widgets a saved or custom template adds.
     *
     * @param  list<array<string, mixed>>  $widgets
     * @return list<string>
     */
    public static function summarizeWidgets(array $widgets): array
    {
        $counts = [];

        foreach ($widgets as $item) {
            if (! is_array($item)) {
                continue;
            }

            $label = match ($item['type'] ?? null) {
                'section' => 'Section',
                'hero' => ($item['variant'] ?? null) === 'header' ? 'Compact Header' : 'Hero Banner',
                'note' => match ($item['note_style'] ?? 'callout') {
                    'footer' => 'Footer Note',
                    'subheader' => 'Sub-header',
                    default => 'Callout Note',
                },
                'stat' => 'KPI Stat',
                'table' => ($item['table_mode'] ?? 'records') === 'summary' ? 'Summary Table' : 'Records Table',
                'chart' => match ($item['chart'] ?? 'bar') {
                    'doughnut' => 'Donut Chart',
                    'pie' => 'Pie Chart',
                    'line' => 'Line Chart',
                    'area' => 'Area Trend',
                    'horizontal_bar' => 'Horizontal Bar',
                    'stacked_bar' => 'Stacked Bar',
                    'distribution' => 'Distribution Bars',
                    'cards' => 'Metric Cards',
                    default => 'Bar Chart',
                },
                'widget' => 'Custom Widget',
                default => null,
            };

            if ($label !== null) {
                $counts[$label] = ($counts[$label] ?? 0) + 1;
            }
        }

        $chips = [];
        foreach ($counts as $name => $count) {
            $chips[] = $count > 1 ? "{$count}× {$name}" : $name;
        }

        return $chips;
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
            if ($definition['widgets'] instanceof Closure) {
                $resolved = ($definition['widgets'])($resource, $insights, $sourceLabel);

                return is_array($resolved) ? array_values(array_filter($resolved, 'is_array')) : [];
            }

            $staticWidgets = is_array($definition['widgets'])
                ? array_values(array_filter($definition['widgets'], 'is_array'))
                : [];

            if ($staticWidgets === [] || $resource === null) {
                return $staticWidgets;
            }

            return static::rebindWidgets(
                widgets: $staticWidgets,
                targetResource: $resource,
                targetInsights: $insights,
                targetLabel: $sourceLabel,
                previousSourceLabel: is_string($definition['source_label'] ?? null) ? $definition['source_label'] : null,
                updateTitles: true,
            );
        }

        $groups = $insights?->options('group', includeRelated: false) ?? [];
        $dates = $insights?->options('date', includeRelated: false) ?? [];
        $numerics = $insights?->options('numeric', includeRelated: false) ?? [];
        $displayCols = $insights?->defaultDisplayColumns(4) ?? [];

        $groupKeys = array_keys($groups);
        $firstGroup = $groupKeys[0] ?? null;
        $firstGroupLabel = $firstGroup !== null ? ($groups[$firstGroup] ?? Str::headline((string) $firstGroup)) : null;
        $secondGroup = $groupKeys[1] ?? null;
        $secondGroupLabel = $secondGroup !== null ? ($groups[$secondGroup] ?? Str::headline((string) $secondGroup)) : null;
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
            'kpi_command' => static::buildKpiCommand(
                $resource,
                $sourceLabel,
                $lowerSource,
                $firstDate,
                $firstGroup,
                $firstGroupLabel,
                $firstNumeric,
                $firstNumericLabel,
                $displayCols,
            ),
            'editorial_brief' => static::buildEditorialBrief(
                $resource,
                $sourceLabel,
                $lowerSource,
                $firstGroup,
                $firstGroupLabel,
                $firstNumeric,
                $firstNumericLabel,
            ),
            'pulse_monitor' => static::buildPulseMonitor(
                $resource,
                $sourceLabel,
                $lowerSource,
                $firstDate,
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
            'kpi_strip' => static::buildKpiStrip(
                $resource,
                $sourceLabel,
                $firstDate,
                $firstGroup,
                $firstGroupLabel,
                $firstNumeric,
                $firstNumericLabel,
            ),
            'comparison_matrix' => static::buildComparisonMatrix(
                $resource,
                $sourceLabel,
                $firstGroup,
                $firstGroupLabel,
                $secondGroup,
                $secondGroupLabel,
            ),
            'numeric_breakdown' => static::buildNumericBreakdown(
                $resource,
                $sourceLabel,
                $firstDate,
                $firstGroup,
                $firstGroupLabel,
                $firstNumeric,
                $firstNumericLabel,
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
            'surface' => 'transparent',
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

    /**
     * Full-page KPI Command Center: compact header, 4 accent-left KPI cards,
     * ocean-themed trend + distribution row, and compact searchable directory.
     *
     * @param  list<string>  $displayCols
     * @return list<array<string, mixed>>
     */
    protected static function buildKpiCommand(
        ?string $resource,
        string $sourceLabel,
        string $lowerSource,
        ?string $firstDate,
        ?string $firstGroup,
        ?string $firstGroupLabel,
        ?string $firstNumeric,
        ?string $firstNumericLabel,
        array $displayCols,
    ): array {
        $widgets = [
            [
                'type' => 'hero',
                'variant' => 'header',
                'size' => 'lg',
                'eyebrow' => 'Command Center',
                'label' => "{$sourceLabel} Overview",
                'description' => "Live KPI counters, activity trends, and searchable {$lowerSource}.",
                'span' => 12,
                'surface' => 'transparent',
                'padding' => 'none',
            ],
            ...static::buildKpiCards(
                $resource,
                $sourceLabel,
                $firstDate,
                $firstGroup,
                $firstGroupLabel,
                $firstNumeric,
                $firstNumericLabel,
            ),
        ];

        if ($firstDate !== null || $firstGroup !== null) {
            $widgets[] = [
                'type' => 'section',
                'label' => 'Trends & Category Share',
                'description' => "Recent momentum and leading {$lowerSource} groups.",
            ];
        }

        if ($firstDate !== null) {
            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "{$sourceLabel} Activity Trend",
                'span' => $firstGroup !== null ? 8 : 12,
                'aggregate' => 'count',
                'chart' => 'area',
                'group_by' => '@month',
                'date_column' => $firstDate,
                'palette' => 'ocean',
                'radius' => 'soft',
            ];
        }

        if ($firstGroup !== null) {
            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "By {$firstGroupLabel}",
                'span' => $firstDate !== null ? 4 : 12,
                'aggregate' => 'count',
                'chart' => 'distribution',
                'group_by' => $firstGroup,
                'limit' => 8,
                'palette' => 'ocean',
                'radius' => 'soft',
            ];
        }

        if ($displayCols !== []) {
            $widgets[] = [
                'type' => 'table',
                'table_mode' => 'records',
                'resource' => $resource,
                'label' => "{$sourceLabel} Directory",
                'span' => 12,
                'columns' => $displayCols,
                'limit' => 8,
                'height' => 'compact',
                'searchable' => true,
            ];
        }

        return $widgets;
    }

    /**
     * Full-page Editorial Report Brief: centered Display hero, accent callout,
     * frameless emerald visual breakdown, grouped summary table, and footnote.
     *
     * @return list<array<string, mixed>>
     */
    protected static function buildEditorialBrief(
        ?string $resource,
        string $sourceLabel,
        string $lowerSource,
        ?string $firstGroup,
        ?string $firstGroupLabel,
        ?string $firstNumeric,
        ?string $firstNumericLabel,
    ): array {
        $heroMetrics = [];
        if ($resource !== null) {
            $heroMetrics[] = [
                'source' => 'model',
                'resource' => $resource,
                'label' => "Total {$sourceLabel}",
            ];
        }

        $widgets = [
            [
                'type' => 'hero',
                'variant' => 'banner',
                'size' => 'xl',
                'align' => 'center',
                'eyebrow' => 'Executive Brief',
                'label' => "{$sourceLabel} Performance Report",
                'highlight' => $sourceLabel,
                'description' => "Curated summary of {$lowerSource} distribution, rankings, and totals.",
                'metrics' => $heroMetrics,
                'span' => 12,
                'surface' => 'transparent',
                'padding' => 'none',
            ],
            [
                'type' => 'note',
                'note_style' => 'callout',
                'eyebrow' => 'Key Takeaway',
                'label' => "About this {$sourceLabel} Brief",
                'body' => "Use this callout to highlight executive decisions, quarterly targets, or notable shifts in {$lowerSource}.",
                'border' => 'accent_left',
                'radius' => 'soft',
                'span' => 12,
            ],
        ];

        if ($firstGroup !== null) {
            $widgets[] = [
                'type' => 'section',
                'label' => 'Proportional Breakdown',
                'description' => "Distribution across {$firstGroupLabel} categories.",
            ];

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
                'palette' => 'emerald',
                'show_period' => false,
            ];

            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "Top {$firstGroupLabel} Groups",
                'span' => 6,
                'aggregate' => 'count',
                'chart' => 'horizontal_bar',
                'group_by' => $firstGroup,
                'limit' => 8,
                'surface' => 'transparent',
                'palette' => 'emerald',
                'show_period' => false,
            ];

            $summary = [
                'type' => 'table',
                'table_mode' => 'summary',
                'resource' => $resource,
                'label' => $firstNumeric !== null
                    ? "{$firstNumericLabel} Summary by {$firstGroupLabel}"
                    : "{$sourceLabel} Summary by {$firstGroupLabel}",
                'span' => 12,
                'aggregate' => $firstNumeric !== null ? 'sum' : 'count',
                'group_by' => $firstGroup,
                'show_total' => true,
            ];

            if ($firstNumeric !== null) {
                $summary['column'] = $firstNumeric;
            }

            $widgets[] = $summary;
        } else {
            $widgets[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => "Total {$sourceLabel}",
                'span' => 12,
                'aggregate' => 'count',
                'align' => 'center',
            ];
        }

        $widgets[] = [
            'type' => 'note',
            'note_style' => 'footer',
            'surface' => 'transparent',
            'label' => 'Methodology',
            'body' => "Figures reflect live {$lowerSource} records with active governance and access scopes applied.",
            'span' => 12,
        ];

        return $widgets;
    }

    /**
     * Full-page Activity & Pulse Monitor: split hero with highlights, 30-day daily line chart,
     * short-window sparkline KPIs, and recent records feed.
     *
     * @param  list<string>  $displayCols
     * @return list<array<string, mixed>>
     */
    protected static function buildPulseMonitor(
        ?string $resource,
        string $sourceLabel,
        string $lowerSource,
        ?string $firstDate,
        ?string $firstGroup,
        ?string $firstGroupLabel,
        array $displayCols,
    ): array {
        $heroMetrics = [];
        if ($resource !== null) {
            $heroMetrics[] = [
                'source' => 'model',
                'resource' => $resource,
                'label' => "Total {$sourceLabel}",
            ];
        }

        $widgets = [
            [
                'type' => 'hero',
                'variant' => 'split',
                'size' => 'lg',
                'eyebrow' => 'Live Pulse',
                'label' => "{$sourceLabel} Activity Monitor",
                'highlight' => 'Activity',
                'description' => "Track recent velocity, 7-day and 30-day changes, and incoming {$lowerSource}.",
                'metrics' => $heroMetrics,
                'cards' => [
                    [
                        'icon' => 'heroicon-m-bolt',
                        'title' => 'Rolling 30-Day Pulse',
                        'subtitle' => "Daily inflow of {$lowerSource} with period comparisons.",
                    ],
                    [
                        'icon' => 'heroicon-m-clock',
                        'title' => 'Use the Period Bar',
                        'subtitle' => 'Switch between 7d, 30d, 90d, and This Year above.',
                    ],
                ],
                'surface' => 'frosted',
                'radius' => 'soft',
                'span' => 12,
            ],
        ];

        if ($firstDate !== null) {
            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "Daily {$sourceLabel} (Last 30 Days)",
                'span' => 8,
                'aggregate' => 'count',
                'chart' => 'line',
                'group_by' => '@day',
                'date_column' => $firstDate,
                'range' => '30',
                'palette' => 'sunset',
                'radius' => 'soft',
            ];

            $widgets[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => 'Last 7 Days',
                'span' => 4,
                'aggregate' => 'count',
                'date_column' => $firstDate,
                'range' => '7',
                'border' => 'accent_left',
                'radius' => 'soft',
            ];

            $widgets[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => 'Last 30 Days',
                'span' => 4,
                'aggregate' => 'count',
                'date_column' => $firstDate,
                'range' => '30',
                'border' => 'accent_left',
                'radius' => 'soft',
            ];

            if ($firstGroup !== null) {
                $widgets[] = [
                    'type' => 'chart',
                    'resource' => $resource,
                    'label' => "Recent {$firstGroupLabel} Mix",
                    'span' => 8,
                    'aggregate' => 'count',
                    'chart' => 'bar',
                    'group_by' => $firstGroup,
                    'date_column' => $firstDate,
                    'range' => '30',
                    'limit' => 8,
                    'palette' => 'sunset',
                    'radius' => 'soft',
                ];
            }
        } elseif ($firstGroup !== null) {
            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "{$sourceLabel} by {$firstGroupLabel}",
                'span' => 12,
                'aggregate' => 'count',
                'chart' => 'bar',
                'group_by' => $firstGroup,
                'limit' => 10,
                'palette' => 'sunset',
                'radius' => 'soft',
            ];
        }

        if ($displayCols !== []) {
            $widgets[] = [
                'type' => 'table',
                'table_mode' => 'records',
                'resource' => $resource,
                'label' => "Recent {$sourceLabel}",
                'span' => 12,
                'columns' => $displayCols,
                'limit' => 10,
                'searchable' => true,
            ];
        }

        return $widgets;
    }

    /**
     * Reusable Section: 4 balanced accent-bordered KPI stat cards.
     *
     * @return list<array<string, mixed>>
     */
    protected static function buildKpiStrip(
        ?string $resource,
        string $sourceLabel,
        ?string $firstDate,
        ?string $firstGroup,
        ?string $firstGroupLabel,
        ?string $firstNumeric,
        ?string $firstNumericLabel,
    ): array {
        return [
            [
                'type' => 'section',
                'label' => "{$sourceLabel} Key Metrics",
                'description' => 'At-a-glance headline counters for quick monitoring.',
            ],
            ...static::buildKpiCards(
                $resource,
                $sourceLabel,
                $firstDate,
                $firstGroup,
                $firstGroupLabel,
                $firstNumeric,
                $firstNumericLabel,
            ),
        ];
    }

    /**
     * Builds up to 4 adaptive KPI stat cards whose grid spans always sum to 12.
     *
     * @return list<array<string, mixed>>
     */
    protected static function buildKpiCards(
        ?string $resource,
        string $sourceLabel,
        ?string $firstDate,
        ?string $firstGroup,
        ?string $firstGroupLabel,
        ?string $firstNumeric,
        ?string $firstNumericLabel,
    ): array {
        $cards = [
            [
                'type' => 'stat',
                'resource' => $resource,
                'label' => "Total {$sourceLabel}",
                'aggregate' => 'count',
                'color' => 'primary',
                'border' => 'accent_left',
                'radius' => 'soft',
            ],
        ];

        if ($firstDate !== null) {
            $cards[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => 'Last 30 Days',
                'aggregate' => 'count',
                'date_column' => $firstDate,
                'range' => '30',
                'color' => 'info',
                'border' => 'accent_left',
                'radius' => 'soft',
            ];
        }

        if ($firstNumeric !== null) {
            $cards[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => "Total {$firstNumericLabel}",
                'aggregate' => 'sum',
                'column' => $firstNumeric,
                'color' => 'success',
                'border' => 'accent_left',
                'radius' => 'soft',
            ];
        } elseif ($firstDate !== null) {
            $cards[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => 'Last 7 Days',
                'aggregate' => 'count',
                'date_column' => $firstDate,
                'range' => '7',
                'color' => 'success',
                'border' => 'accent_left',
                'radius' => 'soft',
            ];
        }

        if ($firstGroup !== null) {
            $cards[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => "Unique {$firstGroupLabel}",
                'aggregate' => 'count_distinct',
                'column' => $firstGroup,
                'color' => 'warning',
                'border' => 'accent_left',
                'radius' => 'soft',
                'show_period' => false,
            ];
        }

        $span = match (count($cards)) {
            1 => 12,
            2 => 6,
            3 => 4,
            default => 3,
        };

        return array_map(
            static fn (array $card): array => [...$card, 'span' => $span],
            array_slice($cards, 0, 4),
        );
    }

    /**
     * Reusable Section: Colorblind-safe Stacked Bar comparison (1st × 2nd group)
     * paired with a Horizontal Ranking Bar.
     *
     * @return list<array<string, mixed>>
     */
    protected static function buildComparisonMatrix(
        ?string $resource,
        string $sourceLabel,
        ?string $firstGroup,
        ?string $firstGroupLabel,
        ?string $secondGroup,
        ?string $secondGroupLabel,
    ): array {
        $widgets = [
            [
                'type' => 'section',
                'label' => "{$sourceLabel} Comparison Matrix",
                'description' => $secondGroup !== null
                    ? "Cross-category breakdown comparing {$firstGroupLabel} against {$secondGroupLabel}."
                    : "Side-by-side category ranking across {$sourceLabel}.",
            ],
        ];

        if ($firstGroup !== null && $secondGroup !== null) {
            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "{$firstGroupLabel} by {$secondGroupLabel}",
                'span' => 8,
                'aggregate' => 'count',
                'chart' => 'stacked_bar',
                'group_by' => $firstGroup,
                'stack_by' => $secondGroup,
                'limit' => 8,
                'palette' => 'okabe_ito',
                'radius' => 'soft',
            ];

            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "Top {$secondGroupLabel}",
                'span' => 4,
                'aggregate' => 'count',
                'chart' => 'horizontal_bar',
                'group_by' => $secondGroup,
                'limit' => 8,
                'palette' => 'okabe_ito',
                'radius' => 'soft',
            ];
        } elseif ($firstGroup !== null) {
            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "{$sourceLabel} by {$firstGroupLabel}",
                'span' => 6,
                'aggregate' => 'count',
                'chart' => 'bar',
                'group_by' => $firstGroup,
                'limit' => 8,
                'palette' => 'okabe_ito',
                'radius' => 'soft',
            ];

            $widgets[] = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => "{$firstGroupLabel} Ranking",
                'span' => 6,
                'aggregate' => 'count',
                'chart' => 'horizontal_bar',
                'group_by' => $firstGroup,
                'limit' => 8,
                'palette' => 'okabe_ito',
                'radius' => 'soft',
            ];
        } else {
            $widgets[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => "Total {$sourceLabel}",
                'span' => 12,
                'aggregate' => 'count',
            ];
        }

        return $widgets;
    }

    /**
     * Reusable Section: Numeric totals & averages analysis (Sum / Avg / Max KPIs + Bar + Summary Table).
     *
     * @return list<array<string, mixed>>
     */
    protected static function buildNumericBreakdown(
        ?string $resource,
        string $sourceLabel,
        ?string $firstDate,
        ?string $firstGroup,
        ?string $firstGroupLabel,
        ?string $firstNumeric,
        ?string $firstNumericLabel,
    ): array {
        $widgets = [
            [
                'type' => 'section',
                'label' => $firstNumeric !== null
                    ? "{$firstNumericLabel} Analysis"
                    : "{$sourceLabel} Totals Breakdown",
                'description' => $firstNumeric !== null
                    ? "Totals, averages, and peak values for {$firstNumericLabel}."
                    : "Summary totals and category breakdown for {$sourceLabel}.",
            ],
        ];

        if ($firstNumeric !== null) {
            $widgets[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => "Total {$firstNumericLabel}",
                'span' => 4,
                'aggregate' => 'sum',
                'column' => $firstNumeric,
                'color' => 'primary',
                'border' => 'accent_top',
            ];
            $widgets[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => "Average {$firstNumericLabel}",
                'span' => 4,
                'aggregate' => 'avg',
                'column' => $firstNumeric,
                'color' => 'info',
                'border' => 'accent_top',
            ];
            $widgets[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => "Highest {$firstNumericLabel}",
                'span' => 4,
                'aggregate' => 'max',
                'column' => $firstNumeric,
                'color' => 'success',
                'border' => 'accent_top',
            ];
        } else {
            $widgets[] = [
                'type' => 'stat',
                'resource' => $resource,
                'label' => "Total {$sourceLabel}",
                'span' => $firstDate !== null ? 6 : 12,
                'aggregate' => 'count',
                'color' => 'primary',
                'border' => 'accent_top',
            ];

            if ($firstDate !== null) {
                $widgets[] = [
                    'type' => 'stat',
                    'resource' => $resource,
                    'label' => 'This Year',
                    'span' => 6,
                    'aggregate' => 'count',
                    'date_column' => $firstDate,
                    'range' => 'this_year',
                    'color' => 'info',
                    'border' => 'accent_top',
                ];
            }
        }

        if ($firstGroup !== null) {
            $bar = [
                'type' => 'chart',
                'resource' => $resource,
                'label' => $firstNumeric !== null
                    ? "{$firstNumericLabel} by {$firstGroupLabel}"
                    : "{$sourceLabel} by {$firstGroupLabel}",
                'span' => 6,
                'aggregate' => $firstNumeric !== null ? 'sum' : 'count',
                'chart' => 'bar',
                'group_by' => $firstGroup,
                'limit' => 8,
                'palette' => 'emerald',
            ];

            $summary = [
                'type' => 'table',
                'table_mode' => 'summary',
                'resource' => $resource,
                'label' => "{$firstGroupLabel} Totals",
                'span' => 6,
                'aggregate' => $firstNumeric !== null ? 'sum' : 'count',
                'group_by' => $firstGroup,
                'show_total' => true,
            ];

            if ($firstNumeric !== null) {
                $bar['column'] = $firstNumeric;
                $summary['column'] = $firstNumeric;
            }

            $widgets[] = $bar;
            $widgets[] = $summary;
        }

        return $widgets;
    }

    /**
     * Rebinds an existing list of tab/template widgets to a new data source while preserving
     * every visual Design Studio setting and safely remapping incompatible columns via InsightQuery.
     *
     * @param  list<array<string, mixed>>  $widgets
     * @return list<array<string, mixed>>
     */
    public static function rebindWidgets(
        array $widgets,
        string $targetResource,
        ?InsightQuery $targetInsights,
        string $targetLabel,
        ?string $onlyFromResource = null,
        ?string $previousSourceLabel = null,
        bool $updateTitles = true,
    ): array {
        $groups = $targetInsights?->options('group', includeRelated: false) ?? [];
        $dates = $targetInsights?->options('date', includeRelated: false) ?? [];
        $numerics = $targetInsights?->options('numeric', includeRelated: false) ?? [];
        $distincts = $targetInsights?->options('distinct', includeRelated: false) ?? [];
        $displays = $targetInsights?->options('display', includeRelated: false) ?? [];
        $relatedCounts = $targetInsights?->options('related_count', includeRelated: false) ?? [];
        $defaultDisplay = $targetInsights?->defaultDisplayColumns(4) ?? [];

        $groupKeys = array_keys($groups);
        $firstGroup = $groupKeys[0] ?? null;
        $secondGroup = $groupKeys[1] ?? null;
        $firstDate = array_key_first($dates);
        $firstNumeric = array_key_first($numerics);
        $firstDistinct = array_key_first($distincts);
        $firstRelatedCount = array_key_first($relatedCounts);

        $shouldRewriteTitles = $updateTitles
            && is_string($previousSourceLabel)
            && trim($previousSourceLabel) !== ''
            && strcasecmp(trim($previousSourceLabel), trim($targetLabel)) !== 0;

        $rebound = [];

        foreach ($widgets as $item) {
            if (! is_array($item)) {
                continue;
            }

            $type = $item['type'] ?? null;

            if ($type === 'widget') {
                $rebound[] = $item;

                continue;
            }

            if ($type === 'section' || $type === 'note') {
                if ($shouldRewriteTitles && $onlyFromResource === null) {
                    if (is_string($item['label'] ?? null)) {
                        $item['label'] = static::replaceSourceLabel($item['label'], $previousSourceLabel, $targetLabel);
                    }
                    if (is_string($item['description'] ?? null)) {
                        $item['description'] = static::replaceSourceLabel($item['description'], $previousSourceLabel, $targetLabel);
                    }
                    if (is_string($item['body'] ?? null)) {
                        $item['body'] = static::replaceSourceLabel($item['body'], $previousSourceLabel, $targetLabel);
                    }
                }

                $rebound[] = $item;

                continue;
            }

            if ($type === 'hero') {
                $touchedHero = false;

                if (is_array($item['metrics'] ?? null)) {
                    foreach ($item['metrics'] as $mIdx => $metric) {
                        if (! is_array($metric) || ($metric['source'] ?? null) !== 'model') {
                            continue;
                        }

                        $metricResource = is_string($metric['resource'] ?? null) ? $metric['resource'] : null;
                        if ($onlyFromResource !== null && $metricResource !== $onlyFromResource) {
                            continue;
                        }

                        $item['metrics'][$mIdx]['resource'] = $targetResource;
                        $touchedHero = true;

                        if ($shouldRewriteTitles && is_string($metric['label'] ?? null)) {
                            $item['metrics'][$mIdx]['label'] = static::replaceSourceLabel($metric['label'], $previousSourceLabel, $targetLabel);
                        }
                    }
                }

                if ($shouldRewriteTitles && ($onlyFromResource === null || $touchedHero)) {
                    foreach (['label', 'highlight', 'description'] as $field) {
                        if (is_string($item[$field] ?? null)) {
                            $item[$field] = static::replaceSourceLabel($item[$field], $previousSourceLabel, $targetLabel);
                        }
                    }
                }

                $rebound[] = $item;

                continue;
            }

            if (! in_array($type, ['stat', 'chart', 'table'], true)) {
                $rebound[] = $item;

                continue;
            }

            $oldResource = is_string($item['resource'] ?? null) ? $item['resource'] : null;

            if ($onlyFromResource !== null && $oldResource !== $onlyFromResource) {
                $rebound[] = $item;

                continue;
            }

            $switchingResource = $oldResource !== $targetResource;
            $item['resource'] = $targetResource;

            if ($switchingResource) {
                unset($item['filters']);
            }

            // 1. Validate / remap date_column
            if (filled($item['date_column'] ?? null)) {
                $dateCol = (string) $item['date_column'];
                if (! array_key_exists($dateCol, $dates)) {
                    if ($firstDate !== null) {
                        $item['date_column'] = $firstDate;
                    } else {
                        unset($item['date_column'], $item['range']);
                    }
                }
            }

            // 2. Records table columns & sort
            $isRecordsTable = $type === 'table'
                && (($item['table_mode'] ?? null) === 'records'
                    || (filled($item['columns'] ?? null) && blank($item['group_by'] ?? null)));

            if ($isRecordsTable) {
                $validCols = array_values(array_filter(
                    is_array($item['columns'] ?? null) ? $item['columns'] : [],
                    static fn (mixed $col): bool => is_string($col) && array_key_exists($col, $displays),
                ));

                $item['columns'] = $validCols !== [] ? $validCols : $defaultDisplay;

                if (filled($item['sort_by'] ?? null) && ! array_key_exists((string) $item['sort_by'], $displays)) {
                    unset($item['sort_by'], $item['sort_direction']);
                }
            } else {
                // 3. Validate / remap group_by & stack_by for charts and summary tables
                if ($type === 'chart' || ($type === 'table' && ! $isRecordsTable)) {
                    $groupBy = (string) ($item['group_by'] ?? '');

                    if (str_starts_with($groupBy, '@')) {
                        if (blank($item['date_column'] ?? null)) {
                            if ($firstDate !== null) {
                                $item['date_column'] = $firstDate;
                            } elseif ($firstGroup !== null) {
                                $item['group_by'] = $firstGroup;
                            }
                        }
                    } elseif ($groupBy === '' || ! array_key_exists($groupBy, $groups)) {
                        if ($firstGroup !== null) {
                            $item['group_by'] = $firstGroup;
                        } elseif ($firstDate !== null) {
                            $item['group_by'] = '@month';
                            $item['date_column'] = $firstDate;
                        }
                    }

                    if ($type === 'chart' && ($item['chart'] ?? null) === 'stacked_bar') {
                        $stackBy = (string) ($item['stack_by'] ?? '');
                        $resolvedGroup = (string) ($item['group_by'] ?? '');
                        $validStack = $stackBy !== '' && array_key_exists($stackBy, $groups) && $stackBy !== $resolvedGroup;

                        if (! $validStack) {
                            $candidateStack = null;
                            foreach ($groupKeys as $gk) {
                                if ($gk !== $resolvedGroup) {
                                    $candidateStack = $gk;
                                    break;
                                }
                            }

                            if ($candidateStack !== null) {
                                $item['stack_by'] = $candidateStack;
                            } else {
                                $item['chart'] = 'bar';
                                unset($item['stack_by']);
                            }
                        }
                    }
                }

                // 4. Validate / remap aggregate + column
                $aggregate = (string) ($item['aggregate'] ?? 'count');
                $col = (string) ($item['column'] ?? '');

                if (in_array($aggregate, ['sum', 'avg', 'min', 'max'], true)) {
                    if ($col === '' || ! array_key_exists($col, $numerics)) {
                        if ($firstNumeric !== null) {
                            $item['column'] = $firstNumeric;
                        } else {
                            $item['aggregate'] = 'count';
                            unset($item['column'], $item['format']);
                        }
                    }
                } elseif ($aggregate === 'count_distinct') {
                    if ($col === '' || ! array_key_exists($col, $distincts)) {
                        $fallbackDistinct = $firstGroup ?? $firstDistinct;
                        if ($fallbackDistinct !== null) {
                            $item['column'] = $fallbackDistinct;
                        } else {
                            $item['aggregate'] = 'count';
                            unset($item['column']);
                        }
                    }
                } elseif ($aggregate === 'related_count') {
                    if ($col === '' || ! array_key_exists($col, $relatedCounts)) {
                        if ($firstRelatedCount !== null) {
                            $item['column'] = $firstRelatedCount;
                        } else {
                            $item['aggregate'] = 'count';
                            unset($item['column']);
                        }
                    }
                }
            }

            if ($shouldRewriteTitles) {
                if (is_string($item['label'] ?? null)) {
                    $item['label'] = static::replaceSourceLabel($item['label'], $previousSourceLabel, $targetLabel);
                }
                if (is_string($item['description'] ?? null)) {
                    $item['description'] = static::replaceSourceLabel($item['description'], $previousSourceLabel, $targetLabel);
                }
            }

            $rebound[] = $item;
        }

        return $rebound;
    }

    /**
     * Replaces references to a previous dataset label with the new dataset label while preserving casing.
     */
    protected static function replaceSourceLabel(string $text, string $previousLabel, string $targetLabel): string
    {
        $prev = trim($previousLabel);
        $next = trim($targetLabel);

        if ($prev === '' || $next === '' || $text === '') {
            return $text;
        }

        $replaced = str_replace($prev, $next, $text);

        $lowerPrev = Str::lower($prev);
        $lowerNext = Str::lower($next);

        if ($lowerPrev !== $prev) {
            $replaced = str_replace($lowerPrev, $lowerNext, $replaced);
        }

        return $replaced;
    }
}
