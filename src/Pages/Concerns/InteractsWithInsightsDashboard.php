<?php

namespace CarlJanzell\FilamentInsights\Pages\Concerns;

use CarlJanzell\FilamentInsights\FilamentInsightsPlugin;
use CarlJanzell\FilamentInsights\Models\InsightDashboard;
use CarlJanzell\FilamentInsights\Support\InsightQuery;
use CarlJanzell\FilamentInsights\Support\InsightTemplate;
use CarlJanzell\FilamentInsights\Widgets\InsightBreakdown;
use CarlJanzell\FilamentInsights\Widgets\InsightChart;
use CarlJanzell\FilamentInsights\Widgets\InsightHero;
use CarlJanzell\FilamentInsights\Widgets\InsightNote;
use CarlJanzell\FilamentInsights\Widgets\InsightStat;
use CarlJanzell\FilamentInsights\Widgets\InsightTable;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait InteractsWithInsightsDashboard
{
    public const DEFAULT_TAB_ID = 'overview';

    public const DEFAULT_TAB_LABEL = 'Overview';

    public const SPANS = [
        3 => '¼',
        4 => '⅓',
        6 => '½',
        8 => '⅔',
        12 => 'Full',
    ];

    /** Chart visualization styles offered in the 3×3 square tile picker. */
    public const CHART_STYLES = [
        'bar' => 'Bar',
        'horizontal_bar' => 'Horizontal',
        'stacked_bar' => 'Stacked',
        'line' => 'Line',
        'area' => 'Area',
        'doughnut' => 'Donut',
        'pie' => 'Pie',
        'distribution' => 'Distribution',
        'cards' => 'Metric Cards',
    ];

    /** Card background surface opacity presets (text and charts stay 100% sharp). */
    public const SURFACES = [
        'solid' => 'Solid',
        'translucent' => 'Translucent',
        'frosted' => 'Subtle',
        'transparent' => 'Transparent',
    ];

    /** Outer padding presets applied to the widget wrapper itself (never alters inner data spacing). */
    public const PADDINGS = [
        'none' => 'None',
        'compact' => 'Compact',
        'default' => 'Default',
        'spacious' => 'Spacious',
    ];

    /** Vertical-only padding presets (top & bottom spacing only) for sections and widgets. */
    public const VPADDINGS = [
        'none' => 'None',
        'compact' => 'Compact',
        'default' => 'Default',
        'spacious' => 'Spacious',
        'xl' => 'Extra',
    ];

    /** Optional horizontal divider line placement for section headings. */
    public const SECTION_DIVIDERS = [
        'none' => 'None',
        'top' => 'Top',
        'bottom' => 'Bottom',
        'both' => 'Top & Bottom',
    ];

    /** Optional thickness / boldness presets for section horizontal divider lines. */
    public const SECTION_DIVIDER_WEIGHTS = [
        'thin' => 'Thin',
        'medium' => 'Medium',
        'bold' => 'Bold',
        'heavy' => 'Heavy',
    ];

    /** Widget height presets for charts and tables. */
    public const HEIGHTS = [
        'compact' => 'Compact',
        'default' => 'Default',
        'tall' => 'Tall',
    ];

    /** Card border / chrome presets decoupled from background surface. */
    public const BORDERS = [
        'default' => 'Default',
        'none' => 'Borderless',
        'accent_left' => 'Accent Left',
        'accent_top' => 'Accent Top',
    ];

    /** Card corner radius presets. */
    public const RADII = [
        'sharp' => 'Sharp',
        'default' => 'Rounded',
        'soft' => 'Soft',
    ];

    /** Horizontal alignment presets for widgets and section headings. */
    public const ALIGNS = [
        'left' => 'Left',
        'center' => 'Center',
        'right' => 'Right',
    ];

    /** Vertical alignment presets for widgets inside a grid row. */
    public const VALIGNS = [
        'top' => 'Top',
        'center' => 'Middle',
        'bottom' => 'Bottom',
    ];

    /** Global date filter bar options available at the top of a tab. */
    public const GLOBAL_PERIODS = [
        '' => 'Default',
        'all' => 'All time',
        '7' => '7d',
        '30' => '30d',
        '90' => '90d',
        'this_year' => 'This year',
    ];

    /** Guardrails on imported JSON payload size to prevent accidental or abusive bloat. */
    public const MAX_IMPORT_TABS = 25;

    public const MAX_IMPORT_WIDGETS_PER_TAB = 100;

    /** @var list<string> */
    protected const WIDGET_TYPES = ['section', 'stat', 'chart', 'table', 'hero', 'note', 'widget'];

    /**
     * Columns this page never offers, e.g. personal fields that shouldn't be charted.
     *
     * @var list<string>
     */
    protected static array $excludedColumns = [];

    /** @var array{explicit: bool, tab_surface: string, tabs: list<array{id: string, label: string, icon: ?string, description: string, show_date_filter: bool, widgets: list<array<string, mixed>>}>}|null */
    protected ?array $cachedDocument = null;

    /** @var list<array<string, mixed>>|null */
    protected ?array $cachedWidgets = null;

    /** @var array<int, list<array{id: string, label: string, icon: ?string, description: string, show_date_filter: bool, widget_count: int}>> */
    protected array $cachedVisibleTabs = [];

    /** @var array<string, InsightQuery> */
    protected array $insightQueryCache = [];

    /** Active virtual sub-page tab slug, synced with `?tab=<slug>` in the URL. */
    #[Url(as: 'tab')]
    public ?string $activeTab = null;

    /** Optional global period override for the active tab, synced with `?period=<range>` in the URL. */
    #[Url(as: 'period')]
    public ?string $activePeriod = null;

    /** When true, managers see the dashboard exactly as viewers do (no toolbars or drag handles). */
    public bool $previewing = false;

    /**
     * Override to restrict specific dashboard tabs for viewers/preview (e.g., role-gated tabs).
     * Managers outside Preview always see all tabs so they can edit and manage them.
     *
     * @param  array<string, mixed>  $tab
     */
    public static function canViewTab(string $tabId, array $tab = []): bool
    {
        return true;
    }

    /**
     * Storage key in `insight_dashboards`. Override to share one dashboard across panels.
     */
    public static function getDashboardKey(): string
    {
        return static::class;
    }

    /**
     * Override when exclusions depend on the viewer. A saved widget that reads an
     * excluded column is skipped rather than shown.
     *
     * @return list<string>
     */
    public static function getExcludedColumns(): array
    {
        return static::$excludedColumns;
    }

    /**
     * Per-resource column exclusions (supports base columns, `relation.column`, and `relation.*`).
     *
     * @param  class-string  $resource
     * @return list<string>
     */
    public static function getExcludedColumnsForResource(string $resource): array
    {
        return static::getExcludedColumns();
    }

    /**
     * Data sources offered to widget builders. May be flat `[Resource::class => 'Label']`
     * or grouped `['Group Name' => [Resource::class => 'Label']]`.
     *
     * @return array<string, array<string, string>|string>
     */
    abstract public static function getDataSources(): array;

    /**
     * Flat map of allowed resource classes => display labels.
     *
     * @return array<string, string>
     */
    public static function getFlatDataSources(): array
    {
        $flat = [];

        foreach (static::getDataSources() as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $resourceClass => $label) {
                    if (is_string($resourceClass) && is_string($label)) {
                        $flat[$resourceClass] = $label;
                    }
                }
            } elseif (is_string($key) && is_string($value)) {
                $flat[$key] = $value;
            }
        }

        return $flat;
    }

    public static function isMultiResource(): bool
    {
        return count(static::getFlatDataSources()) > 1;
    }

    public static function defaultWidgetResource(): ?string
    {
        $flat = static::getFlatDataSources();

        return array_key_first($flat);
    }

    public static function resolveWidgetResource(?string $resource): ?string
    {
        $flat = static::getFlatDataSources();

        if (is_string($resource) && $resource !== '' && array_key_exists($resource, $flat)) {
            return $resource;
        }

        if (! static::isMultiResource()) {
            return static::defaultWidgetResource();
        }

        return null;
    }

    protected function resolveFormResource(?string $resource): ?string
    {
        return static::resolveWidgetResource($resource) ?? static::defaultWidgetResource();
    }

    protected function insightQueryFor(?string $resource): ?InsightQuery
    {
        $resolved = $this->resolveFormResource($resource);

        if ($resolved === null || ! class_exists($resolved)) {
            return null;
        }

        return $this->insightQueryCache[$resolved] ??= new InsightQuery(
            $resolved,
            static::getExcludedColumnsForResource($resolved),
        );
    }

    /**
     * Loads and normalizes the dashboard storage document (supports both legacy flat widget lists
     * and the v2 virtual sub-page envelope `{ version: 2, tab_surface?: string, tabs: [...] }`).
     *
     * @return array{explicit: bool, tab_surface: string, tabs: list<array{id: string, label: string, icon: ?string, description: string, widgets: list<array<string, mixed>>}>}
     */
    protected function dashboardDocument(): array
    {
        if ($this->cachedDocument !== null) {
            return $this->cachedDocument;
        }

        $raw = InsightDashboard::query()
            ->where('key', static::getDashboardKey())
            ->value('widgets');

        if (is_array($raw) && isset($raw['tabs']) && is_array($raw['tabs'])) {
            $tabs = [];
            $seenIds = [];

            foreach ($raw['tabs'] as $index => $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $label = trim((string) ($entry['label'] ?? ''));
                if ($label === '') {
                    $label = $index === 0 ? self::DEFAULT_TAB_LABEL : 'Tab '.($index + 1);
                }

                $rawId = trim((string) ($entry['id'] ?? ''));
                $id = $rawId !== '' ? Str::slug($rawId) : Str::slug($label);
                if ($id === '') {
                    $id = $index === 0 ? self::DEFAULT_TAB_ID : 'tab-'.($index + 1);
                }

                $baseId = $id;
                $suffix = 2;
                while (isset($seenIds[$id])) {
                    $id = $baseId.'-'.$suffix;
                    $suffix++;
                }
                $seenIds[$id] = true;

                $icon = is_string($entry['icon'] ?? null) && array_key_exists($entry['icon'], InsightStat::ICONS)
                    ? $entry['icon']
                    : null;

                $widgets = is_array($entry['widgets'] ?? null)
                    ? array_values(array_filter($entry['widgets'], 'is_array'))
                    : [];

                $tabs[] = [
                    'id' => $id,
                    'label' => $label,
                    'icon' => $icon,
                    'description' => trim((string) ($entry['description'] ?? '')),
                    'show_date_filter' => (bool) ($entry['show_date_filter'] ?? false),
                    'widgets' => $widgets,
                ];
            }

            if ($tabs === []) {
                $tabs[] = [
                    'id' => self::DEFAULT_TAB_ID,
                    'label' => self::DEFAULT_TAB_LABEL,
                    'icon' => null,
                    'description' => '',
                    'show_date_filter' => false,
                    'widgets' => [],
                ];
            }

            $tabSurface = is_string($raw['tab_surface'] ?? null) && array_key_exists($raw['tab_surface'], self::SURFACES)
                ? $raw['tab_surface']
                : 'frosted';

            return $this->cachedDocument = [
                'explicit' => true,
                'tab_surface' => $tabSurface,
                'tabs' => $tabs,
            ];
        }

        $legacyWidgets = is_array($raw)
            ? array_values(array_filter($raw, 'is_array'))
            : [];

        return $this->cachedDocument = [
            'explicit' => false,
            'tab_surface' => 'frosted',
            'tabs' => [
                [
                    'id' => self::DEFAULT_TAB_ID,
                    'label' => self::DEFAULT_TAB_LABEL,
                    'icon' => null,
                    'description' => '',
                    'show_date_filter' => false,
                    'widgets' => $legacyWidgets,
                ],
            ],
        ];
    }

    public function dashboardTabSurface(): string
    {
        return $this->dashboardDocument()['tab_surface'];
    }

    /**
     * All configured virtual sub-page tabs with lightweight metadata (never executes widget queries).
     *
     * @return list<array{id: string, label: string, icon: ?string, description: string, show_date_filter: bool, widget_count: int}>
     */
    public function dashboardTabs(): array
    {
        return array_map(
            static function (array $tab): array {
                $widgetCount = count(array_filter(
                    $tab['widgets'],
                    static fn (array $item): bool => ($item['type'] ?? null) !== 'section',
                ));

                return [
                    'id' => $tab['id'],
                    'label' => $tab['label'],
                    'icon' => $tab['icon'],
                    'description' => $tab['description'],
                    'show_date_filter' => (bool) ($tab['show_date_filter'] ?? false),
                    'widget_count' => $widgetCount,
                ];
            },
            $this->dashboardDocument()['tabs'],
        );
    }

    /**
     * Tabs visible to the current viewer. Managers (outside Preview) see every tab including drafts;
     * viewers and Preview mode only see tabs permitted by `canViewTab()` that contain at least one visible widget (pure in-memory check, 0 SQL).
     *
     * @return list<array{id: string, label: string, icon: ?string, description: string, show_date_filter: bool, widget_count: int}>
     */
    public function visibleDashboardTabs(): array
    {
        $manageable = FilamentInsightsPlugin::get()->isManageable() && ! $this->previewing;
        $cacheKey = (int) $manageable;

        if (isset($this->cachedVisibleTabs[$cacheKey])) {
            return $this->cachedVisibleTabs[$cacheKey];
        }

        $doc = $this->dashboardDocument();

        if ($manageable) {
            return $this->cachedVisibleTabs[$cacheKey] = $this->dashboardTabs();
        }

        $visible = [];

        foreach ($doc['tabs'] as $tab) {
            if (! static::canViewTab($tab['id'], $tab)) {
                continue;
            }

            if (! $this->tabHasVisibleWidgets($tab['widgets'])) {
                continue;
            }

            $visible[] = [
                'id' => $tab['id'],
                'label' => $tab['label'],
                'icon' => $tab['icon'],
                'description' => $tab['description'],
                'show_date_filter' => (bool) ($tab['show_date_filter'] ?? false),
                'widget_count' => count(array_filter(
                    $tab['widgets'],
                    static fn (array $item): bool => ($item['type'] ?? null) !== 'section',
                )),
            ];
        }

        if ($visible === []) {
            foreach ($doc['tabs'] as $tab) {
                if (static::canViewTab($tab['id'], $tab)) {
                    return $this->cachedVisibleTabs[$cacheKey] = [[
                        'id' => $tab['id'],
                        'label' => $tab['label'],
                        'icon' => $tab['icon'],
                        'description' => $tab['description'],
                        'show_date_filter' => (bool) ($tab['show_date_filter'] ?? false),
                        'widget_count' => 0,
                    ]];
                }
            }

            return $this->cachedVisibleTabs[$cacheKey] = [];
        }

        return $this->cachedVisibleTabs[$cacheKey] = $visible;
    }

    /**
     * Pure in-memory visibility check for a tab's widgets (never queries database records).
     *
     * @param  list<array<string, mixed>>  $widgets
     */
    protected function tabHasVisibleWidgets(array $widgets): bool
    {
        $custom = FilamentInsightsPlugin::get()->getWidgets();

        foreach ($widgets as $widget) {
            $type = $widget['type'] ?? null;

            if ($type === 'section') {
                continue;
            }

            if (in_array($type, ['hero', 'note'], true)) {
                return true;
            }

            if ($type === 'widget') {
                if (in_array($widget['widget'] ?? null, $custom, true) && $widget['widget']::canView()) {
                    return true;
                }

                continue;
            }

            if (in_array($type, ['stat', 'chart', 'table'], true)) {
                $resource = static::resolveWidgetResource(is_string($widget['resource'] ?? null) ? $widget['resource'] : null);

                if ($resource === null || ! class_exists($resource)) {
                    continue;
                }

                $excluded = static::getExcludedColumnsForResource($resource);
                if ($excluded !== [] && $this->insightQueryFor($resource)?->excludesWidget($widget)) {
                    continue;
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Resolves the currently active tab ID against visible tabs, falling back safely to the first tab.
     */
    public function resolveActiveTabId(): string
    {
        $visible = $this->visibleDashboardTabs();
        $visibleIds = array_column($visible, 'id');

        if (is_string($this->activeTab) && $this->activeTab !== '' && in_array($this->activeTab, $visibleIds, true)) {
            return $this->activeTab;
        }

        return $visibleIds[0] ?? self::DEFAULT_TAB_ID;
    }

    /**
     * @return array{id: string, label: string, icon: ?string, description: string, show_date_filter: bool, widget_count: int}
     */
    public function activeDashboardTab(): array
    {
        $activeId = $this->resolveActiveTabId();

        foreach ($this->visibleDashboardTabs() as $tab) {
            if ($tab['id'] === $activeId) {
                return $tab;
            }
        }

        return [
            'id' => self::DEFAULT_TAB_ID,
            'label' => self::DEFAULT_TAB_LABEL,
            'icon' => null,
            'description' => '',
            'show_date_filter' => false,
            'widget_count' => 0,
        ];
    }

    public function resolveActivePeriod(): string
    {
        $raw = (string) ($this->activePeriod ?? '');

        return array_key_exists($raw, self::GLOBAL_PERIODS) ? $raw : '';
    }

    /**
     * Apply or clear the ephemeral global date-range override on the active tab (zero DB writes).
     */
    public function selectPeriod(?string $period): void
    {
        $clean = (string) ($period ?? '');
        $this->activePeriod = ($clean !== '' && array_key_exists($clean, self::GLOBAL_PERIODS)) ? $clean : null;
    }

    public function hasExplicitTabs(): bool
    {
        return $this->dashboardDocument()['explicit'];
    }

    public function hasAnyDashboardWidgets(): bool
    {
        foreach ($this->dashboardDocument()['tabs'] as $tab) {
            if ($tab['widgets'] !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Switch to another virtual sub-page tab (only the newly active tab will mount & query widgets).
     */
    public function selectTab(string $tabId): void
    {
        $visibleIds = array_column($this->visibleDashboardTabs(), 'id');

        if (! in_array($tabId, $visibleIds, true)) {
            return;
        }

        $this->activeTab = $tabId;
        $this->cachedWidgets = null;
    }

    /**
     * Widgets belonging strictly to the currently active virtual sub-page tab.
     *
     * @return list<array<string, mixed>>
     */
    public function dashboardWidgets(): array
    {
        if ($this->cachedWidgets !== null) {
            return $this->cachedWidgets;
        }

        $visible = $this->visibleDashboardTabs();
        if ($visible === []) {
            return $this->cachedWidgets = [];
        }

        $activeId = $this->resolveActiveTabId();

        foreach ($this->dashboardDocument()['tabs'] as $tab) {
            if ($tab['id'] === $activeId) {
                return $this->cachedWidgets = $tab['widgets'];
            }
        }

        return $this->cachedWidgets = [];
    }

    /**
     * Shares one blade view across Filament v3–v5 (v3 declares `$view` static, v4 and v5 don't).
     */
    public function getView(): string
    {
        return 'filament-insights::page';
    }

    /**
     * What the view mounts, one entry per widget or section the viewer may see.
     *
     * @return list<array<string, mixed>>
     */
    public function getDashboardMounts(): array
    {
        $plugin = FilamentInsightsPlugin::get();
        $custom = $plugin->getWidgets();
        $manageable = $plugin->isManageable() && ! $this->previewing;
        $flatSources = static::getFlatDataSources();
        $multiResource = static::isMultiResource();
        $keys = static::widgetKeys($this->dashboardWidgets());
        $activeTabMeta = $this->activeDashboardTab();
        $globalPeriod = ($activeTabMeta['show_date_filter'] ?? false) ? $this->resolveActivePeriod() : '';

        $mounts = collect($this->dashboardWidgets())
            ->map(function (array $widget, int $index) use ($custom, $flatSources, $multiResource, $keys, $globalPeriod): ?array {
                $type = $widget['type'] ?? null;

                $color = is_string($widget['color'] ?? null) && array_key_exists($widget['color'], InsightStat::COLORS)
                    ? $widget['color']
                    : null;

                if ($type === 'section') {
                    $icon = is_string($widget['icon'] ?? null) && array_key_exists($widget['icon'], InsightStat::ICONS)
                        ? $widget['icon']
                        : null;
                    $sectionAlign = is_string($widget['align'] ?? null)
                        && $widget['align'] !== 'left'
                        && array_key_exists($widget['align'], self::ALIGNS)
                        ? $widget['align']
                        : null;
                    $sectionVpadding = is_string($widget['vpadding'] ?? null)
                        && $widget['vpadding'] !== 'default'
                        && array_key_exists($widget['vpadding'], self::VPADDINGS)
                        ? $widget['vpadding']
                        : null;
                    $sectionDivider = is_string($widget['divider'] ?? null)
                        && $widget['divider'] !== 'none'
                        && array_key_exists($widget['divider'], self::SECTION_DIVIDERS)
                        ? $widget['divider']
                        : null;
                    $sectionDividerWeight = $sectionDivider !== null
                        && is_string($widget['divider_weight'] ?? null)
                        && $widget['divider_weight'] !== 'thin'
                        && array_key_exists($widget['divider_weight'], self::SECTION_DIVIDER_WEIGHTS)
                        ? $widget['divider_weight']
                        : null;

                    return [
                        'type' => 'section',
                        'class' => null,
                        'props' => [],
                        'key' => $keys[$index],
                        'span' => 12,
                        'label' => (string) ($widget['label'] ?? ''),
                        'description' => trim((string) ($widget['description'] ?? '')),
                        'icon' => $icon,
                        'color' => $color,
                        'align' => $sectionAlign,
                        'vpadding' => $sectionVpadding,
                        'divider' => $sectionDivider,
                        'divider_weight' => $sectionDividerWeight,
                        'collapsible' => (bool) ($widget['collapsible'] ?? false),
                        'collapsed' => (bool) ($widget['collapsible'] ?? false) && (bool) ($widget['collapsed'] ?? false),
                    ];
                }

                $widgetResource = null;
                if (in_array($type, ['stat', 'chart', 'table'], true)) {
                    $widgetResource = static::resolveWidgetResource(is_string($widget['resource'] ?? null) ? $widget['resource'] : null);

                    if ($widgetResource === null || ! class_exists($widgetResource)) {
                        return null;
                    }

                    $excluded = static::getExcludedColumnsForResource($widgetResource);
                    if ($excluded !== [] && $this->insightQueryFor($widgetResource)?->excludesWidget($widget)) {
                        return null;
                    }
                }

                $class = match ($type) {
                    'stat' => InsightStat::class,
                    'chart' => in_array($widget['chart'] ?? 'bar', ['distribution', 'cards'], true)
                        ? InsightBreakdown::class
                        : InsightChart::class,
                    'table' => InsightTable::class,
                    'hero' => InsightHero::class,
                    'note' => InsightNote::class,
                    'widget' => in_array($widget['widget'] ?? null, $custom, true) && $widget['widget']::canView() ? $widget['widget'] : null,
                    default => null,
                };

                $surface = is_string($widget['surface'] ?? null)
                    && $widget['surface'] !== 'solid'
                    && array_key_exists($widget['surface'], self::SURFACES)
                    ? $widget['surface']
                    : null;

                $padding = is_string($widget['padding'] ?? null)
                    && $widget['padding'] !== 'default'
                    && array_key_exists($widget['padding'], self::PADDINGS)
                    ? $widget['padding']
                    : null;

                $vpadding = is_string($widget['vpadding'] ?? null)
                    && $widget['vpadding'] !== 'default'
                    && array_key_exists($widget['vpadding'], self::VPADDINGS)
                    ? $widget['vpadding']
                    : null;

                $height = is_string($widget['height'] ?? null)
                    && $widget['height'] !== 'default'
                    && array_key_exists($widget['height'], self::HEIGHTS)
                    ? $widget['height']
                    : null;

                $border = is_string($widget['border'] ?? null)
                    && $widget['border'] !== 'default'
                    && array_key_exists($widget['border'], self::BORDERS)
                    ? $widget['border']
                    : null;

                $radius = is_string($widget['radius'] ?? null)
                    && $widget['radius'] !== 'default'
                    && array_key_exists($widget['radius'], self::RADII)
                    ? $widget['radius']
                    : null;

                $align = is_string($widget['align'] ?? null)
                    && $widget['align'] !== 'left'
                    && array_key_exists($widget['align'], self::ALIGNS)
                    ? $widget['align']
                    : null;

                $valign = is_string($widget['valign'] ?? null)
                    && $widget['valign'] !== 'top'
                    && array_key_exists($widget['valign'], self::VALIGNS)
                    ? $widget['valign']
                    : null;

                $effectiveWidget = $widget;
                if ($globalPeriod !== '' && in_array($type, ['stat', 'chart', 'table'], true)) {
                    if ($globalPeriod === 'all') {
                        unset($effectiveWidget['range']);
                    } else {
                        if (blank($effectiveWidget['date_column'] ?? null) && $widgetResource !== null) {
                            $dates = $this->insightQueryFor($widgetResource)?->options('date', includeRelated: false) ?? [];
                            $firstDateCol = array_key_first($dates);
                            if (is_string($firstDateCol) && $firstDateCol !== '') {
                                $effectiveWidget['date_column'] = $firstDateCol;
                            }
                        }

                        if (filled($effectiveWidget['date_column'] ?? null)) {
                            $effectiveWidget['range'] = $globalPeriod;
                        }
                    }
                }

                return $class === null ? null : [
                    'type' => (string) $type,
                    'class' => $class,
                    'props' => [
                        ...$class::getDefaultProperties(),
                        ...match (true) {
                            $type === 'widget' => [],
                            in_array($type, ['hero', 'note'], true) => ['config' => $effectiveWidget],
                            default => ['config' => $effectiveWidget, 'resource' => $widgetResource],
                        },
                    ],
                    'key' => $keys[$index],
                    'span' => (int) ($widget['span'] ?? 6),
                    'label' => (string) ($widget['label'] ?? ''),
                    'color' => $color,
                    'surface' => $surface,
                    'padding' => $padding,
                    'vpadding' => $vpadding,
                    'height' => $height,
                    'border' => $border,
                    'radius' => $radius,
                    'align' => $align,
                    'valign' => $valign,
                    'source_label' => ($multiResource && $widgetResource !== null) ? ($flatSources[$widgetResource] ?? null) : null,
                ];
            })
            ->filter()
            ->values()
            ->all();

        if ($manageable) {
            return $mounts;
        }

        // Hide empty sections from non-manager viewers (e.g., when all child widgets are excluded/hidden).
        $filtered = [];

        foreach ($mounts as $i => $mount) {
            if ($mount['type'] === 'section') {
                $next = $mounts[$i + 1] ?? null;

                if ($next === null || $next['type'] === 'section') {
                    continue;
                }
            }

            $filtered[] = $mount;
        }

        return $filtered;
    }

    /**
     * Saves the order a manager dragged on the page. Widgets they can't see keep their slots.
     *
     * @param  array<int, mixed>  $keys  the visible widgets' keys, in their new order
     */
    public function reorderWidgets(array $keys): void
    {
        abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

        $visible = array_column($this->getDashboardMounts(), 'key');

        // Anything other than a reordering of what's on screen means someone edited the dashboard meanwhile.
        if (collect($keys)->sort()->values()->all() !== collect($visible)->sort()->values()->all()) {
            // Sent from the browser: a widget remounting in this same render would claim a session notification.
            $this->js("new FilamentNotification().title('This dashboard was changed elsewhere, so it has been reloaded').warning().send()");

            return;
        }

        $widgets = $this->dashboardWidgets();
        $byKey = array_combine(static::widgetKeys($widgets), $widgets);

        foreach (array_keys($byKey) as $index => $key) {
            if (in_array($key, $visible, true)) {
                $widgets[$index] = $byKey[array_shift($keys)];
            }
        }

        $this->persistWidgets($widgets, null, skipRender: true);
    }

    /**
     * Duplicates a single widget or section right after itself on the dashboard.
     */
    public function duplicateWidget(string $key): void
    {
        abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

        $widgets = $this->dashboardWidgets();
        $index = $this->findWidgetIndex($widgets, $key);

        if ($index === null) {
            $this->js("new FilamentNotification().title('This dashboard was changed elsewhere, so it has been reloaded').warning().send()");

            return;
        }

        $copy = $widgets[$index];
        $copy['label'] = Str::limit(trim((string) ($copy['label'] ?? 'Widget')), 73, '').' (copy)';

        array_splice($widgets, $index + 1, 0, [$copy]);

        $toast = ($copy['type'] ?? null) === 'section' ? 'Section duplicated' : 'Widget duplicated';

        $this->persistWidgets($widgets, $toast);
    }

    /**
     * Changes a single widget's grid width directly from its card toolbar.
     */
    public function resizeWidget(string $key, int $span): void
    {
        abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

        if (! array_key_exists($span, self::SPANS)) {
            return;
        }

        $widgets = $this->dashboardWidgets();
        $index = $this->findWidgetIndex($widgets, $key);

        if ($index === null) {
            $this->js("new FilamentNotification().title('This dashboard was changed elsewhere, so it has been reloaded').warning().send()");

            return;
        }

        if (($widgets[$index]['type'] ?? null) === 'section') {
            return;
        }

        $widgets[$index]['span'] = $span;

        $this->persistWidgets($widgets, 'Widget width updated');
    }

    /**
     * Edit one widget or section directly from its toolbar.
     */
    public function editWidgetAction(): Action
    {
        return Action::make('editWidget')
            ->label('Edit widget')
            ->modalHeading(function (array $arguments): string {
                $widgets = $this->dashboardWidgets();
                $index = $this->findWidgetIndex($widgets, (string) ($arguments['key'] ?? ''));

                return ($index !== null && ($widgets[$index]['type'] ?? null) === 'section')
                    ? 'Edit section'
                    : 'Edit widget';
            })
            ->modalSubmitActionLabel('Save changes')
            ->slideOver()
            ->modalWidth('2xl')
            ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable())
            ->fillForm(function (array $arguments): array {
                $widgets = $this->dashboardWidgets();
                $index = $this->findWidgetIndex($widgets, (string) ($arguments['key'] ?? ''));

                if ($index === null) {
                    return [];
                }

                $state = $this->hydrateWidget($widgets[$index]);

                if (($widgets[$index]['type'] ?? null) !== 'section') {
                    $state['section_key'] = $this->sectionKeyForWidget($widgets, $index);
                }

                if (count($this->dashboardTabs()) > 1) {
                    $state['tab_id'] = $this->resolveActiveTabId();
                }

                return $state;
            })
            ->form(fn (): array => $this->widgetFields(
                includeSection: true,
                includeQuickStart: false,
                includeSectionPlacement: true,
                forEdit: true,
                groupedInSections: true,
            ))
            ->action(function (array $data, array $arguments): void {
                abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                $widgets = $this->dashboardWidgets();
                $index = $this->findWidgetIndex($widgets, (string) ($arguments['key'] ?? ''));

                if ($index === null) {
                    $this->js("new FilamentNotification().title('This dashboard was changed elsewhere, so it has been reloaded').warning().send()");

                    return;
                }

                $currentTabId = $this->resolveActiveTabId();
                $targetTabId = filled($data['tab_id'] ?? null) ? (string) $data['tab_id'] : $currentTabId;
                $oldSectionKey = ($widgets[$index]['type'] ?? null) === 'section'
                    ? null
                    : $this->sectionKeyForWidget($widgets, $index);
                $updated = $this->normalizeWidget($data);

                if ($targetTabId !== $currentTabId) {
                    $doc = $this->dashboardDocument();
                    $tabs = $doc['tabs'];
                    $targetIndex = null;
                    $currentIndex = null;

                    foreach ($tabs as $i => $tab) {
                        if ($tab['id'] === $currentTabId) {
                            $currentIndex = $i;
                        }
                        if ($tab['id'] === $targetTabId) {
                            $targetIndex = $i;
                        }
                    }

                    if ($currentIndex !== null && $targetIndex !== null) {
                        $blockLength = 1;
                        if (($widgets[$index]['type'] ?? null) === 'section') {
                            // Move the section heading together with all contiguous child widgets beneath it.
                            for ($j = $index + 1, $total = count($widgets); $j < $total; $j++) {
                                if (($widgets[$j]['type'] ?? null) === 'section') {
                                    break;
                                }
                                $blockLength++;
                            }
                        }

                        $movedBlock = array_splice($widgets, $index, $blockLength);
                        $movedBlock[0] = $updated;
                        $tabs[$currentIndex]['widgets'] = array_values($widgets);
                        array_push($tabs[$targetIndex]['widgets'], ...$movedBlock);
                        $targetLabel = $tabs[$targetIndex]['label'];

                        $this->persistTabs($tabs, true, "Moved to \"{$targetLabel}\"");

                        return;
                    }
                }

                $hasSectionPicker = array_key_exists('section_key', $data) && ($updated['type'] ?? null) !== 'section';
                $newSectionKey = filled($data['section_key'] ?? null) ? (string) $data['section_key'] : null;

                if ($hasSectionPicker && $newSectionKey !== $oldSectionKey) {
                    array_splice($widgets, $index, 1);

                    if ($newSectionKey === null) {
                        $insertAt = $this->ungroupedInsertIndex($widgets);
                        array_splice($widgets, $insertAt, 0, [$updated]);
                    } elseif (($insertAt = $this->sectionInsertIndex($widgets, $newSectionKey)) !== null) {
                        array_splice($widgets, $insertAt, 0, [$updated]);
                    } else {
                        $widgets[] = $updated;
                    }
                } else {
                    $widgets[$index] = $updated;
                }

                $toast = ($updated['type'] ?? null) === 'section' ? 'Section updated' : 'Widget updated';

                $this->persistWidgets($widgets, $toast);
            });
    }

    /**
     * Remove one widget or section directly from its toolbar, with confirmation.
     */
    public function deleteWidgetAction(): Action
    {
        return Action::make('deleteWidget')
            ->label('Remove widget')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(function (array $arguments): string {
                $widgets = $this->dashboardWidgets();
                $index = $this->findWidgetIndex($widgets, (string) ($arguments['key'] ?? ''));

                return ($index !== null && ($widgets[$index]['type'] ?? null) === 'section')
                    ? 'Remove section'
                    : 'Remove widget';
            })
            ->modalDescription(function (array $arguments): string {
                $widgets = $this->dashboardWidgets();
                $index = $this->findWidgetIndex($widgets, (string) ($arguments['key'] ?? ''));
                $widget = $index !== null ? $widgets[$index] : null;
                $label = $widget['label'] ?? 'this widget';

                if (($widget['type'] ?? null) === 'section') {
                    return "Remove the \"{$label}\" section heading? Widgets underneath it will stay on the dashboard.";
                }

                return "Remove \"{$label}\" from this dashboard? You can add it again anytime.";
            })
            ->modalSubmitActionLabel('Remove')
            ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable())
            ->action(function (array $arguments): void {
                abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                $widgets = $this->dashboardWidgets();
                $index = $this->findWidgetIndex($widgets, (string) ($arguments['key'] ?? ''));

                if ($index === null) {
                    $this->js("new FilamentNotification().title('This dashboard was changed elsewhere, so it has been reloaded').warning().send()");

                    return;
                }

                $wasSection = ($widgets[$index]['type'] ?? null) === 'section';
                array_splice($widgets, $index, 1);

                $this->persistWidgets($widgets, $wasSection ? 'Section removed' : 'Widget removed');
            });
    }

    /**
     * Add a new virtual sub-page tab at the top of the dashboard (blank or seeded from any template).
     */
    public function addTabAction(): Action
    {
        return Action::make('addTab')
            ->label('New tab')
            ->icon('heroicon-o-plus')
            ->slideOver()
            ->modalHeading('Create a new dashboard tab')
            ->modalDescription('Add an independent view at the top of this dashboard — start blank or drop in a ready-made template.')
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Create tab')
            ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable())
            ->fillForm(fn (): array => [
                'starter' => 'blank',
                'template' => array_key_first(InsightTemplate::all()) ?? 'observatory',
                'resource' => static::defaultWidgetResource(),
                'tab_surface' => $this->dashboardTabSurface(),
            ])
            ->form(fn (): array => [
                TextInput::make('label')
                    ->label('Tab name')
                    ->placeholder('e.g., Revenue, Operations, People')
                    ->required()
                    ->maxLength(40)
                    ->columnSpanFull(),

                Select::make('icon')
                    ->label('Icon (optional)')
                    ->options(InsightStat::ICONS)
                    ->native(false)
                    ->searchable()
                    ->placeholder('No icon'),

                TextInput::make('description')
                    ->label('Subtitle (optional)')
                    ->placeholder('Short context shown beneath the tab bar')
                    ->maxLength(120),

                ToggleButtons::make('tab_surface')
                    ->label('Tab bar background')
                    ->helperText('Applies to the top tab bar container (choose Transparent for frameless tabs).')
                    ->options(self::SURFACES)
                    ->default('frosted')
                    ->grouped()
                    ->columnSpanFull(),

                Toggle::make('show_date_filter')
                    ->label('Show global date filter bar')
                    ->helperText('Adds a quick period bar (7d / 30d / 90d / This year / All time) at the top of this tab.')
                    ->default(false)
                    ->columnSpanFull(),

                ToggleButtons::make('starter')
                    ->label('Start with')
                    ->options([
                        'blank' => 'Blank page',
                        'template' => 'Start from a template',
                    ])
                    ->icons([
                        'blank' => 'heroicon-m-document',
                        'template' => 'heroicon-m-rectangle-stack',
                    ])
                    ->default('blank')
                    ->grouped()
                    ->live()
                    ->required()
                    ->columnSpanFull(),

                ...array_map(
                    static fn (mixed $field): mixed => $field->visible(fn ($get): bool => ($get('starter') ?? 'blank') === 'template'),
                    $this->templateSelectionFields(),
                ),
            ])
            ->action(function (array $data): void {
                abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                $doc = $this->dashboardDocument();
                $tabs = $doc['tabs'];
                $label = trim((string) ($data['label'] ?? ''));

                if ($label === '') {
                    return;
                }

                $newId = $this->generateUniqueTabId($label, $tabs);
                $icon = is_string($data['icon'] ?? null) && array_key_exists($data['icon'], InsightStat::ICONS)
                    ? $data['icon']
                    : null;
                $description = trim((string) ($data['description'] ?? ''));

                $widgets = [];
                $recommendsDateFilter = false;
                if (($data['starter'] ?? 'blank') === 'template') {
                    $templateId = (string) ($data['template'] ?? '');
                    $widgets = $this->buildTemplateWidgets(
                        $templateId,
                        is_string($data['resource'] ?? null) ? $data['resource'] : null,
                    );
                    $recommendsDateFilter = InsightTemplate::recommendsDateFilter($templateId);
                }

                $tabs[] = [
                    'id' => $newId,
                    'label' => $label,
                    'icon' => $icon,
                    'description' => $description,
                    'show_date_filter' => (bool) ($data['show_date_filter'] ?? false) || $recommendsDateFilter,
                    'widgets' => $widgets,
                ];

                $this->activeTab = $newId;

                $tabSurface = is_string($data['tab_surface'] ?? null) && array_key_exists($data['tab_surface'], self::SURFACES)
                    ? $data['tab_surface']
                    : $doc['tab_surface'];

                $toast = $widgets !== []
                    ? "Tab \"{$label}\" created from template"
                    : "Tab \"{$label}\" created";

                $this->persistTabs($tabs, true, $toast, tabSurface: $tabSurface);
            });
    }

    /**
     * Rename, re-icon, describe, style, or reposition an existing dashboard tab.
     */
    public function editTabAction(): Action
    {
        return Action::make('editTab')
            ->label('Edit tab')
            ->slideOver()
            ->modalHeading('Edit dashboard tab')
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Save tab')
            ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable())
            ->fillForm(function (array $arguments): array {
                $tabId = (string) ($arguments['tab_id'] ?? $this->resolveActiveTabId());
                $doc = $this->dashboardDocument();

                foreach ($doc['tabs'] as $index => $tab) {
                    if ($tab['id'] === $tabId) {
                        return [
                            'label' => $tab['label'],
                            'icon' => $tab['icon'],
                            'description' => $tab['description'],
                            'tab_surface' => $doc['tab_surface'],
                            'show_date_filter' => (bool) ($tab['show_date_filter'] ?? false),
                            'position' => $index,
                            'switch_data_source' => null,
                            'rebind_scope' => 'all',
                            'rebind_titles' => true,
                        ];
                    }
                }

                return [];
            })
            ->form(function (array $arguments = []): array {
                $doc = $this->dashboardDocument();
                $tabs = $doc['tabs'];
                $tabId = (string) ($arguments['tab_id'] ?? $this->resolveActiveTabId());
                $currentTab = null;

                foreach ($tabs as $tab) {
                    if ($tab['id'] === $tabId) {
                        $currentTab = $tab;
                        break;
                    }
                }

                $fields = [
                    TextInput::make('label')
                        ->label('Tab name')
                        ->required()
                        ->maxLength(40),

                    Select::make('icon')
                        ->label('Icon (optional)')
                        ->options(InsightStat::ICONS)
                        ->native(false)
                        ->searchable()
                        ->placeholder('No icon'),

                    TextInput::make('description')
                        ->label('Subtitle (optional)')
                        ->placeholder('Short context shown beneath the tab bar')
                        ->maxLength(120),

                    ToggleButtons::make('tab_surface')
                        ->label('Tab bar background')
                        ->helperText('Applies to the top tab bar container (choose Transparent for frameless tabs).')
                        ->options(self::SURFACES)
                        ->default('frosted')
                        ->grouped(),

                    Toggle::make('show_date_filter')
                        ->label('Show global date filter bar')
                        ->helperText('Adds a quick period bar (7d / 30d / 90d / This year / All time) at the top of this tab.'),
                ];

                if (count($tabs) > 1) {
                    $positions = [];
                    foreach (array_keys($tabs) as $idx) {
                        $positions[$idx] = 'Position '.($idx + 1);
                    }

                    $fields[] = Select::make('position')
                        ->label('Tab order')
                        ->options($positions)
                        ->native(false)
                        ->required();
                }

                $tabSources = $currentTab !== null ? $this->tabDataSources($currentTab['widgets']) : [];

                if (static::isMultiResource() && $tabSources !== []) {
                    $currentSourceNames = implode(', ', array_values($tabSources));
                    $scopeOptions = ['all' => 'All data widgets in this tab'];
                    foreach ($tabSources as $resClass => $resLabel) {
                        $scopeOptions[$resClass] = "Only {$resLabel} widgets";
                    }

                    $fields[] = Select::make('switch_data_source')
                        ->label('Switch tab data source (optional)')
                        ->helperText("Currently using: {$currentSourceNames}. Pick a dataset to rebind widgets in this tab automatically.")
                        ->placeholder('Keep current data source(s)')
                        ->options(static::getDataSources())
                        ->in(array_keys(static::getFlatDataSources()))
                        ->native(false)
                        ->searchable()
                        ->live();

                    if (count($tabSources) > 1) {
                        $fields[] = Select::make('rebind_scope')
                            ->label('Widgets to rebind')
                            ->options($scopeOptions)
                            ->default('all')
                            ->native(false)
                            ->visible(fn ($get): bool => filled($get('switch_data_source')));
                    }

                    $fields[] = Toggle::make('rebind_titles')
                        ->label('Update widget & hero titles to match new data source')
                        ->default(true)
                        ->visible(fn ($get): bool => filled($get('switch_data_source')));
                }

                return $fields;
            })
            ->action(function (array $data, array $arguments): void {
                abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                $tabId = (string) ($arguments['tab_id'] ?? $this->resolveActiveTabId());
                $doc = $this->dashboardDocument();
                $tabs = $doc['tabs'];
                $index = null;

                foreach ($tabs as $i => $tab) {
                    if ($tab['id'] === $tabId) {
                        $index = $i;
                        break;
                    }
                }

                if ($index === null) {
                    return;
                }

                $label = trim((string) ($data['label'] ?? ''));
                if ($label === '') {
                    return;
                }

                $tabs[$index]['label'] = $label;
                $tabs[$index]['icon'] = is_string($data['icon'] ?? null) && array_key_exists($data['icon'], InsightStat::ICONS)
                    ? $data['icon']
                    : null;
                $tabs[$index]['description'] = trim((string) ($data['description'] ?? ''));
                $tabs[$index]['show_date_filter'] = (bool) ($data['show_date_filter'] ?? false);

                $toast = 'Tab updated';
                $targetSource = is_string($data['switch_data_source'] ?? null) && $data['switch_data_source'] !== ''
                    ? static::resolveWidgetResource($data['switch_data_source'])
                    : null;

                if ($targetSource !== null) {
                    $flatSources = static::getFlatDataSources();
                    $targetLabel = $flatSources[$targetSource] ?? 'Records';
                    $scope = is_string($data['rebind_scope'] ?? null) && $data['rebind_scope'] !== '' && $data['rebind_scope'] !== 'all'
                        ? $data['rebind_scope']
                        : null;

                    $previousResource = $scope ?? $this->dominantTabResource($tabs[$index]['widgets']);
                    $previousLabel = ($previousResource !== null && isset($flatSources[$previousResource]))
                        ? $flatSources[$previousResource]
                        : null;

                    $rebound = InsightTemplate::rebindWidgets(
                        widgets: $tabs[$index]['widgets'],
                        targetResource: $targetSource,
                        targetInsights: $this->insightQueryFor($targetSource),
                        targetLabel: $targetLabel,
                        onlyFromResource: $scope,
                        previousSourceLabel: $previousLabel,
                        updateTitles: (bool) ($data['rebind_titles'] ?? true),
                    );

                    $tabs[$index]['widgets'] = array_map(
                        fn (array $item): array => $this->normalizeWidget($item),
                        $rebound,
                    );

                    $toast = "Tab updated — data source switched to {$targetLabel}";
                }

                if (isset($data['position']) && is_numeric($data['position'])) {
                    $targetPos = max(0, min(count($tabs) - 1, (int) $data['position']));
                    if ($targetPos !== $index) {
                        $moved = array_splice($tabs, $index, 1);
                        array_splice($tabs, $targetPos, 0, $moved);
                    }
                }

                $tabSurface = is_string($data['tab_surface'] ?? null) && array_key_exists($data['tab_surface'], self::SURFACES)
                    ? $data['tab_surface']
                    : $doc['tab_surface'];

                $this->persistTabs($tabs, true, $toast, tabSurface: $tabSurface);
            });
    }

    /**
     * Saves the active (or specified) tab's layout as a reusable custom template (zero migration).
     */
    public function saveTabAsTemplateAction(): Action
    {
        return Action::make('saveTabAsTemplate')
            ->label('Save as template')
            ->icon('heroicon-o-bookmark-square')
            ->slideOver()
            ->modalHeading('Save tab as a reusable template')
            ->modalDescription('Reuse this layout across tabs or bind it to any other data source later from the Templates gallery.')
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Save template')
            ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable())
            ->fillForm(function (array $arguments): array {
                $tabId = (string) ($arguments['tab_id'] ?? $this->resolveActiveTabId());

                foreach ($this->dashboardDocument()['tabs'] as $tab) {
                    if ($tab['id'] === $tabId) {
                        $widgetCount = count(array_filter(
                            $tab['widgets'],
                            static fn (array $w): bool => ($w['type'] ?? null) !== 'section',
                        ));

                        return [
                            'name' => Str::limit($tab['label'], 50, ''),
                            'description' => $tab['description'] !== ''
                                ? Str::limit($tab['description'], 160, '')
                                : 'Saved layout with '.$widgetCount.' '.($widgetCount === 1 ? 'widget' : 'widgets').'.',
                            'icon' => $tab['icon'] ?? 'heroicon-m-sparkles',
                            'recommends_date_filter' => (bool) ($tab['show_date_filter'] ?? false),
                        ];
                    }
                }

                return [
                    'icon' => 'heroicon-m-sparkles',
                    'recommends_date_filter' => false,
                ];
            })
            ->form([
                TextInput::make('name')
                    ->label('Template name')
                    ->placeholder('e.g., Executive Unit Layout')
                    ->required()
                    ->maxLength(50),

                TextInput::make('description')
                    ->label('Short description (optional)')
                    ->placeholder('Describe what this layout includes')
                    ->maxLength(160),

                Select::make('icon')
                    ->label('Icon')
                    ->options(InsightStat::ICONS)
                    ->in(array_keys(InsightStat::ICONS))
                    ->default('heroicon-m-sparkles')
                    ->native(false)
                    ->searchable()
                    ->required(),

                Toggle::make('recommends_date_filter')
                    ->label('Enable global date filter bar when applied')
                    ->helperText('Automatically turns on the 7d / 30d / 90d / This year bar whenever someone launches this template.')
                    ->default(false),
            ])
            ->action(function (array $data, array $arguments): void {
                abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                $tabId = (string) ($arguments['tab_id'] ?? $this->resolveActiveTabId());
                $targetTab = null;

                foreach ($this->dashboardDocument()['tabs'] as $tab) {
                    if ($tab['id'] === $tabId) {
                        $targetTab = $tab;
                        break;
                    }
                }

                if ($targetTab === null || $targetTab['widgets'] === []) {
                    $this->js("new FilamentNotification().title('Add at least one widget before saving a template').warning().send()");

                    return;
                }

                $dominantResource = $this->dominantTabResource($targetTab['widgets']);
                $flatSources = static::getFlatDataSources();
                $sourceLabel = ($dominantResource !== null && isset($flatSources[$dominantResource]))
                    ? $flatSources[$dominantResource]
                    : null;

                $saved = InsightTemplate::saveCustom(
                    name: (string) ($data['name'] ?? $targetTab['label']),
                    widgets: $targetTab['widgets'],
                    meta: [
                        'description' => is_string($data['description'] ?? null) ? $data['description'] : null,
                        'icon' => is_string($data['icon'] ?? null) ? $data['icon'] : 'heroicon-m-sparkles',
                        'recommends_date_filter' => (bool) ($data['recommends_date_filter'] ?? false),
                        'source_resource' => $dominantResource,
                        'source_label' => $sourceLabel,
                    ],
                );

                $toast = "Template \"{$saved['name']}\" saved";
                $this->js('new FilamentNotification().title('.json_encode($toast).').success().send()');
            });
    }

    /**
     * Deletes a manager-saved custom template from the shared saved-template gallery.
     */
    public function deleteSavedTemplateAction(): Action
    {
        return Action::make('deleteSavedTemplate')
            ->label('Delete saved template')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->modalHeading('Delete a saved template')
            ->modalDescription('Removes this custom template from the Templates gallery. Existing dashboard tabs created from it are unaffected.')
            ->modalWidth('md')
            ->modalSubmitActionLabel('Delete template')
            ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable() && InsightTemplate::saved() !== [])
            ->form(function (): array {
                $options = [];
                foreach (InsightTemplate::saved() as $id => $tpl) {
                    $options[$id] = $tpl['name'];
                }

                return [
                    Select::make('template_id')
                        ->label('Saved template to delete')
                        ->options($options)
                        ->in(array_keys($options))
                        ->default(array_key_first($options))
                        ->native(false)
                        ->required(),
                ];
            })
            ->action(function (array $data): void {
                abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                $id = (string) ($data['template_id'] ?? '');
                $existing = InsightTemplate::saved();
                $name = $existing[$id]['name'] ?? 'Template';

                if (InsightTemplate::deleteCustom($id)) {
                    $toast = "Template \"{$name}\" deleted";
                    $this->js('new FilamentNotification().title('.json_encode($toast).').success().send()');
                }
            });
    }

    /**
     * Returns all allowed data sources currently referenced by widgets (or hero metrics) in a tab.
     *
     * @param  list<array<string, mixed>>  $widgets
     * @return array<string, string>
     */
    protected function tabDataSources(array $widgets): array
    {
        $flat = static::getFlatDataSources();
        $found = [];

        foreach ($widgets as $widget) {
            $type = $widget['type'] ?? null;

            if (in_array($type, ['stat', 'chart', 'table'], true)) {
                $res = static::resolveWidgetResource(is_string($widget['resource'] ?? null) ? $widget['resource'] : null);
                if ($res !== null && isset($flat[$res])) {
                    $found[$res] = $flat[$res];
                }
            } elseif ($type === 'hero' && is_array($widget['metrics'] ?? null)) {
                foreach ($widget['metrics'] as $metric) {
                    if (is_array($metric) && ($metric['source'] ?? null) === 'model' && is_string($metric['resource'] ?? null) && isset($flat[$metric['resource']])) {
                        $found[$metric['resource']] = $flat[$metric['resource']];
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Returns the most frequently used data source class in a tab (used for smart title replacement on rebind).
     *
     * @param  list<array<string, mixed>>  $widgets
     */
    protected function dominantTabResource(array $widgets): ?string
    {
        $counts = [];
        $flat = static::getFlatDataSources();

        foreach ($widgets as $widget) {
            $type = $widget['type'] ?? null;

            if (in_array($type, ['stat', 'chart', 'table'], true)) {
                $res = static::resolveWidgetResource(is_string($widget['resource'] ?? null) ? $widget['resource'] : null);
                if ($res !== null && isset($flat[$res])) {
                    $counts[$res] = ($counts[$res] ?? 0) + 1;
                }
            } elseif ($type === 'hero' && is_array($widget['metrics'] ?? null)) {
                foreach ($widget['metrics'] as $metric) {
                    if (is_array($metric) && ($metric['source'] ?? null) === 'model' && is_string($metric['resource'] ?? null) && isset($flat[$metric['resource']])) {
                        $counts[$metric['resource']] = ($counts[$metric['resource']] ?? 0) + 1;
                    }
                }
            }
        }

        if ($counts === []) {
            return static::defaultWidgetResource();
        }

        arsort($counts);

        return array_key_first($counts);
    }

    /**
     * Deep-clones an existing tab (including all its sections and widgets) into a new tab.
     */
    public function duplicateTab(string $tabId): void
    {
        abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

        $tabs = $this->dashboardDocument()['tabs'];
        $index = null;

        foreach ($tabs as $i => $tab) {
            if ($tab['id'] === $tabId) {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            return;
        }

        $source = $tabs[$index];
        $copyLabel = Str::limit(trim($source['label']), 33, '').' (Copy)';
        $copyId = $this->generateUniqueTabId($copyLabel, $tabs);

        $copy = [
            'id' => $copyId,
            'label' => $copyLabel,
            'icon' => $source['icon'],
            'description' => $source['description'],
            'show_date_filter' => (bool) ($source['show_date_filter'] ?? false),
            'widgets' => $source['widgets'],
        ];

        array_splice($tabs, $index + 1, 0, [$copy]);
        $this->activeTab = $copyId;

        $this->persistTabs($tabs, true, "Tab \"{$copyLabel}\" created");
    }

    /**
     * Removes a tab and all widgets inside it (blocked when only one tab remains).
     */
    public function deleteTabAction(): Action
    {
        return Action::make('deleteTab')
            ->label('Delete tab')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(function (array $arguments): string {
                $tabId = (string) ($arguments['tab_id'] ?? $this->resolveActiveTabId());
                foreach ($this->dashboardDocument()['tabs'] as $tab) {
                    if ($tab['id'] === $tabId) {
                        return "Delete \"{$tab['label']}\" tab?";
                    }
                }

                return 'Delete tab?';
            })
            ->modalDescription(function (array $arguments): string {
                $tabId = (string) ($arguments['tab_id'] ?? $this->resolveActiveTabId());
                foreach ($this->dashboardDocument()['tabs'] as $tab) {
                    if ($tab['id'] === $tabId) {
                        $count = count(array_filter(
                            $tab['widgets'],
                            static fn (array $w): bool => ($w['type'] ?? null) !== 'section',
                        ));

                        if ($count === 0) {
                            return "Remove the empty \"{$tab['label']}\" tab from this dashboard?";
                        }

                        $noun = $count === 1 ? 'widget' : 'widgets';

                        return "This will permanently remove \"{$tab['label']}\" along with {$count} {$noun} inside it.";
                    }
                }

                return 'Remove this tab from the dashboard?';
            })
            ->modalSubmitActionLabel('Delete tab')
            ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable() && count($this->dashboardDocument()['tabs']) > 1)
            ->action(function (array $arguments): void {
                abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                $tabs = $this->dashboardDocument()['tabs'];
                if (count($tabs) <= 1) {
                    return;
                }

                $tabId = (string) ($arguments['tab_id'] ?? $this->resolveActiveTabId());
                $index = null;
                $label = 'Tab';

                foreach ($tabs as $i => $tab) {
                    if ($tab['id'] === $tabId) {
                        $index = $i;
                        $label = $tab['label'];
                        break;
                    }
                }

                if ($index === null) {
                    return;
                }

                array_splice($tabs, $index, 1);

                if ($this->resolveActiveTabId() === $tabId || $this->activeTab === $tabId) {
                    $fallbackIndex = max(0, $index - 1);
                    $this->activeTab = $tabs[$fallbackIndex]['id'] ?? self::DEFAULT_TAB_ID;
                }

                $this->persistTabs($tabs, true, "Tab \"{$label}\" deleted");
            });
    }

    /**
     * @param  list<array{id: string, label: string, icon: ?string, description: string, widgets: list<array<string, mixed>>}>  $tabs
     */
    protected function generateUniqueTabId(string $label, array $tabs, ?string $ignoreId = null): string
    {
        $base = Str::slug($label);
        if ($base === '') {
            $base = 'tab';
        }

        $existing = array_column($tabs, 'id');
        if ($ignoreId !== null) {
            $existing = array_values(array_filter($existing, static fn (string $id): bool => $id !== $ignoreId));
        }

        $candidate = $base;
        $suffix = 2;
        while (in_array($candidate, $existing, true)) {
            $candidate = $base.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Generates and normalizes widgets for a chosen template + resource.
     *
     * @return list<array<string, mixed>>
     */
    protected function buildTemplateWidgets(string $templateId, ?string $resource): array
    {
        $resolved = $this->resolveFormResource($resource);
        $insights = $this->insightQueryFor($resolved);
        $flatSources = static::getFlatDataSources();
        $sourceLabel = ($resolved !== null && isset($flatSources[$resolved]))
            ? $flatSources[$resolved]
            : 'Records';

        $generated = InsightTemplate::build($templateId, $resolved, $insights, $sourceLabel);

        if ($generated === []) {
            return [];
        }

        return array_map(
            fn (array $item): array => $this->normalizeWidget($item),
            $generated,
        );
    }

    /**
     * One key per saved widget: its content hash, plus a count for identical copies. Free of position,
     * so a reordered widget keeps its mounted component; tied to content, so an edited one remounts.
     *
     * @param  list<array<string, mixed>>  $widgets
     * @return list<string>
     */
    protected static function widgetKeys(array $widgets): array
    {
        $seen = [];

        return array_map(function (array $widget) use (&$seen): string {
            $hash = md5(json_encode($widget));

            return $hash.'-'.($seen[$hash] = ($seen[$hash] ?? 0) + 1);
        }, $widgets);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('togglePreview')
                ->label(fn (): string => $this->previewing ? 'Exit preview' : 'Preview')
                ->icon(fn (): string => $this->previewing ? 'heroicon-o-eye-slash' : 'heroicon-o-eye')
                ->color(fn (): string => $this->previewing ? 'warning' : 'gray')
                ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable() && $this->hasAnyDashboardWidgets())
                ->action(function (): void {
                    abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                    $this->previewing = ! $this->previewing;
                    $this->cachedVisibleTabs = [];
                    $this->cachedWidgets = null;
                }),

            Action::make('useTemplate')
                ->label('Templates')
                ->icon('heroicon-o-rectangle-stack')
                ->color('gray')
                ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable() && ! $this->previewing)
                ->slideOver()
                ->modalHeading('Apply a dashboard template')
                ->modalDescription('Drop in a pre-made section, your own saved layout, or a full observatory into the current tab — or launch it as a brand-new tab.')
                ->modalWidth('2xl')
                ->modalSubmitActionLabel('Apply template')
                ->extraModalFooterActions([
                    Action::make('saveCurrentTabTemplate')
                        ->label('Save current tab')
                        ->icon('heroicon-o-bookmark-square')
                        ->color('gray')
                        ->visible(fn (): bool => filled($this->dashboardWidgets()))
                        ->action(fn () => $this->replaceMountedAction('saveTabAsTemplate')),
                    Action::make('manageSavedTemplates')
                        ->label('Delete saved')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->visible(fn (): bool => InsightTemplate::saved() !== [])
                        ->action(fn () => $this->replaceMountedAction('deleteSavedTemplate')),
                ])
                ->fillForm(fn (): array => [
                    'template' => array_key_first(InsightTemplate::all()) ?? 'observatory',
                    'resource' => static::defaultWidgetResource(),
                    'mode' => filled($this->dashboardWidgets()) ? 'append' : 'replace',
                ])
                ->form(fn (): array => $this->templateFields())
                ->action(function (array $data): void {
                    abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                    $templateId = (string) ($data['template'] ?? '');
                    $normalized = $this->buildTemplateWidgets(
                        $templateId,
                        is_string($data['resource'] ?? null) ? $data['resource'] : null,
                    );

                    if ($normalized === []) {
                        return;
                    }

                    $mode = (string) ($data['mode'] ?? 'append');

                    if ($mode === 'new_tab') {
                        $templates = InsightTemplate::all();
                        $fallbackLabel = (string) ($templates[$templateId]['name'] ?? 'New Tab');
                        $tabLabel = trim((string) ($data['new_tab_label'] ?? ''));
                        if ($tabLabel === '') {
                            $tabLabel = Str::limit($fallbackLabel, 40, '');
                        }

                        $tabs = $this->dashboardDocument()['tabs'];
                        $newId = $this->generateUniqueTabId($tabLabel, $tabs);
                        $tabs[] = [
                            'id' => $newId,
                            'label' => $tabLabel,
                            'icon' => null,
                            'description' => '',
                            'show_date_filter' => InsightTemplate::recommendsDateFilter($templateId),
                            'widgets' => $normalized,
                        ];

                        $this->activeTab = $newId;
                        $this->persistTabs($tabs, true, "Tab \"{$tabLabel}\" created from template");

                        return;
                    }

                    $widgets = $mode === 'replace'
                        ? $normalized
                        : [...$this->dashboardWidgets(), ...$normalized];

                    $sectionCount = count(array_filter($normalized, fn (array $w): bool => ($w['type'] ?? null) === 'section'));
                    $widgetCount = count($normalized) - $sectionCount;
                    $parts = array_filter([
                        $sectionCount > 0 ? $sectionCount.' '.($sectionCount === 1 ? 'section' : 'sections') : null,
                        $widgetCount > 0 ? $widgetCount.' '.($widgetCount === 1 ? 'widget' : 'widgets') : null,
                    ]);
                    $toast = 'Template applied — '.implode(' & ', $parts).' added';

                    if (InsightTemplate::recommendsDateFilter($templateId)) {
                        $doc = $this->dashboardDocument();
                        $tabs = $doc['tabs'];
                        $activeId = $this->resolveActiveTabId();

                        foreach ($tabs as $idx => $tab) {
                            if ($tab['id'] === $activeId) {
                                $tabs[$idx]['widgets'] = array_values($widgets);
                                $tabs[$idx]['show_date_filter'] = true;
                                break;
                            }
                        }

                        $this->persistTabs($tabs, true, $toast);

                        return;
                    }

                    $this->persistWidgets($widgets, $toast);
                }),

            Action::make('addSection')
                ->label('Add section')
                ->icon('heroicon-o-rectangle-group')
                ->color('gray')
                ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable() && ! $this->previewing)
                ->slideOver()
                ->modalHeading('Add a dashboard section')
                ->modalDescription('Group related widgets under a clear title and short description.')
                ->modalWidth('lg')
                ->modalSubmitActionLabel('Add section')
                ->form(fn (): array => $this->sectionOnlyFields())
                ->action(function (array $data): void {
                    abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                    $placement = (string) ($data['placement'] ?? 'bottom');
                    $section = $this->normalizeWidget(['type' => 'section', ...$data]);
                    $widgets = $this->dashboardWidgets();

                    if ($placement === 'top') {
                        array_unshift($widgets, $section);
                    } else {
                        $widgets[] = $section;
                    }

                    $this->persistWidgets($widgets, 'Section added');
                }),

            Action::make('addWidget')
                ->label('Add widget')
                ->icon('heroicon-o-plus')
                ->color('primary')
                ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable() && ! $this->previewing)
                ->slideOver()
                ->modalHeading('Add a dashboard widget')
                ->modalDescription('Pick a data source and quick-start style, or customize every option below.')
                ->modalWidth('2xl')
                ->modalSubmitActionLabel('Add to dashboard')
                ->fillForm(function (array $arguments): array {
                    $state = [
                        'show_insight' => true,
                    ];

                    if (static::isMultiResource() && static::defaultWidgetResource() !== null) {
                        $state['resource'] = static::defaultWidgetResource();
                    }

                    $sectionKey = $arguments['section_key'] ?? null;
                    if (filled($sectionKey)) {
                        $state['section_key'] = (string) $sectionKey;
                    }

                    return $state;
                })
                ->form(fn (): array => $this->widgetFields(
                    includeSection: false,
                    includeQuickStart: true,
                    includeSectionPlacement: true,
                    forEdit: false,
                    groupedInSections: true,
                ))
                ->action(function (array $data, array $arguments): void {
                    abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                    $targetSection = $data['section_key'] ?? ($arguments['section_key'] ?? null);
                    $widget = $this->normalizeWidget($data);
                    $widgets = $this->dashboardWidgets();

                    if (filled($targetSection) && ($insertAt = $this->sectionInsertIndex($widgets, (string) $targetSection)) !== null) {
                        array_splice($widgets, $insertAt, 0, [$widget]);
                    } else {
                        $widgets[] = $widget;
                    }

                    $this->persistWidgets($widgets, 'Widget added');
                }),

            Action::make('editDashboard')
                ->label('Manage all')
                ->icon('heroicon-o-squares-2x2')
                ->color('gray')
                ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable() && ! $this->previewing)
                ->slideOver()
                ->modalHeading('Manage dashboard widgets')
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('Save dashboard')
                ->fillForm(fn (): array => [
                    'widgets' => array_map(fn (array $widget): array => $this->hydrateWidget($widget), $this->dashboardWidgets()),
                ])
                ->form([
                    Repeater::make('widgets')
                        ->hiddenLabel()
                        ->schema($this->widgetFields(includeSection: true))
                        ->columns(['default' => 1, 'sm' => 2])
                        ->collapsible()
                        ->collapsed()
                        ->cloneable()
                        ->itemLabel(fn (array $state): string => $this->repeaterItemLabel($state))
                        ->addActionLabel('Add item')
                        ->defaultItems(0),
                ])
                ->action(function (array $data): void {
                    abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                    $widgets = array_map(
                        fn (array $widget): array => $this->normalizeWidget($widget),
                        array_values($data['widgets'] ?? []),
                    );

                    $this->persistWidgets($widgets, 'Dashboard saved');
                }),

            Action::make('importExport')
                ->label('Export / Import')
                ->icon('heroicon-o-arrows-right-left')
                ->color('gray')
                ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable() && ! $this->previewing)
                ->slideOver()
                ->modalHeading('Export or import dashboard JSON')
                ->modalDescription('Back up this multi-tab dashboard layout as JSON or paste a layout exported from another environment.')
                ->modalWidth('2xl')
                ->modalSubmitActionLabel('Import JSON')
                ->extraModalFooterActions([
                    Action::make('downloadJson')
                        ->label('Download .json')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('gray')
                        ->action(fn (): StreamedResponse => $this->exportDashboardJson()),
                ])
                ->fillForm(fn (): array => [
                    'export_json' => $this->dashboardExportJson(),
                    'import_mode' => 'replace',
                    'import_json' => '',
                ])
                ->form([
                    Textarea::make('export_json')
                        ->label('Current dashboard JSON (read-only)')
                        ->rows(7)
                        ->disabled()
                        ->dehydrated(false)
                        ->helperText('Copy this JSON or click "Download .json" below to save a portable backup.'),

                    ToggleButtons::make('import_mode')
                        ->label('Import mode')
                        ->options([
                            'replace' => 'Replace entire dashboard',
                            'append' => 'Append imported tabs',
                        ])
                        ->icons([
                            'replace' => 'heroicon-m-arrow-path',
                            'append' => 'heroicon-m-folder-plus',
                        ])
                        ->default('replace')
                        ->grouped()
                        ->required(),

                    Textarea::make('import_json')
                        ->label('Paste JSON to import')
                        ->placeholder('{"version": 2, "tabs": [...]}')
                        ->rows(8)
                        ->required()
                        ->rules([
                            static fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                                $decoded = json_decode((string) $value, true);
                                if (! is_array($decoded)) {
                                    $fail('Please provide valid JSON (a tabbed dashboard object or a list of widget configs).');

                                    return;
                                }

                                if (isset($decoded['tabs']) && ! is_array($decoded['tabs'])) {
                                    $fail('The JSON "tabs" field must be an array.');
                                }
                            },
                        ]),
                ])
                ->action(function (array $data): void {
                    abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                    $this->importDashboardJson(
                        (string) ($data['import_json'] ?? ''),
                        (string) ($data['import_mode'] ?? 'replace'),
                    );
                }),
        ];
    }

    /**
     * Pretty-printed portable JSON string representing the full tabbed dashboard layout.
     */
    public function dashboardExportJson(): string
    {
        $doc = $this->dashboardDocument();

        return (string) json_encode([
            'version' => 2,
            'tab_surface' => $doc['tab_surface'],
            'tabs' => array_map(
                static fn (array $tab): array => array_filter([
                    'id' => $tab['id'],
                    'label' => $tab['label'],
                    'icon' => $tab['icon'],
                    'description' => $tab['description'] !== '' ? $tab['description'] : null,
                    'show_date_filter' => ($tab['show_date_filter'] ?? false) ? true : null,
                    'widgets' => array_values($tab['widgets']),
                ], static fn (mixed $v): bool => $v !== null),
                $doc['tabs'],
            ),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Stream the current dashboard layout as a downloadable `.json` file.
     */
    public function exportDashboardJson(): StreamedResponse
    {
        abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

        $json = $this->dashboardExportJson();
        $filename = Str::slug(class_basename(static::getDashboardKey())).'-insights.json';

        return response()->streamDownload(static function () use ($json): void {
            echo $json;
        }, $filename, [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }

    /**
     * Validate, normalize, and import a tabbed (v2) or legacy flat-list JSON dashboard payload.
     */
    public function importDashboardJson(string $json, string $mode = 'replace'): void
    {
        abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return;
        }

        $doc = $this->dashboardDocument();
        $importedTabs = [];
        $importedSurface = null;

        if (isset($decoded['tabs']) && is_array($decoded['tabs'])) {
            if (is_string($decoded['tab_surface'] ?? null) && array_key_exists($decoded['tab_surface'], self::SURFACES)) {
                $importedSurface = $decoded['tab_surface'];
            }

            foreach (array_slice($decoded['tabs'], 0, self::MAX_IMPORT_TABS) as $idx => $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $label = trim((string) ($entry['label'] ?? ''));
                if ($label === '') {
                    $label = 'Imported '.($idx + 1);
                }

                $rawWidgets = is_array($entry['widgets'] ?? null) ? array_values(array_filter($entry['widgets'], 'is_array')) : [];
                $widgets = $this->sanitizeImportedWidgets($rawWidgets);

                $importedTabs[] = [
                    'id' => trim((string) ($entry['id'] ?? '')) ?: Str::slug($label),
                    'label' => Str::limit($label, 40, ''),
                    'icon' => is_string($entry['icon'] ?? null) && array_key_exists($entry['icon'], InsightStat::ICONS) ? $entry['icon'] : null,
                    'description' => Str::limit(trim((string) ($entry['description'] ?? '')), 120, ''),
                    'show_date_filter' => (bool) ($entry['show_date_filter'] ?? false),
                    'widgets' => $widgets,
                ];
            }
        } else {
            $rawWidgets = array_values(array_filter($decoded, 'is_array'));
            $widgets = $this->sanitizeImportedWidgets($rawWidgets);

            if ($widgets !== []) {
                $importedTabs[] = [
                    'id' => $mode === 'append' ? 'imported' : self::DEFAULT_TAB_ID,
                    'label' => $mode === 'append' ? 'Imported' : self::DEFAULT_TAB_LABEL,
                    'icon' => null,
                    'description' => '',
                    'show_date_filter' => false,
                    'widgets' => $widgets,
                ];
            }
        }

        if ($importedTabs === []) {
            $this->js("new FilamentNotification().title('No valid tabs or widgets found in JSON').warning().send()");

            return;
        }

        if ($mode === 'append') {
            $tabs = $doc['tabs'];
            $availableSlots = max(0, self::MAX_IMPORT_TABS - count($tabs));
            $tabsToAppend = array_slice($importedTabs, 0, $availableSlots);

            if ($tabsToAppend === []) {
                $this->js("new FilamentNotification().title('Maximum tab limit reached').warning().send()");

                return;
            }

            foreach ($tabsToAppend as $tab) {
                $tab['id'] = $this->generateUniqueTabId($tab['id'] !== '' ? $tab['id'] : $tab['label'], $tabs);
                $tabs[] = $tab;
            }
            $this->activeTab = $tabs[count($tabs) - 1]['id'];
            $this->persistTabs($tabs, true, 'Imported '.count($tabsToAppend).' '.(count($tabsToAppend) === 1 ? 'tab' : 'tabs'));

            return;
        }

        // Replace mode: guarantee unique slugs across imported tabs
        $finalTabs = [];
        foreach ($importedTabs as $tab) {
            $tab['id'] = $this->generateUniqueTabId($tab['id'] !== '' ? $tab['id'] : $tab['label'], $finalTabs);
            $finalTabs[] = $tab;
        }

        $explicit = count($finalTabs) > 1
            || ($importedSurface !== null && $importedSurface !== 'frosted')
            || ($finalTabs[0]['label'] !== self::DEFAULT_TAB_LABEL)
            || ($finalTabs[0]['icon'] !== null)
            || ($finalTabs[0]['description'] !== '')
            || (bool) $finalTabs[0]['show_date_filter'];

        $this->activeTab = $finalTabs[0]['id'];
        $this->persistTabs($finalTabs, $explicit, 'Dashboard imported', tabSurface: $importedSurface ?? $doc['tab_surface']);
    }

    /**
     * Filters and normalizes widgets from an imported JSON payload, rejecting unknown types
     * or unregistered custom widget classes and enforcing per-tab item limits.
     *
     * @param  list<array<string, mixed>>  $rawWidgets
     * @return list<array<string, mixed>>
     */
    protected function sanitizeImportedWidgets(array $rawWidgets): array
    {
        $allowedCustom = FilamentInsightsPlugin::get()->getWidgets();
        $clean = [];

        foreach (array_slice($rawWidgets, 0, self::MAX_IMPORT_WIDGETS_PER_TAB) as $widget) {
            $type = $widget['type'] ?? null;

            if (! is_string($type) || ! in_array($type, self::WIDGET_TYPES, true)) {
                continue;
            }

            if ($type === 'widget' && ! in_array($widget['widget'] ?? null, $allowedCustom, true)) {
                continue;
            }

            $clean[] = $this->normalizeWidget($widget);
        }

        return $clean;
    }

    /**
     * Reusable template gallery + primary data source fields shared by both
     * the "Templates" slide-over and the "+ New tab" composer.
     *
     * @return array<int, mixed>
     */
    protected function templateSelectionFields(): array
    {
        $templates = InsightTemplate::all();
        $scopeOptions = ['all' => 'All ('.count($templates).')'];
        $scopeCounts = [];

        foreach ($templates as $tpl) {
            $scope = (string) ($tpl['scope'] ?? 'Custom');
            $scopeCounts[$scope] = ($scopeCounts[$scope] ?? 0) + 1;
        }

        foreach ($scopeCounts as $scope => $count) {
            $scopeOptions[$scope] = "{$scope} ({$count})";
        }

        $filterByScope = static function (?string $scope) use ($templates): array {
            if ($scope === null || $scope === '' || $scope === 'all') {
                return $templates;
            }

            return array_filter(
                $templates,
                static fn (array $tpl): bool => ($tpl['scope'] ?? '') === $scope,
            );
        };

        $fields = [
            ToggleButtons::make('template_scope')
                ->label('Browse by type')
                ->options($scopeOptions)
                ->default('all')
                ->grouped()
                ->live()
                ->dehydrated(false)
                ->afterStateUpdated(function (?string $state, $get, $set) use ($filterByScope): void {
                    $matching = $filterByScope($state);
                    $current = (string) ($get('template') ?? '');

                    if ($matching !== [] && ! array_key_exists($current, $matching)) {
                        $set('template', array_key_first($matching));
                    }
                })
                ->columnSpanFull(),

            ToggleButtons::make('template')
                ->label('Choose a template')
                ->options(function ($get) use ($filterByScope): array {
                    $options = [];
                    foreach ($filterByScope(is_string($get('template_scope') ?? null) ? $get('template_scope') : 'all') as $id => $tpl) {
                        $options[$id] = $tpl['name'];
                    }

                    return $options;
                })
                ->icons(function ($get) use ($filterByScope): array {
                    $icons = [];
                    foreach ($filterByScope(is_string($get('template_scope') ?? null) ? $get('template_scope') : 'all') as $id => $tpl) {
                        $icons[$id] = $tpl['icon'];
                    }

                    return $icons;
                })
                ->extraAttributes(['class' => 'fi-insights-square-tiles fi-insights-template-tiles'])
                ->default(array_key_first($templates) ?? 'observatory')
                ->required()
                ->live()
                ->columnSpanFull(),

            Placeholder::make('template_summary')
                ->hiddenLabel()
                ->content(function ($get) use ($templates): HtmlString {
                    $tpl = $templates[(string) ($get('template') ?? '')] ?? null;

                    if ($tpl === null) {
                        return new HtmlString('');
                    }

                    $datePill = ! empty($tpl['recommends_date_filter'])
                        ? '<span style="font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.1rem 0.45rem; border-radius: 9999px; background: color-mix(in srgb, var(--primary-500, #229A6D) 18%, transparent); color: var(--primary-600, #1F6E50);">Includes date filter</span>'
                        : '';

                    return new HtmlString(
                        '<div style="padding: 0.75rem 0.95rem; border-radius: 0.65rem; border: 1px solid color-mix(in srgb, currentColor 14%, transparent); background: color-mix(in srgb, currentColor 4%, transparent); font-size: 0.84rem; line-height: 1.45;">'
                        .'<div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; margin-bottom: 0.25rem;">'
                        .'<strong>'.e($tpl['name']).'</strong>'
                        .'<span style="font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.1rem 0.45rem; border-radius: 9999px; background: color-mix(in srgb, currentColor 10%, transparent);">'.e($tpl['scope']).'</span>'
                        .$datePill
                        .'</div>'
                        .'<div style="opacity: 0.78;">'.e($tpl['description']).'</div>'
                        .'</div>'
                    );
                })
                ->columnSpanFull(),
        ];

        if (static::isMultiResource()) {
            $fields[] = Select::make('resource')
                ->label('Primary data source')
                ->helperText('Widgets in this template will automatically inspect and bind to this dataset.')
                ->options(static::getDataSources())
                ->in(array_keys(static::getFlatDataSources()))
                ->default(static::defaultWidgetResource())
                ->native(false)
                ->searchable()
                ->required()
                ->columnSpanFull();
        }

        return $fields;
    }

    /**
     * Form fields for the "Templates" slide-over gallery.
     *
     * @return array<int, mixed>
     */
    protected function templateFields(): array
    {
        $fields = $this->templateSelectionFields();
        $hasCurrentWidgets = filled($this->dashboardWidgets());

        $modeOptions = $hasCurrentWidgets
            ? [
                'append' => 'Add to current tab',
                'replace' => 'Replace current tab',
                'new_tab' => 'Create as new tab',
            ]
            : [
                'replace' => 'Apply to current tab',
                'new_tab' => 'Create as new tab',
            ];

        $modeIcons = $hasCurrentWidgets
            ? [
                'append' => 'heroicon-m-plus',
                'replace' => 'heroicon-m-arrow-path',
                'new_tab' => 'heroicon-m-folder-plus',
            ]
            : [
                'replace' => 'heroicon-m-sparkles',
                'new_tab' => 'heroicon-m-folder-plus',
            ];

        $fields[] = ToggleButtons::make('mode')
            ->label('Where to apply')
            ->options($modeOptions)
            ->icons($modeIcons)
            ->helperText('Add keeps existing widgets, Replace clears this tab first, or spin up a fresh tab at the top.')
            ->default($hasCurrentWidgets ? 'append' : 'replace')
            ->grouped()
            ->live()
            ->required()
            ->columnSpanFull();

        $fields[] = TextInput::make('new_tab_label')
            ->label('New tab name (optional)')
            ->placeholder('Defaults to the template name')
            ->maxLength(40)
            ->visible(fn ($get): bool => ($get('mode') ?? null) === 'new_tab')
            ->columnSpanFull();

        return $fields;
    }

    /**
     * Form fields for the dedicated "Add section" slide-over.
     *
     * @return array<int, mixed>
     */
    protected function sectionOnlyFields(): array
    {
        $hasWidgets = filled($this->dashboardWidgets());

        return [
            TextInput::make('label')
                ->label('Section title')
                ->placeholder('e.g., Overview, Operations, Activity')
                ->required()
                ->maxLength(80),

            TextInput::make('description')
                ->label('Short description (optional)')
                ->placeholder('Explain what the widgets in this section show')
                ->maxLength(200),

            Select::make('icon')
                ->label('Icon (optional)')
                ->options(InsightStat::ICONS)
                ->in(array_keys(InsightStat::ICONS))
                ->native(false)
                ->searchable()
                ->placeholder('No icon'),

            ToggleButtons::make('color')
                ->label('Accent color')
                ->helperText('Optional subtle accent for the section icon and divider.')
                ->options(InsightStat::COLORS)
                ->colors([
                    'primary' => 'primary',
                    'info' => 'info',
                    'success' => 'success',
                    'warning' => 'warning',
                    'danger' => 'danger',
                    'gray' => 'gray',
                ])
                ->inline(),

            ToggleButtons::make('align')
                ->label('Horizontal alignment')
                ->options(self::ALIGNS)
                ->default('left')
                ->grouped(),

            ToggleButtons::make('vpadding')
                ->label('Vertical padding')
                ->helperText('Adjusts top and bottom spacing only (never affects horizontal width).')
                ->options(self::VPADDINGS)
                ->default('default')
                ->grouped(),

            ToggleButtons::make('divider')
                ->label('Horizontal line')
                ->helperText('Optional hairline divider above or below the section heading.')
                ->options(self::SECTION_DIVIDERS)
                ->default('none')
                ->grouped()
                ->live(),

            ToggleButtons::make('divider_weight')
                ->label('Line thickness')
                ->options(self::SECTION_DIVIDER_WEIGHTS)
                ->default('thin')
                ->grouped()
                ->visible(fn ($get): bool => ($get('divider') ?? 'none') !== 'none'),

            Toggle::make('collapsible')
                ->label('Allow viewers to collapse this section')
                ->default(false)
                ->live(),

            Toggle::make('collapsed')
                ->label('Start collapsed by default')
                ->default(false)
                ->visible(fn ($get): bool => (bool) $get('collapsible')),

            ToggleButtons::make('placement')
                ->label('Place section at')
                ->helperText('Bottom starts an empty section you can drag widgets into; Top wraps existing widgets.')
                ->options([
                    'top' => 'Top of dashboard',
                    'bottom' => 'Bottom of dashboard',
                ])
                ->default('bottom')
                ->grouped()
                ->visible($hasWidgets),
        ];
    }

    /**
     * Optional "Section" picker shown inside "Add widget" and "Edit widget" when sections exist.
     *
     * @return array<int, mixed>
     */
    protected function sectionPlacementFields(bool $forEdit = false): array
    {
        $fields = [];

        if ($forEdit) {
            $tabs = $this->dashboardTabs();

            if (count($tabs) > 1) {
                $tabOptions = [];
                foreach ($tabs as $tab) {
                    $tabOptions[$tab['id']] = $tab['label'];
                }

                $fields[] = Select::make('tab_id')
                    ->label('Tab / Page')
                    ->options($tabOptions)
                    ->native(false)
                    ->helperText('Move this item to another dashboard tab.')
                    ->columnSpanFull();
            }
        }

        $sections = $this->sectionOptions();

        if ($sections !== []) {
            $fields[] = Select::make('section_key')
                ->label($forEdit ? 'Section' : 'Place in section')
                ->options($sections)
                ->native(false)
                ->placeholder($forEdit ? 'None (outside sections)' : 'End of dashboard')
                ->helperText($forEdit
                    ? 'Move this widget into a section, or leave empty to place it outside sections.'
                    : 'Drops the new widget directly inside the chosen section.')
                ->visible(fn ($get): bool => $get('type') !== 'section')
                ->columnSpanFull();
        }

        return $fields;
    }

    /**
     * Quick-start template pills shown in the "Add widget" slide-over.
     *
     * @return array<int, mixed>
     */
    protected function quickStartFields(): array
    {
        return [
            ToggleButtons::make('preset')
                ->label('Quick start')
                ->helperText('Pick a starting template to pre-fill sensible defaults for the selected data source.')
                ->options(function ($get): array {
                    $insights = $this->insightQueryFor($get('resource'));
                    $dates = $insights?->options('date') ?? [];
                    $groups = $insights?->options('group') ?? [];
                    $displayCols = $insights?->options('display', includeRelated: false) ?? [];

                    return array_filter([
                        'kpi' => 'KPI Counter',
                        'trend' => array_key_first($dates) ? 'Trend over time' : null,
                        'breakdown' => array_key_first($groups) ? 'Top breakdown' : null,
                        'share' => array_key_first($groups) ? 'Proportional split' : null,
                        'table' => $displayCols !== [] ? 'Records table' : null,
                    ]);
                })
                ->icons([
                    'kpi' => 'heroicon-m-hashtag',
                    'trend' => 'heroicon-m-presentation-chart-line',
                    'breakdown' => 'heroicon-m-chart-bar',
                    'share' => 'heroicon-m-chart-pie',
                    'table' => 'heroicon-m-table-cells',
                ])
                ->inline()
                ->dehydrated(false)
                ->live()
                ->visible(fn ($get): bool => in_array($get('type') ?? 'stat', ['stat', 'chart', 'table'], true))
                ->afterStateUpdated(function (?string $state, $get, $set): void {
                    if ($state === null) {
                        return;
                    }

                    $resource = $this->resolveFormResource($get('resource'));
                    $insights = $this->insightQueryFor($resource);

                    if ($resource === null || $insights === null) {
                        return;
                    }

                    $dates = $insights->options('date');
                    $groups = $insights->options('group');
                    $firstDate = array_key_first($dates);
                    $firstGroup = array_key_first($groups);
                    $flatSources = static::getFlatDataSources();
                    $modelPlural = $flatSources[$resource] ?? (
                        is_subclass_of($resource, \Filament\Resources\Resource::class)
                            ? Str::ucfirst($resource::getPluralModelLabel())
                            : Str::plural(Str::headline(class_basename($resource)))
                    );
                    $hasLabel = filled($get('label'));

                    match ($state) {
                        'kpi' => (function () use ($set, $modelPlural, $hasLabel): void {
                            $set('type', 'stat');
                            $set('span', 3);
                            $set('aggregate', 'count');
                            $set('date_column', null);
                            $set('range', null);
                            $set('icon', 'heroicon-m-chart-bar');
                            if (! $hasLabel) {
                                $set('label', "Total {$modelPlural}");
                            }
                        })(),
                        'trend' => (function () use ($set, $firstDate, $modelPlural, $hasLabel): void {
                            $set('type', 'chart');
                            $set('chart', 'line');
                            $set('span', 8);
                            $set('aggregate', 'count');
                            $set('group_by', '@day');
                            $set('date_column', $firstDate);
                            $set('range', '30');
                            if (! $hasLabel) {
                                $set('label', "{$modelPlural} per Day");
                            }
                        })(),
                        'breakdown' => (function () use ($set, $firstGroup, $groups, $modelPlural, $hasLabel): void {
                            $set('type', 'chart');
                            $set('chart', 'bar');
                            $set('span', 6);
                            $set('aggregate', 'count');
                            $set('group_by', $firstGroup);
                            $set('limit', 10);
                            if (! $hasLabel && $firstGroup !== null) {
                                $set('label', "{$modelPlural} by {$groups[$firstGroup]}");
                            }
                        })(),
                        'share' => (function () use ($set, $firstGroup, $groups, $modelPlural, $hasLabel): void {
                            $set('type', 'chart');
                            $set('chart', 'doughnut');
                            $set('span', 6);
                            $set('aggregate', 'count');
                            $set('group_by', $firstGroup);
                            $set('limit', 8);
                            if (! $hasLabel && $firstGroup !== null) {
                                $set('label', "{$modelPlural} by {$groups[$firstGroup]}");
                            }
                        })(),
                        'table' => (function () use ($set, $insights, $modelPlural, $hasLabel): void {
                            $set('type', 'table');
                            $set('table_mode', 'records');
                            $set('span', 12);
                            $set('columns', $insights->defaultDisplayColumns(4));
                            $set('sort_by', null);
                            $set('sort_direction', 'desc');
                            $set('limit', 10);
                            $set('searchable', true);
                            if (! $hasLabel) {
                                $set('label', "{$modelPlural} List");
                            }
                        })(),
                        default => null,
                    };
                })
                ->columnSpanFull(),
        ];
    }

    /**
     * @return array<int, mixed>
     */
    protected function widgetFields(
        bool $includeSection = false,
        bool $includeQuickStart = false,
        bool $includeSectionPlacement = false,
        bool $forEdit = false,
        bool $groupedInSections = false,
    ): array {
        $timeline = ['@hour' => 'Hour', '@day' => 'Day', '@month' => 'Month', '@year' => 'Year'];
        $custom = collect(FilamentInsightsPlugin::get()->getWidgets())
            ->mapWithKeys(fn (string $widget): array => [$widget => Str::headline(class_basename($widget))])
            ->all();

        $currency = FilamentInsightsPlugin::get()->getCurrency();
        $multiResource = static::isMultiResource();
        $dataSources = static::getDataSources();
        $flatDataSources = static::getFlatDataSources();
        $defaultResource = static::defaultWidgetResource();

        $isData = fn ($get): bool => in_array($get('type') ?? 'stat', ['stat', 'chart', 'table'], true);
        $isStat = fn ($get): bool => ($get('type') ?? 'stat') === 'stat';
        $isChart = fn ($get): bool => $get('type') === 'chart';
        $isTable = fn ($get): bool => $get('type') === 'table';
        $isHero = fn ($get): bool => $get('type') === 'hero';
        $isNote = fn ($get): bool => $get('type') === 'note';
        $isEditorial = fn ($get): bool => $isHero($get) || $isNote($get);
        $isRecordsTable = fn ($get): bool => $isTable($get) && ($get('table_mode') ?? 'records') !== 'summary';
        $isSummaryTable = fn ($get): bool => $isTable($get) && ($get('table_mode') ?? 'records') === 'summary';
        $isMetric = fn ($get): bool => in_array($get('type') ?? 'stat', ['stat', 'chart'], true) || $isSummaryTable($get);
        $isGrouped = fn ($get): bool => $isChart($get) || $isSummaryTable($get);
        $isSection = fn ($get): bool => $get('type') === 'section';
        $isTimeline = fn ($get): bool => str_starts_with((string) $get('group_by'), '@');
        $isMultiColorChart = fn ($get): bool => $isChart($get) && in_array($get('chart'), ['pie', 'doughnut', 'stacked_bar', 'cards'], true);
        $isStackedChart = fn ($get): bool => $isChart($get) && $get('chart') === 'stacked_bar';
        $needsColumn = fn ($get): bool => $isMetric($get) && ($get('aggregate') ?? 'count') !== 'count';
        $isNumericAggregate = fn ($get): bool => $isMetric($get) && in_array($get('aggregate'), ['sum', 'avg', 'min', 'max'], true);

        $previewField = Placeholder::make('preview')
            ->hiddenLabel()
            ->content(fn ($get): HtmlString => $this->renderPreview($get, $timeline, $custom))
            ->columnSpanFull();

        $basicsFields = [
            ToggleButtons::make('type')
                ->label('Widget type')
                ->options(array_filter([
                    'stat' => 'KPI Stat',
                    'chart' => 'Chart',
                    'table' => 'Table',
                    'hero' => 'Hero / Header',
                    'note' => 'Note / Footer',
                    'section' => $includeSection ? 'Section' : null,
                    'widget' => $custom ? 'Custom widget' : null,
                ]))
                ->icons([
                    'stat' => 'heroicon-m-hashtag',
                    'chart' => 'heroicon-m-chart-bar',
                    'table' => 'heroicon-m-table-cells',
                    'hero' => 'heroicon-m-sparkles',
                    'note' => 'heroicon-m-document-text',
                    'section' => 'heroicon-m-rectangle-group',
                    'widget' => 'heroicon-m-puzzle-piece',
                ])
                ->default('stat')
                ->extraAttributes(['class' => 'fi-insights-square-tiles fi-insights-type-tiles'])
                ->required()
                ->live()
                ->afterStateUpdated(function (?string $state, $get, $set): void {
                    if ($state === 'table' && blank($get('table_mode'))) {
                        $set('table_mode', 'records');
                    }

                    if ($state === 'chart' && $get('show_insight') === null) {
                        $set('show_insight', true);
                    }

                    if ($state === 'hero') {
                        $set('span', 12);
                        if (blank($get('variant'))) {
                            $set('variant', 'banner');
                        }
                        if (blank($get('surface')) || $get('surface') === 'solid') {
                            $set('surface', 'transparent');
                        }
                    }

                    if ($state === 'note') {
                        $set('span', 12);
                        if (blank($get('note_style'))) {
                            $set('note_style', 'callout');
                        }
                    }
                })
                ->columnSpanFull(),
        ];

        if ($multiResource) {
            $basicsFields[] = Select::make('resource')
                ->label('Data source')
                ->helperText('Choose which dataset this widget should analyze.')
                ->options($dataSources)
                ->in(array_keys($flatDataSources))
                ->default($defaultResource)
                ->native(false)
                ->searchable()
                ->required()
                ->live()
                ->afterStateUpdated(function ($set): void {
                    $set('preset', null);
                    $set('aggregate', 'count');
                    $set('column', null);
                    $set('columns', []);
                    $set('sort_by', null);
                    $set('group_by', null);
                    $set('stack_by', null);
                    $set('date_column', null);
                    $set('range', null);
                    $set('filters', []);
                })
                ->visible($isData)
                ->columnSpanFull();
        }

        if ($includeQuickStart) {
            $basicsFields = [...$basicsFields, ...$this->quickStartFields()];
        }

        $basicsFields = [
            ...$basicsFields,

            ToggleButtons::make('variant')
                ->label('Banner layout')
                ->options(InsightHero::VARIANTS)
                ->default('banner')
                ->grouped()
                ->live()
                ->visible($isHero)
                ->columnSpanFull(),

            ToggleButtons::make('size')
                ->label('Text size')
                ->helperText('Scales headline, subtitle, and metric typography horizontally with widget width.')
                ->options(InsightHero::SIZES)
                ->default('md')
                ->grouped()
                ->visible($isHero)
                ->columnSpanFull(),

            ToggleButtons::make('note_style')
                ->label('Note style')
                ->options(InsightNote::STYLES)
                ->default('callout')
                ->grouped()
                ->live()
                ->afterStateUpdated(function (?string $state, $set): void {
                    if ($state === 'subheader') {
                        $set('surface', 'transparent');
                    } elseif ($state === 'callout') {
                        $set('surface', 'solid');
                    }
                })
                ->visible($isNote)
                ->columnSpanFull(),

            TextInput::make('eyebrow')
                ->label(fn ($get): string => $isHero($get) ? 'Eyebrow badge (optional)' : 'Eyebrow label (optional)')
                ->placeholder(fn ($get): string => $isHero($get) ? 'e.g., Live Dashboard' : 'e.g., Methodology')
                ->maxLength(60)
                ->visible(fn ($get): bool => $isHero($get) || ($isNote($get) && ($get('note_style') ?? 'callout') !== 'footer'))
                ->columnSpanFull(),

            TextInput::make('label')
                ->label(fn ($get): string => match (true) {
                    $isSection($get) => 'Section title',
                    $isHero($get) => 'Headline',
                    $isNote($get) && ($get('note_style') ?? 'callout') === 'footer' => 'Prefix title (optional)',
                    $isNote($get) => 'Heading',
                    default => 'Title',
                })
                ->placeholder(fn ($get): string => match (true) {
                    $isSection($get) => 'e.g., Overview',
                    $isHero($get) => 'e.g., Performance Data Observatory',
                    $isNote($get) && ($get('note_style') ?? 'callout') === 'footer' => 'e.g., Data Source',
                    $isNote($get) => 'e.g., Key Highlights',
                    default => 'e.g., Total active records',
                })
                ->helperText(fn ($get): string => match (true) {
                    $isSection($get) => 'Heading shown above this group of widgets.',
                    $isHero($get) => 'Main display title shown in the hero banner or page header.',
                    $isNote($get) => 'Bold title for this note, sub-header, or optional footer label.',
                    default => 'Shown at the top of the card.',
                })
                ->required(fn ($get): bool => ! ($isNote($get) && ($get('note_style') ?? 'callout') === 'footer'))
                ->maxLength(120)
                ->live(onBlur: true)
                ->columnSpanFull(),

            TextInput::make('highlight')
                ->label('Accent phrase (optional)')
                ->placeholder('e.g., Performance')
                ->helperText('Optional word or phrase from your headline to highlight in the accent color.')
                ->maxLength(60)
                ->visible(fn ($get): bool => $isHero($get) && ($get('variant') ?? 'banner') !== 'header')
                ->columnSpanFull(),

            TextInput::make('description')
                ->label(fn ($get): string => match (true) {
                    $isSection($get) => 'Short description (optional)',
                    $isHero($get) => 'Lead description (optional)',
                    default => 'Subtitle / note (optional)',
                })
                ->placeholder(fn ($get): string => match (true) {
                    $isSection($get) => 'Explain what the widgets in this section cover',
                    $isHero($get) => 'Short summary explaining what this dashboard tracks',
                    default => 'Optional note for viewers, e.g., Active records only',
                })
                ->maxLength(260)
                ->visible(fn ($get): bool => $isData($get) || $isSection($get) || $isHero($get))
                ->columnSpanFull(),

            Textarea::make('body')
                ->label(fn ($get): string => ($get('note_style') ?? 'callout') === 'footer' ? 'Footer / footnote text' : 'Body text')
                ->placeholder(fn ($get): string => ($get('note_style') ?? 'callout') === 'footer'
                    ? 'e.g., Metrics update live from verified operational records.'
                    : 'Write a short explanation, context, or key takeaway...')
                ->rows(3)
                ->maxLength(1000)
                ->required(fn ($get): bool => $isNote($get) && ($get('note_style') ?? 'callout') === 'footer')
                ->visible($isNote)
                ->columnSpanFull(),

            Repeater::make('metrics')
                ->label('Inline KPI highlights (optional)')
                ->helperText('Show up to 4 quick totals right inside the hero banner.')
                ->schema([
                    ToggleButtons::make('source')
                        ->label('Value source')
                        ->options([
                            'model' => 'Live record count',
                            'custom' => 'Custom value',
                        ])
                        ->default('model')
                        ->grouped()
                        ->live()
                        ->columnSpanFull(),

                    Select::make('resource')
                        ->label('Data source')
                        ->options($dataSources)
                        ->in(array_keys($flatDataSources))
                        ->default($defaultResource)
                        ->native(false)
                        ->searchable()
                        ->required()
                        ->visible(fn ($get): bool => ($get('source') ?? 'model') === 'model'),

                    TextInput::make('value')
                        ->label('Value')
                        ->placeholder('e.g., 95.1%')
                        ->maxLength(40)
                        ->required()
                        ->visible(fn ($get): bool => ($get('source') ?? 'model') !== 'model'),

                    TextInput::make('label')
                        ->label('Caption')
                        ->placeholder('e.g., Total Records')
                        ->maxLength(50)
                        ->required(),
                ])
                ->columns(['default' => 1, 'sm' => 2])
                ->maxItems(4)
                ->defaultItems(0)
                ->addActionLabel('Add inline metric')
                ->visible(fn ($get): bool => $isHero($get) && ($get('variant') ?? 'banner') !== 'header')
                ->columnSpanFull(),

            Repeater::make('cards')
                ->label('Right-side highlight cards (optional)')
                ->helperText('Display up to 4 quick summary or navigation cards beside the hero copy.')
                ->schema([
                    Select::make('icon')
                        ->label('Icon')
                        ->options(InsightStat::ICONS)
                        ->in(array_keys(InsightStat::ICONS))
                        ->default('heroicon-m-sparkles')
                        ->native(false)
                        ->searchable(),

                    TextInput::make('title')
                        ->label('Title')
                        ->placeholder('e.g., Overview')
                        ->maxLength(60)
                        ->required(),

                    TextInput::make('subtitle')
                        ->label('Subtitle (optional)')
                        ->placeholder('e.g., Latest operational snapshot')
                        ->maxLength(100),

                    TextInput::make('url')
                        ->label('Link or section anchor (optional)')
                        ->placeholder('e.g., #section-overview or /insights')
                        ->maxLength(255),
                ])
                ->columns(['default' => 1, 'sm' => 2])
                ->maxItems(4)
                ->defaultItems(0)
                ->addActionLabel('Add highlight card')
                ->visible(fn ($get): bool => $isHero($get) && ($get('variant') ?? 'banner') === 'split')
                ->columnSpanFull(),

            Toggle::make('collapsible')
                ->label('Allow viewers to collapse this section')
                ->default(false)
                ->live()
                ->visible($isSection),

            Toggle::make('collapsed')
                ->label('Start collapsed by default')
                ->default(false)
                ->visible(fn ($get): bool => $isSection($get) && (bool) $get('collapsible')),

            Select::make('widget')
                ->label('Custom widget')
                ->options($custom)
                ->native(false)
                ->searchable()
                ->required()
                ->live()
                ->visible(fn ($get): bool => $get('type') === 'widget')
                ->columnSpanFull(),
        ];

        $dataFields = [
            ToggleButtons::make('table_mode')
                ->label('Table style')
                ->options([
                    'records' => 'Records list',
                    'summary' => 'Grouped summary',
                ])
                ->icons([
                    'records' => 'heroicon-m-list-bullet',
                    'summary' => 'heroicon-m-calculator',
                ])
                ->helperText(fn ($get): string => ($get('table_mode') ?? 'records') === 'summary'
                    ? 'Group rows by a field (e.g., Category or Office) and calculate counts, sums, or averages.'
                    : 'Display individual records with the columns you choose.')
                ->default('records')
                ->grouped()
                ->live()
                ->visible($isTable)
                ->columnSpanFull(),

            Select::make('columns')
                ->label('Columns to display')
                ->options(fn ($get): array => $this->insightQueryFor($get('resource'))?->groupedOptions('display', includeRelated: false) ?? [])
                ->in(fn ($get): array => array_keys($this->insightQueryFor($get('resource'))?->options('display', includeRelated: false) ?? []))
                ->multiple()
                ->minItems(1)
                ->maxItems(8)
                ->native(false)
                ->searchable()
                ->placeholder('Pick 1–8 columns to show in this table...')
                ->helperText('Columns appear in the order you pick them. Linked fields automatically show names instead of IDs.')
                ->required()
                ->live()
                ->visible($isRecordsTable)
                ->columnSpanFull(),

            Select::make('sort_by')
                ->label('Sort by (optional)')
                ->options(fn ($get): array => $this->insightQueryFor($get('resource'))?->groupedOptions('display', includeRelated: false) ?? [])
                ->in(fn ($get): array => array_keys($this->insightQueryFor($get('resource'))?->options('display', includeRelated: false) ?? []))
                ->native(false)
                ->searchable()
                ->placeholder('Default (newest first)')
                ->live()
                ->visible($isRecordsTable),

            ToggleButtons::make('sort_direction')
                ->label('Sort order')
                ->options([
                    'desc' => 'Newest / Highest',
                    'asc' => 'Oldest / Lowest',
                ])
                ->default('desc')
                ->grouped()
                ->live()
                ->visible(fn ($get): bool => $isRecordsTable($get) && filled($get('sort_by'))),

            Toggle::make('searchable')
                ->label('Allow viewers to search rows')
                ->helperText('Adds a quick search box at the top of the table card.')
                ->default(true)
                ->visible($isRecordsTable)
                ->columnSpanFull(),

            Select::make('aggregate')
                ->label('What to measure')
                ->options(function ($get): array {
                    $relatedCounts = $this->insightQueryFor($get('resource'))?->options('related_count') ?? [];

                    return $relatedCounts === []
                        ? array_diff_key(InsightQuery::AGGREGATES, ['related_count' => true])
                        : InsightQuery::AGGREGATES;
                })
                ->in(function ($get): array {
                    $relatedCounts = $this->insightQueryFor($get('resource'))?->options('related_count') ?? [];
                    $aggregates = $relatedCounts === []
                        ? array_diff_key(InsightQuery::AGGREGATES, ['related_count' => true])
                        : InsightQuery::AGGREGATES;

                    return array_keys($aggregates);
                })
                ->default('count')
                ->native(false)
                ->required()
                ->live()
                ->afterStateUpdated(function (?string $state, $get, $set): void {
                    $insights = $this->insightQueryFor($get('resource'));
                    $numeric = $insights?->options('numeric') ?? [];
                    $distinct = $insights?->options('distinct') ?? [];
                    $relatedCounts = $insights?->options('related_count') ?? [];
                    $current = (string) $get('column');

                    if ($state === 'count') {
                        $set('column', null);
                    } elseif ($state === 'related_count' && ! array_key_exists($current, $relatedCounts)) {
                        $set('column', null);
                    } elseif ($state === 'count_distinct' && ! array_key_exists($current, $distinct)) {
                        $set('column', null);
                    } elseif (in_array($state, ['sum', 'avg', 'min', 'max'], true) && ! array_key_exists($current, $numeric)) {
                        $set('column', null);
                    }
                })
                ->visible($isMetric),

            Select::make('column')
                ->label(fn ($get): string => $get('aggregate') === 'related_count' ? 'Related records' : 'Field to measure')
                ->options(function ($get): array {
                    $insights = $this->insightQueryFor($get('resource'));

                    return match ($get('aggregate')) {
                        'related_count' => $insights?->options('related_count') ?? [],
                        'count_distinct' => $insights?->groupedOptions('distinct', includeRelated: false) ?? [],
                        default => $insights?->groupedOptions('numeric', includeRelated: false) ?? [],
                    };
                })
                // Selects don't reject values outside their options; these reach SQL, so say it outright.
                ->in(function ($get): array {
                    $insights = $this->insightQueryFor($get('resource'));

                    return array_keys(match ($get('aggregate')) {
                        'related_count' => $insights?->options('related_count') ?? [],
                        'count_distinct' => $insights?->options('distinct') ?? [],
                        default => $insights?->options('numeric') ?? [],
                    });
                })
                ->native(false)
                ->searchable()
                ->placeholder(fn ($get): string => $get('aggregate') === 'related_count' ? 'Pick a related list...' : 'Pick a field...')
                ->helperText(fn ($get): string => match ($get('aggregate')) {
                    'related_count' => 'Counts linked child items across each matching record or group.',
                    'count_distinct' => 'Counts how many unique values appear in this field.',
                    default => 'Numeric field to calculate.',
                })
                ->required()
                ->live()
                ->visible($needsColumn),

            ToggleButtons::make('format')
                ->label('Number format')
                ->options(['number' => 'Number', 'money' => "Money ({$currency})"])
                ->default('number')
                ->grouped()
                ->live()
                ->visible(fn ($get): bool => filled($currency) && $isNumericAggregate($get)),

            ToggleButtons::make('chart')
                ->label('Chart style')
                ->options(self::CHART_STYLES)
                ->icons([
                    'bar' => 'heroicon-m-chart-bar',
                    'horizontal_bar' => 'heroicon-m-bars-3-bottom-left',
                    'stacked_bar' => 'heroicon-m-chart-bar-square',
                    'line' => 'heroicon-m-presentation-chart-line',
                    'area' => 'heroicon-m-arrow-trending-up',
                    'doughnut' => 'heroicon-m-circle-stack',
                    'pie' => 'heroicon-m-chart-pie',
                    'distribution' => 'heroicon-m-queue-list',
                    'cards' => 'heroicon-m-squares-2x2',
                ])
                ->default('bar')
                ->extraAttributes(['class' => 'fi-insights-square-tiles'])
                ->required()
                ->live()
                ->visible($isChart)
                ->columnSpanFull(),

            Select::make('group_by')
                ->label(fn ($get): string => $isSummaryTable($get) ? 'Group rows by' : 'Break down by')
                ->options(function ($get) use ($timeline): array {
                    $insights = $this->insightQueryFor($get('resource'));
                    $groupsGrouped = $insights?->groupedOptions('group', includeRelated: false) ?? [];

                    return $groupsGrouped !== [] && is_array(reset($groupsGrouped))
                        ? ['By time period' => $timeline, ...$groupsGrouped]
                        : ['By time period' => $timeline, 'By field' => $groupsGrouped];
                })
                ->in(function ($get) use ($timeline): array {
                    $groups = $this->insightQueryFor($get('resource'))?->options('group') ?? [];

                    return [...array_keys($timeline), ...array_keys($groups)];
                })
                ->native(false)
                ->searchable()
                ->placeholder('Pick a time unit or field...')
                ->helperText('Choose a time unit for trends, or a field to compare categories.')
                ->required()
                ->live()
                ->visible($isGrouped),

            Select::make('stack_by')
                ->label('Stack by')
                ->options(fn ($get): array => $this->insightQueryFor($get('resource'))?->groupedOptions('group', includeRelated: false) ?? [])
                ->in(fn ($get): array => array_keys($this->insightQueryFor($get('resource'))?->options('group') ?? []))
                ->native(false)
                ->searchable()
                ->placeholder('Pick a field to stack segments by...')
                ->helperText('Splits each bar into color-coded stacked segments.')
                ->required()
                ->live()
                ->visible($isStackedChart),

            TextInput::make('limit')
                ->label(fn ($get): string => $isRecordsTable($get) ? 'Rows to show (optional)' : 'Maximum items (optional)')
                ->placeholder('All')
                ->helperText(fn ($get): string => $isRecordsTable($get)
                    ? 'Leave blank to show up to 100 rows, or enter a custom limit.'
                    : 'Leave blank to show all groups, or enter a top-N limit.')
                ->numeric()
                ->minValue(1)
                ->maxValue(200)
                ->nullable()
                ->live(onBlur: true)
                ->visible(fn ($get): bool => $isRecordsTable($get) || ($isGrouped($get) && filled($get('group_by')) && ! $isTimeline($get))),

            Toggle::make('show_total')
                ->label('Show total row')
                ->helperText('Displays a summary Total row at the bottom of the grouped table.')
                ->default(true)
                ->visible(fn ($get): bool => $isSummaryTable($get) && in_array($get('aggregate'), ['count', 'related_count', 'sum', null, ''], true)),

            Select::make('date_column')
                ->label('Date field')
                ->options(fn ($get): array => $this->insightQueryFor($get('resource'))?->groupedOptions('date', includeRelated: false) ?? [])
                ->in(fn ($get): array => array_keys($this->insightQueryFor($get('resource'))?->options('date') ?? []))
                ->native(false)
                ->searchable()
                ->placeholder('None (all time)')
                ->helperText('Optional: pick a date field to filter by time period or plot trends.')
                ->required(fn ($get): bool => $isGrouped($get) && $isTimeline($get))
                ->live()
                ->afterStateUpdated(function (?string $state, $set): void {
                    if (blank($state)) {
                        $set('range', null);
                    }
                })
                ->visible($isData),

            Select::make('range')
                ->label('Time period')
                ->options(['all' => 'All time (no limit)', ...InsightQuery::RANGES])
                ->in(['all', ...array_keys(InsightQuery::RANGES)])
                ->default('all')
                ->native(false)
                ->placeholder('All time (no limit)')
                ->helperText(fn ($get): string => $isStat($get)
                    ? 'Pick a window to add a % comparison and sparkline, or choose All time to remove day limits.'
                    : 'Limits the widget to this window, or choose All time to include all dates.')
                ->live()
                ->visible(fn ($get): bool => $isData($get) && filled($get('date_column'))),

            Repeater::make('filters')
                ->label('Filters (optional)')
                ->helperText('Only include records matching all conditions below.')
                ->schema($this->filterFields())
                ->columns(['default' => 1, 'sm' => 3])
                ->defaultItems(0)
                ->addActionLabel('Add filter')
                ->visible($isData)
                ->columnSpanFull(),
        ];

        $layoutFields = [
            ToggleButtons::make('span')
                ->label('Card width')
                ->options(self::SPANS)
                ->default(6)
                ->grouped()
                ->required()
                ->live()
                ->visible(fn ($get): bool => ! $isSection($get))
                ->columnSpanFull(),

            ToggleButtons::make('surface')
                ->label('Card background')
                ->helperText('Make the card translucent or fully transparent without fading text or charts.')
                ->options(self::SURFACES)
                ->default('solid')
                ->grouped()
                ->visible(fn ($get): bool => ! $isSection($get))
                ->columnSpanFull(),

            ToggleButtons::make('padding')
                ->label('Widget padding')
                ->helperText('Adjust outer spacing around the widget itself without changing inner data spacing.')
                ->options(self::PADDINGS)
                ->default('default')
                ->grouped()
                ->visible(fn ($get): bool => ! $isSection($get))
                ->columnSpanFull(),

            ToggleButtons::make('vpadding')
                ->label('Vertical padding')
                ->helperText('Adjusts top and bottom spacing only (never affects horizontal width).')
                ->options(self::VPADDINGS)
                ->default('default')
                ->grouped()
                ->columnSpanFull(),

            ToggleButtons::make('divider')
                ->label('Horizontal line')
                ->helperText('Optional hairline divider above or below the section heading.')
                ->options(self::SECTION_DIVIDERS)
                ->default('none')
                ->grouped()
                ->live()
                ->visible($isSection)
                ->columnSpanFull(),

            ToggleButtons::make('divider_weight')
                ->label('Line thickness')
                ->options(self::SECTION_DIVIDER_WEIGHTS)
                ->default('thin')
                ->grouped()
                ->visible(fn ($get): bool => $isSection($get) && ($get('divider') ?? 'none') !== 'none')
                ->columnSpanFull(),

            ToggleButtons::make('height')
                ->label('Widget height')
                ->helperText('Match vertical proportions across side-by-side charts and tables.')
                ->options(self::HEIGHTS)
                ->default('default')
                ->grouped()
                ->visible(fn ($get): bool => in_array($get('type') ?? null, ['chart', 'table'], true))
                ->columnSpanFull(),

            ToggleButtons::make('border')
                ->label('Border style')
                ->options(self::BORDERS)
                ->default('default')
                ->grouped()
                ->visible(fn ($get): bool => ! $isSection($get))
                ->columnSpanFull(),

            ToggleButtons::make('radius')
                ->label('Corner radius')
                ->options(self::RADII)
                ->default('default')
                ->grouped()
                ->visible(fn ($get): bool => ! $isSection($get))
                ->columnSpanFull(),

            ToggleButtons::make('align')
                ->label('Horizontal alignment')
                ->options(self::ALIGNS)
                ->icons([
                    'left' => 'heroicon-m-bars-3-bottom-left',
                    'center' => 'heroicon-m-bars-3',
                    'right' => 'heroicon-m-bars-3-bottom-right',
                ])
                ->default('left')
                ->grouped(),

            ToggleButtons::make('valign')
                ->label('Vertical alignment')
                ->helperText('Align content vertically when paired side-by-side with taller widgets.')
                ->options(self::VALIGNS)
                ->default('top')
                ->grouped()
                ->visible(fn ($get): bool => ! $isSection($get)),

            Select::make('palette')
                ->label('Chart color palette')
                ->helperText('Curated color theme for multi-series charts, donuts, and metric cards.')
                ->options(InsightChart::PALETTE_LABELS)
                ->default('default')
                ->native(false)
                ->visible(fn ($get): bool => ($get('type') ?? null) === 'chart')
                ->columnSpanFull(),

            ...($includeSectionPlacement ? $this->sectionPlacementFields(forEdit: $forEdit) : []),

            ToggleButtons::make('color')
                ->label('Accent color')
                ->helperText('Leave unselected for automatic coloring.')
                ->options(InsightStat::COLORS)
                ->colors([
                    'primary' => 'primary',
                    'info' => 'info',
                    'success' => 'success',
                    'warning' => 'warning',
                    'danger' => 'danger',
                    'gray' => 'gray',
                ])
                ->inline()
                ->live()
                ->visible(fn ($get): bool => ($isData($get) && ! $isMultiColorChart($get)) || $isSection($get) || $isEditorial($get))
                ->columnSpanFull(),

            Select::make('icon')
                ->label('Icon (optional)')
                ->options(InsightStat::ICONS)
                ->in(array_keys(InsightStat::ICONS))
                ->native(false)
                ->searchable()
                ->placeholder('No icon')
                ->visible(fn ($get): bool => $isStat($get) || $isSection($get) || $isNote($get))
                ->columnSpanFull(),

            Toggle::make('show_insight')
                ->label('Show lead insight caption')
                ->helperText('Displays a short summary sentence below the chart highlighting the leading group.')
                ->default(true)
                ->visible($isChart)
                ->columnSpanFull(),

            Toggle::make('show_period')
                ->label('Show time period caption on card')
                ->helperText('Turn off to hide labels like "Last 30 days" or "All time" on the widget card.')
                ->default(true)
                ->visible($isData)
                ->columnSpanFull(),

            Toggle::make('show_filters')
                ->label('Show active filter summary on card')
                ->helperText('Hidden by default to keep cards clean. Turn on to display filter rules below the title.')
                ->default(false)
                ->visible(fn ($get): bool => $isData($get) && filled($get('filters')))
                ->columnSpanFull(),
        ];

        if (! $groupedInSections) {
            return [
                $previewField,
                ...$basicsFields,
                ...$dataFields,
                ...$layoutFields,
            ];
        }

        return [
            $previewField,

            $this->formSection(
                '1. Setup',
                $basicsFields,
                'Pick the widget style, dataset, and title.',
            ),

            $this->formSection(
                '2. Data & Filters',
                $dataFields,
                'Choose what to calculate, how to group it, and any filters.',
                visible: $isData,
            ),

            $this->formSection(
                '3. Layout & Appearance',
                $layoutFields,
                'Adjust width, section placement, color, and icon.',
                collapsible: true,
            ),
        ];
    }

    /**
     * Filament v3–v5 compatible section wrapper for the widget builder form.
     *
     * @param  array<int, mixed>  $schema
     */
    protected function formSection(
        string $heading,
        array $schema,
        ?string $description = null,
        mixed $visible = true,
        bool $collapsible = false,
    ): mixed {
        $sectionClass = class_exists(Section::class)
            ? Section::class
            : \Filament\Forms\Components\Section::class;

        $section = $sectionClass::make($heading)
            ->schema($schema)
            ->columns(['default' => 1, 'sm' => 2])
            ->compact()
            ->visible($visible);

        if ($description !== null) {
            $section->description($description);
        }

        if ($collapsible) {
            $section->collapsible();
        }

        return $section;
    }

    /**
     * @return array<int, mixed>
     */
    protected function filterFields(): array
    {
        $queryForFilter = fn ($get): ?InsightQuery => $this->insightQueryFor(
            is_string($get('../../resource')) ? $get('../../resource') : null
        );
        $isRelation = fn ($get): bool => str_starts_with((string) $get('column'), '@rel:');
        $relationOperatorsFor = fn ($get): array => ($queryForFilter($get)?->supportsRelationRecordPicker((string) $get('column')) ?? false)
            ? InsightQuery::RELATION_OPERATORS
            : InsightQuery::RELATION_EXISTENCE_OPERATORS;
        $needsValue = fn ($get): bool => ! in_array($get('operator'), ['is_null', 'is_not_null'], true);
        $isMulti = fn ($get): bool => in_array($get('operator'), ['in', 'not_in'], true);
        $isExact = fn ($get): bool => in_array($get('operator'), ['equals', 'not_equals', null, ''], true);
        $hasOptions = fn ($get): bool => filled($get('column'))
            && ($queryForFilter($get)?->supportsValueSelect((string) $get('column')) ?? false);

        return [
            Select::make('column')
                ->label('Field')
                ->options(fn ($get): array => $queryForFilter($get)?->groupedOptions('filter', includeRelated: false) ?? [])
                ->in(fn ($get): array => array_keys($queryForFilter($get)?->options('filter') ?? []))
                ->native(false)
                ->searchable()
                ->placeholder('Field...')
                ->required()
                ->live()
                ->afterStateUpdated(function (?string $state, $get, $set) use ($queryForFilter): void {
                    $set('value_select', null);
                    $set('value_multi', []);
                    $set('value_text', null);
                    $set('value', null);

                    if (str_starts_with((string) $state, '@rel:')) {
                        $supportsPicker = $queryForFilter($get)?->supportsRelationRecordPicker((string) $state) ?? false;
                        $allowed = $supportsPicker ? InsightQuery::RELATION_OPERATORS : InsightQuery::RELATION_EXISTENCE_OPERATORS;

                        if (! array_key_exists((string) $get('operator'), $allowed)) {
                            $set('operator', $supportsPicker ? 'equals' : 'is_not_null');
                        }
                    } elseif (! array_key_exists((string) $get('operator'), InsightQuery::FILTER_OPERATORS)) {
                        $set('operator', 'equals');
                    }
                }),

            Select::make('operator')
                ->label('Condition')
                ->options(fn ($get): array => $isRelation($get)
                    ? $relationOperatorsFor($get)
                    : InsightQuery::FILTER_OPERATORS)
                ->in(fn ($get): array => array_keys($isRelation($get)
                    ? $relationOperatorsFor($get)
                    : InsightQuery::FILTER_OPERATORS))
                ->default('equals')
                ->native(false)
                ->required()
                ->live(),

            Select::make('value_select')
                ->label('Value')
                ->options(fn ($get): array => filled($get('column'))
                    ? ($queryForFilter($get)?->filterValueOptions((string) $get('column')) ?? [])
                    : [])
                ->getSearchResultsUsing(fn (string $search, $get): array => filled($get('column'))
                    ? ($queryForFilter($get)?->searchFilterValueOptions((string) $get('column'), $search) ?? [])
                    : [])
                ->getOptionLabelUsing(fn ($value, $get): ?string => filled($get('column'))
                    ? ($queryForFilter($get)?->labelForFilterValue((string) $get('column'), $value) ?? (string) $value)
                    : (string) $value)
                ->native(false)
                ->searchable()
                ->placeholder('Pick or search value...')
                ->required()
                ->live()
                ->visible(fn ($get): bool => $needsValue($get) && $isExact($get) && $hasOptions($get)),

            Select::make('value_multi')
                ->label('Values')
                ->options(fn ($get): array => filled($get('column'))
                    ? ($queryForFilter($get)?->filterValueOptions((string) $get('column')) ?? [])
                    : [])
                ->getSearchResultsUsing(fn (string $search, $get): array => filled($get('column'))
                    ? ($queryForFilter($get)?->searchFilterValueOptions((string) $get('column'), $search) ?? [])
                    : [])
                ->getOptionLabelsUsing(function (array $values, $get) use ($queryForFilter): array {
                    $column = (string) ($get('column') ?? '');
                    $query = $queryForFilter($get);
                    $labels = [];

                    foreach ($values as $value) {
                        $labels[(string) $value] = ($column !== '' && $query !== null)
                            ? ($query->labelForFilterValue($column, $value) ?? (string) $value)
                            : (string) $value;
                    }

                    return $labels;
                })
                ->multiple()
                ->native(false)
                ->searchable()
                ->placeholder('Pick or search values...')
                ->required()
                ->live()
                ->visible(fn ($get): bool => $needsValue($get) && $isMulti($get) && $hasOptions($get)),

            TextInput::make('value_text')
                ->label('Value')
                ->placeholder(fn ($get): string => $isMulti($get) ? 'e.g., Active, Pending' : 'Enter value...')
                ->required()
                ->live(onBlur: true)
                ->visible(fn ($get): bool => $needsValue($get) && ! (($isExact($get) || $isMulti($get)) && $hasOptions($get))),
        ];
    }

    /**
     * Plain-English live summary + helpful guardrails rendered at the top of the widget form.
     *
     * @param  array<string, string>  $timeline
     * @param  array<string, string>  $custom
     */
    protected function renderPreview(callable $get, array $timeline, array $custom): HtmlString
    {
        $type = (string) ($get('type') ?? 'stat');
        $spanLabel = self::SPANS[(int) ($get('span') ?? 6)] ?? '½';
        $tip = null;

        if ($type === 'section') {
            $title = filled($get('label')) ? (string) $get('label') : 'Untitled section';
            $mode = (bool) $get('collapsible')
                ? ((bool) $get('collapsed') ? 'Collapsible (starts collapsed)' : 'Collapsible')
                : 'Always open';
            $summary = '<strong>Section</strong> — '.e($title).' · '.e($mode).' · Full width';
        } elseif ($type === 'hero') {
            $variantLabel = InsightHero::VARIANTS[(string) ($get('variant') ?? 'banner')] ?? 'Hero Banner';
            $title = filled($get('label')) ? (string) $get('label') : 'Untitled banner';
            $metricCount = is_array($get('metrics')) ? count($get('metrics')) : 0;
            $metricText = $metricCount > 0 ? " · {$metricCount} inline ".($metricCount === 1 ? 'metric' : 'metrics') : '';
            $summary = '<strong>'.e($variantLabel).'</strong> — '.e($title).$metricText.' · Width: '.e($spanLabel);
        } elseif ($type === 'note') {
            $styleLabel = InsightNote::STYLES[(string) ($get('note_style') ?? 'callout')] ?? 'Callout Box';
            $title = filled($get('label')) ? (string) $get('label') : Str::limit((string) ($get('body') ?? 'Note'), 48);
            $summary = '<strong>'.e($styleLabel).'</strong> — '.e($title).' · Width: '.e($spanLabel);
        } elseif ($type === 'widget') {
            $widgetClass = (string) ($get('widget') ?? '');
            $widgetName = $custom[$widgetClass] ?? 'a custom widget';
            $summary = 'Custom widget: <strong>'.e($widgetName).'</strong> · Width: '.e($spanLabel);
        } else {
            $resource = $this->resolveFormResource(is_string($get('resource')) ? $get('resource') : null);
            $insights = $this->insightQueryFor($resource);
            $flatSources = static::getFlatDataSources();
            $aggregate = (string) ($get('aggregate') ?? 'count');
            $aggregateLabel = InsightQuery::AGGREGATES[$aggregate] ?? 'Count of records';
            $column = (string) ($get('column') ?? '');
            $colLabel = $insights && $column !== '' ? $insights->labelFor($column) : $column;

            $metricText = match ($aggregate) {
                'count' => 'Count of records',
                'related_count' => $column !== '' ? "Count of related {$colLabel}" : 'Count of related records (pick a relationship)',
                default => $column !== '' ? "{$aggregateLabel} of {$colLabel}" : "{$aggregateLabel} (pick a field)",
            };

            $parts = [];

            if (static::isMultiResource() && $resource !== null && isset($flatSources[$resource])) {
                $parts[] = 'Source: <strong>'.e($flatSources[$resource]).'</strong>';
            }

            if ($type === 'table' && ($get('table_mode') ?? 'records') !== 'summary') {
                $selectedCols = is_array($get('columns')) ? array_values(array_filter($get('columns'))) : [];
                $colNames = array_map(
                    fn (string $col): string => $insights ? $insights->labelFor($col) : Str::headline($col),
                    $selectedCols,
                );
                $limitText = filled($get('limit')) ? 'Up to '.max(1, min(200, (int) $get('limit'))).' rows' : 'All rows';
                $colsText = $colNames !== [] ? implode(', ', $colNames) : 'pick columns below';
                $parts[] = '<strong>Records table</strong> — Columns: <strong>'.e($colsText)."</strong> · {$limitText}";
            } elseif ($type === 'chart' || ($type === 'table' && ($get('table_mode') ?? 'records') === 'summary')) {
                $chartStyle = (string) ($get('chart') ?? 'bar');
                $prefix = $type === 'table'
                    ? 'Grouped summary table'
                    : match ($chartStyle) {
                        'horizontal_bar' => 'Horizontal bar chart',
                        'stacked_bar' => 'Stacked bar chart',
                        'distribution' => 'Distribution list',
                        'cards' => 'Metric cards',
                        'doughnut' => 'Donut chart',
                        default => Str::ucfirst($chartStyle).' chart',
                    };
                $group = (string) ($get('group_by') ?? '');
                $isTimeline = str_starts_with($group, '@');
                $stackBy = (string) ($get('stack_by') ?? '');
                $stackSuffix = ($type === 'chart' && $chartStyle === 'stacked_bar' && $stackBy !== '')
                    ? ' stacked by <strong>'.e($insights ? $insights->labelFor($stackBy) : $stackBy).'</strong>'
                    : '';

                if ($isTimeline) {
                    $unitLabel = strtolower($timeline[$group] ?? substr($group, 1));
                    $parts[] = '<strong>'.e($prefix).'</strong> — '.e($metricText).' per <strong>'.e($unitLabel).'</strong>'.$stackSuffix;

                    if ($type === 'chart' && in_array($chartStyle, ['pie', 'doughnut', 'distribution', 'cards'], true)) {
                        $tip = 'Tip: This style works best for categories — try Line, Area, Bar, or Stacked Bar for trends over time.';
                    }
                } elseif ($group !== '') {
                    $limitSuffix = filled($get('limit')) ? ' (top '.max(1, min(200, (int) $get('limit'))).')' : '';
                    $groupLabel = $insights ? $insights->labelFor($group) : $group;
                    $parts[] = '<strong>'.e($prefix).'</strong> — '.e($metricText).' by <strong>'.e($groupLabel).'</strong>'.$stackSuffix.$limitSuffix;

                    if ($type === 'chart' && in_array($chartStyle, ['line', 'area'], true)) {
                        $tip = 'Tip: Line and Area charts work best for trends over time — try Horizontal Bar, Distribution, Donut, or Metric Cards for categories.';
                    }
                } else {
                    $parts[] = '<strong>'.e($prefix).'</strong> — '.e($metricText);
                }
            } else {
                $parts[] = '<strong>KPI Stat</strong> — '.e($metricText);
            }

            $dateCol = $get('date_column');
            $range = $get('range');
            $parts[] = filled($dateCol) && filled($range) && $range !== 'all'
                ? e(InsightQuery::RANGES[(string) $range] ?? "Last {$range} days")
                : 'All time';

            $normalizedFilters = $this->normalizeFilters($get('filters') ?? []);
            $filterText = $insights?->filterSummary(['filters' => $normalizedFilters]);
            if ($filterText !== null) {
                $parts[] = 'Where <strong>'.e($filterText).'</strong>';
            }

            $parts[] = 'Width: '.e($spanLabel);
            $summary = implode(' · ', $parts);
        }

        $tipHtml = $tip !== null
            ? '<div style="margin-top: 0.45rem; font-size: 0.78rem; color: #f59e0b;">'.e($tip).'</div>'
            : '';

        return new HtmlString(
            '<div style="padding: 0.75rem 0.95rem; border-radius: 0.625rem; border: 1px solid color-mix(in srgb, currentColor 16%, transparent); background: color-mix(in srgb, currentColor 5%, transparent); font-size: 0.84rem; line-height: 1.45;">'
            .'<div style="font-size: 0.7rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; opacity: 0.65; margin-bottom: 0.25rem;">Live summary</div>'
            .'<div>'.$summary.'</div>'
            .$tipHtml
            .'</div>'
        );
    }

    /**
     * Compact, informative title for collapsed items in the "Manage all" repeater.
     *
     * @param  array<string, mixed>  $state
     */
    protected function repeaterItemLabel(array $state): string
    {
        $title = filled($state['label'] ?? null) ? (string) $state['label'] : 'Untitled widget';
        $type = $state['type'] ?? 'stat';

        if ($type === 'section') {
            return "{$title} · Section";
        }

        $kind = match ($type) {
            'chart' => match ((string) ($state['chart'] ?? 'bar')) {
                'horizontal_bar' => 'Horizontal bar chart',
                'stacked_bar' => 'Stacked bar chart',
                'distribution' => 'Distribution',
                'cards' => 'Metric cards',
                'doughnut' => 'Donut chart',
                default => Str::ucfirst((string) ($state['chart'] ?? 'bar')).' chart',
            },
            'table' => 'Table',
            'hero' => InsightHero::VARIANTS[(string) ($state['variant'] ?? 'banner')] ?? 'Hero Banner',
            'note' => InsightNote::STYLES[(string) ($state['note_style'] ?? 'callout')] ?? 'Note',
            'widget' => 'Custom widget',
            default => 'KPI Stat',
        };
        $span = self::SPANS[(int) ($state['span'] ?? 6)] ?? '½';

        if (static::isMultiResource() && in_array($type, ['stat', 'chart', 'table'], true)) {
            $flatSources = static::getFlatDataSources();
            $source = is_string($state['resource'] ?? null) ? ($flatSources[$state['resource']] ?? null) : null;

            if ($source !== null) {
                return "{$title} · {$source} · {$kind} · {$span}";
            }
        }

        return "{$title} · {$kind} · {$span}";
    }

    /**
     * Section keys => labels for the "Place in section" picker.
     *
     * @return array<string, string>
     */
    protected function sectionOptions(): array
    {
        $widgets = $this->dashboardWidgets();
        $keys = static::widgetKeys($widgets);
        $options = [];

        foreach ($widgets as $index => $widget) {
            if (($widget['type'] ?? null) === 'section') {
                $options[$keys[$index]] = filled($widget['label'] ?? null)
                    ? (string) $widget['label']
                    : 'Untitled section';
            }
        }

        return $options;
    }

    /**
     * Returns the array index right after the last widget belonging to `$sectionKey`
     * (immediately before the next section, or at the end of the array).
     *
     * @param  list<array<string, mixed>>  $widgets
     */
    protected function sectionInsertIndex(array $widgets, string $sectionKey): ?int
    {
        $start = $this->findWidgetIndex($widgets, $sectionKey);

        if ($start === null || ($widgets[$start]['type'] ?? null) !== 'section') {
            return null;
        }

        $count = count($widgets);
        for ($i = $start + 1; $i < $count; $i++) {
            if (($widgets[$i]['type'] ?? null) === 'section') {
                return $i;
            }
        }

        return $count;
    }

    /**
     * Finds the section key that owns the widget at `$index`, or null if it sits above all sections.
     *
     * @param  list<array<string, mixed>>  $widgets
     */
    protected function sectionKeyForWidget(array $widgets, int $index): ?string
    {
        $keys = static::widgetKeys($widgets);

        for ($i = $index - 1; $i >= 0; $i--) {
            if (($widgets[$i]['type'] ?? null) === 'section') {
                return $keys[$i];
            }
        }

        return null;
    }

    /**
     * Returns the index right before the first section (end of the ungrouped area).
     *
     * @param  list<array<string, mixed>>  $widgets
     */
    protected function ungroupedInsertIndex(array $widgets): int
    {
        foreach ($widgets as $index => $widget) {
            if (($widget['type'] ?? null) === 'section') {
                return $index;
            }
        }

        return count($widgets);
    }

    /**
     * Groups the flat mounted list into visual blocks: an optional leading ungrouped block
     * followed by boxed sections, each holding the widgets that belong to it.
     *
     * @return list<array{section: ?array<string, mixed>, items: list<array<string, mixed>>}>
     */
    public function getDashboardBlocks(): array
    {
        $blocks = [];
        $current = null;

        foreach ($this->getDashboardMounts() as $mount) {
            if (($mount['type'] ?? null) === 'section') {
                if ($current !== null) {
                    $blocks[] = $current;
                }

                $current = ['section' => $mount, 'items' => []];

                continue;
            }

            if ($current === null) {
                $current = ['section' => null, 'items' => []];
            }

            $current['items'][] = $mount;
        }

        if ($current !== null) {
            $blocks[] = $current;
        }

        return $blocks;
    }

    /**
     * @param  list<array<string, mixed>>  $widgets
     */
    protected function findWidgetIndex(array $widgets, string $key): ?int
    {
        if ($key === '') {
            return null;
        }

        $index = array_search($key, static::widgetKeys($widgets), true);

        return $index === false ? null : $index;
    }

    /**
     * Persists the full tabbed dashboard document atomically (keeps a legacy flat list
     * when only a single unmodified default tab exists, for 100% backward compatibility).
     *
     * @param  list<array{id: string, label: string, icon: ?string, description: string, widgets: list<array<string, mixed>>}>  $tabs
     */
    protected function persistTabs(
        array $tabs,
        bool $explicit,
        ?string $toast = null,
        bool $skipRender = false,
        ?string $tabSurface = null,
    ): void {
        $tabs = array_values($tabs);
        $resolvedSurface = ($tabSurface !== null && array_key_exists($tabSurface, self::SURFACES))
            ? $tabSurface
            : $this->dashboardDocument()['tab_surface'];

        $hasDateFilter = (bool) ($tabs[0]['show_date_filter'] ?? false);
        $payload = (! $explicit && count($tabs) === 1 && $resolvedSurface === 'frosted' && ! $hasDateFilter)
            ? array_values($tabs[0]['widgets'])
            : array_filter([
                'version' => 2,
                'tab_surface' => $resolvedSurface !== 'frosted' ? $resolvedSurface : null,
                'tabs' => array_map(
                    static fn (array $tab): array => array_filter([
                        'id' => $tab['id'],
                        'label' => $tab['label'],
                        'icon' => $tab['icon'],
                        'description' => $tab['description'],
                        'show_date_filter' => ($tab['show_date_filter'] ?? false) ? true : null,
                        'widgets' => array_values($tab['widgets']),
                    ], static fn (mixed $v): bool => $v !== null),
                    $tabs,
                ),
            ], static fn (mixed $v): bool => $v !== null);

        InsightDashboard::query()->updateOrCreate(
            ['key' => static::getDashboardKey()],
            ['widgets' => $payload],
        );

        $this->cachedDocument = null;
        $this->cachedWidgets = null;
        $this->cachedVisibleTabs = [];

        if ($toast !== null && $toast !== '') {
            // Sent from the browser, as in reorderWidgets(): an edited widget remounts in this render and would claim it.
            $this->js('new FilamentNotification().title('.json_encode($toast).').success().send()');
        }

        if ($skipRender) {
            // The browser already shows this order. A morph would re-insert every widget and drop keyboard focus.
            $this->skipRender();
        }
    }

    /**
     * @param  list<array<string, mixed>>  $widgets
     */
    protected function persistWidgets(array $widgets, ?string $toast = null, bool $skipRender = false): void
    {
        $doc = $this->dashboardDocument();
        $tabs = $doc['tabs'];
        $activeId = $this->resolveActiveTabId();
        $updated = false;

        foreach ($tabs as $index => $tab) {
            if ($tab['id'] === $activeId) {
                $tabs[$index]['widgets'] = array_values($widgets);
                $updated = true;
                break;
            }
        }

        if (! $updated && $tabs !== []) {
            $tabs[0]['widgets'] = array_values($widgets);
        }

        $this->persistTabs($tabs, $doc['explicit'], $toast, $skipRender);
    }

    /**
     * Strips form-only helper keys and normalizes filter rows before storing in JSON.
     *
     * @param  array<string, mixed>  $widget
     * @return array<string, mixed>
     */
    protected function normalizeWidget(array $widget): array
    {
        unset($widget['preset'], $widget['preview'], $widget['section_key'], $widget['placement'], $widget['show_related_fields'], $widget['tab_id']);

        if (($widget['type'] ?? null) === 'section') {
            $collapsible = (bool) ($widget['collapsible'] ?? false);
            $icon = is_string($widget['icon'] ?? null) && array_key_exists($widget['icon'], InsightStat::ICONS)
                ? $widget['icon']
                : null;
            $color = is_string($widget['color'] ?? null) && array_key_exists($widget['color'], InsightStat::COLORS)
                ? $widget['color']
                : null;
            $align = is_string($widget['align'] ?? null) && $widget['align'] !== 'left' && array_key_exists($widget['align'], self::ALIGNS)
                ? $widget['align']
                : null;
            $vpadding = is_string($widget['vpadding'] ?? null) && $widget['vpadding'] !== 'default' && array_key_exists($widget['vpadding'], self::VPADDINGS)
                ? $widget['vpadding']
                : null;
            $divider = is_string($widget['divider'] ?? null) && $widget['divider'] !== 'none' && array_key_exists($widget['divider'], self::SECTION_DIVIDERS)
                ? $widget['divider']
                : null;
            $dividerWeight = $divider !== null && is_string($widget['divider_weight'] ?? null) && $widget['divider_weight'] !== 'thin' && array_key_exists($widget['divider_weight'], self::SECTION_DIVIDER_WEIGHTS)
                ? $widget['divider_weight']
                : null;

            return array_filter([
                'type' => 'section',
                'label' => trim((string) ($widget['label'] ?? '')),
                'description' => filled($widget['description'] ?? null) ? trim((string) $widget['description']) : null,
                'icon' => $icon,
                'color' => $color,
                'align' => $align,
                'vpadding' => $vpadding,
                'divider' => $divider,
                'divider_weight' => $dividerWeight,
                'collapsible' => $collapsible ?: null,
                'collapsed' => ($collapsible && (bool) ($widget['collapsed'] ?? false)) ? true : null,
            ], fn (mixed $value): bool => $value !== null);
        }

        if (($widget['type'] ?? null) === 'hero') {
            $variant = is_string($widget['variant'] ?? null) && array_key_exists($widget['variant'], InsightHero::VARIANTS)
                ? $widget['variant']
                : 'banner';
            $allowedResources = array_keys(static::getFlatDataSources());

            $metrics = [];
            if ($variant !== 'header' && is_array($widget['metrics'] ?? null)) {
                foreach (array_slice(array_values($widget['metrics']), 0, 4) as $metric) {
                    if (! is_array($metric) || blank($metric['label'] ?? null)) {
                        continue;
                    }

                    $source = ($metric['source'] ?? 'custom') === 'model' ? 'model' : 'custom';
                    if ($source === 'model') {
                        $res = is_string($metric['resource'] ?? null) ? $metric['resource'] : null;
                        if ($res === null || ! in_array($res, $allowedResources, true)) {
                            continue;
                        }
                        $metrics[] = [
                            'source' => 'model',
                            'resource' => $res,
                            'label' => trim((string) $metric['label']),
                        ];
                    } else {
                        $val = trim((string) ($metric['value'] ?? ''));
                        if ($val === '') {
                            continue;
                        }
                        $metrics[] = [
                            'source' => 'custom',
                            'value' => $val,
                            'label' => trim((string) $metric['label']),
                        ];
                    }
                }
            }

            $cards = [];
            if ($variant === 'split' && is_array($widget['cards'] ?? null)) {
                foreach (array_slice(array_values($widget['cards']), 0, 4) as $card) {
                    if (! is_array($card) || blank($card['title'] ?? null)) {
                        continue;
                    }

                    $cards[] = array_filter([
                        'icon' => is_string($card['icon'] ?? null) && array_key_exists($card['icon'], InsightStat::ICONS) ? $card['icon'] : null,
                        'title' => trim((string) $card['title']),
                        'subtitle' => filled($card['subtitle'] ?? null) ? trim((string) $card['subtitle']) : null,
                        'url' => InsightHero::sanitizeUrl(is_string($card['url'] ?? null) ? $card['url'] : null),
                    ], fn (mixed $v): bool => $v !== null);
                }
            }

            $surface = is_string($widget['surface'] ?? null) && $widget['surface'] !== 'solid' && array_key_exists($widget['surface'], self::SURFACES)
                ? $widget['surface']
                : null;
            $padding = is_string($widget['padding'] ?? null) && $widget['padding'] !== 'default' && array_key_exists($widget['padding'], self::PADDINGS)
                ? $widget['padding']
                : null;
            $vpadding = is_string($widget['vpadding'] ?? null) && $widget['vpadding'] !== 'default' && array_key_exists($widget['vpadding'], self::VPADDINGS)
                ? $widget['vpadding']
                : null;
            $border = is_string($widget['border'] ?? null) && $widget['border'] !== 'default' && array_key_exists($widget['border'], self::BORDERS)
                ? $widget['border']
                : null;
            $radius = is_string($widget['radius'] ?? null) && $widget['radius'] !== 'default' && array_key_exists($widget['radius'], self::RADII)
                ? $widget['radius']
                : null;
            $align = is_string($widget['align'] ?? null) && $widget['align'] !== 'left' && array_key_exists($widget['align'], self::ALIGNS)
                ? $widget['align']
                : null;
            $valign = is_string($widget['valign'] ?? null) && $widget['valign'] !== 'top' && array_key_exists($widget['valign'], self::VALIGNS)
                ? $widget['valign']
                : null;
            $size = is_string($widget['size'] ?? null) && $widget['size'] !== 'md' && array_key_exists($widget['size'], InsightHero::SIZES)
                ? $widget['size']
                : null;

            return array_filter([
                'type' => 'hero',
                'variant' => $variant,
                'size' => $size,
                'eyebrow' => filled($widget['eyebrow'] ?? null) ? trim((string) $widget['eyebrow']) : null,
                'label' => trim((string) ($widget['label'] ?? '')),
                'highlight' => ($variant !== 'header' && filled($widget['highlight'] ?? null)) ? trim((string) $widget['highlight']) : null,
                'description' => filled($widget['description'] ?? null) ? trim((string) $widget['description']) : null,
                'metrics' => $metrics !== [] ? $metrics : null,
                'cards' => $cards !== [] ? $cards : null,
                'color' => is_string($widget['color'] ?? null) && array_key_exists($widget['color'], InsightStat::COLORS) ? $widget['color'] : null,
                'surface' => $surface,
                'padding' => $padding,
                'vpadding' => $vpadding,
                'border' => $border,
                'radius' => $radius,
                'align' => $align,
                'valign' => $valign,
                'span' => array_key_exists((int) ($widget['span'] ?? 12), self::SPANS) ? (int) ($widget['span'] ?? 12) : 12,
            ], fn (mixed $value): bool => $value !== null);
        }

        if (($widget['type'] ?? null) === 'note') {
            $noteStyle = is_string($widget['note_style'] ?? null) && array_key_exists($widget['note_style'], InsightNote::STYLES)
                ? $widget['note_style']
                : 'callout';
            $surface = is_string($widget['surface'] ?? null) && $widget['surface'] !== 'solid' && array_key_exists($widget['surface'], self::SURFACES)
                ? $widget['surface']
                : null;
            $padding = is_string($widget['padding'] ?? null) && $widget['padding'] !== 'default' && array_key_exists($widget['padding'], self::PADDINGS)
                ? $widget['padding']
                : null;
            $vpadding = is_string($widget['vpadding'] ?? null) && $widget['vpadding'] !== 'default' && array_key_exists($widget['vpadding'], self::VPADDINGS)
                ? $widget['vpadding']
                : null;
            $border = is_string($widget['border'] ?? null) && $widget['border'] !== 'default' && array_key_exists($widget['border'], self::BORDERS)
                ? $widget['border']
                : null;
            $radius = is_string($widget['radius'] ?? null) && $widget['radius'] !== 'default' && array_key_exists($widget['radius'], self::RADII)
                ? $widget['radius']
                : null;
            $align = is_string($widget['align'] ?? null) && $widget['align'] !== 'left' && array_key_exists($widget['align'], self::ALIGNS)
                ? $widget['align']
                : null;
            $valign = is_string($widget['valign'] ?? null) && $widget['valign'] !== 'top' && array_key_exists($widget['valign'], self::VALIGNS)
                ? $widget['valign']
                : null;

            return array_filter([
                'type' => 'note',
                'note_style' => $noteStyle,
                'eyebrow' => ($noteStyle !== 'footer' && filled($widget['eyebrow'] ?? null)) ? trim((string) $widget['eyebrow']) : null,
                'label' => filled($widget['label'] ?? null) ? trim((string) $widget['label']) : null,
                'body' => filled($widget['body'] ?? null) ? trim((string) $widget['body']) : null,
                'icon' => is_string($widget['icon'] ?? null) && array_key_exists($widget['icon'], InsightStat::ICONS) ? $widget['icon'] : null,
                'color' => is_string($widget['color'] ?? null) && array_key_exists($widget['color'], InsightStat::COLORS) ? $widget['color'] : null,
                'surface' => $surface,
                'padding' => $padding,
                'vpadding' => $vpadding,
                'border' => $border,
                'radius' => $radius,
                'align' => $align,
                'valign' => $valign,
                'span' => array_key_exists((int) ($widget['span'] ?? 12), self::SPANS) ? (int) ($widget['span'] ?? 12) : 12,
            ], fn (mixed $value): bool => $value !== null);
        }

        unset($widget['collapsible'], $widget['collapsed'], $widget['divider'], $widget['divider_weight'], $widget['variant'], $widget['size'], $widget['note_style'], $widget['eyebrow'], $widget['highlight'], $widget['body'], $widget['metrics'], $widget['cards']);

        if (($widget['type'] ?? null) === 'widget') {
            unset($widget['resource']);
        } elseif (static::isMultiResource()) {
            $widget['resource'] = $this->resolveFormResource(
                is_string($widget['resource'] ?? null) ? $widget['resource'] : null
            );
        } else {
            unset($widget['resource']);
        }

        if (($widget['type'] ?? null) === 'table') {
            unset($widget['stack_by'], $widget['show_insight']);
            $tableMode = ($widget['table_mode'] ?? null) === 'summary'
                || (blank($widget['columns'] ?? null) && filled($widget['group_by'] ?? null))
                ? 'summary'
                : 'records';

            $widget['table_mode'] = $tableMode;

            if (filled($widget['limit'] ?? null)) {
                $widget['limit'] = min(max((int) $widget['limit'], 1), 200);
            } else {
                unset($widget['limit']);
            }

            if ($tableMode === 'summary') {
                unset($widget['columns'], $widget['sort_by'], $widget['sort_direction'], $widget['searchable'], $widget['chart']);
                $widget['show_total'] = (bool) ($widget['show_total'] ?? true);

                if (! in_array($widget['aggregate'] ?? 'count', ['sum', 'avg', 'min', 'max'], true)) {
                    unset($widget['format']);
                }
            } else {
                unset($widget['aggregate'], $widget['column'], $widget['format'], $widget['chart'], $widget['group_by'], $widget['show_total']);

                $widget['columns'] = array_values(array_filter(
                    is_array($widget['columns'] ?? null) ? $widget['columns'] : [],
                    fn (mixed $col): bool => is_string($col) && $col !== '',
                ));

                if (blank($widget['sort_by'] ?? null)) {
                    unset($widget['sort_by'], $widget['sort_direction']);
                } else {
                    $widget['sort_direction'] = strtolower((string) ($widget['sort_direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
                }

                if (array_key_exists('searchable', $widget) && ! (bool) $widget['searchable']) {
                    $widget['searchable'] = false;
                } else {
                    unset($widget['searchable']);
                }
            }
        } else {
            unset($widget['table_mode'], $widget['columns'], $widget['sort_by'], $widget['sort_direction'], $widget['searchable'], $widget['show_total']);

            if (filled($widget['limit'] ?? null)) {
                $widget['limit'] = min(max((int) $widget['limit'], 1), 200);
            } else {
                unset($widget['limit']);
            }

            if (! in_array($widget['aggregate'] ?? 'count', ['sum', 'avg', 'min', 'max'], true)) {
                unset($widget['format']);
            }

            if (($widget['type'] ?? null) !== 'chart' || ($widget['chart'] ?? 'bar') !== 'stacked_bar') {
                unset($widget['stack_by']);
            }

            if (($widget['type'] ?? null) === 'chart' && array_key_exists('show_insight', $widget) && ! (bool) $widget['show_insight']) {
                $widget['show_insight'] = false;
            } else {
                unset($widget['show_insight']);
            }
        }

        if (blank($widget['date_column'] ?? null) || ($widget['range'] ?? null) === 'all' || blank($widget['range'] ?? null)) {
            unset($widget['range']);
        }

        if (array_key_exists('show_period', $widget) && ! (bool) $widget['show_period']) {
            $widget['show_period'] = false;
        } else {
            unset($widget['show_period']);
        }

        if ((bool) ($widget['show_filters'] ?? false)) {
            $widget['show_filters'] = true;
        } else {
            unset($widget['show_filters']);
        }

        $filters = $this->normalizeFilters($widget['filters'] ?? []);
        if ($filters === []) {
            unset($widget['filters']);
        } else {
            $widget['filters'] = $filters;
        }

        if (is_string($widget['surface'] ?? null) && $widget['surface'] !== 'solid' && array_key_exists($widget['surface'], self::SURFACES)) {
            $widget['surface'] = (string) $widget['surface'];
        } else {
            unset($widget['surface']);
        }

        if (is_string($widget['padding'] ?? null) && $widget['padding'] !== 'default' && array_key_exists($widget['padding'], self::PADDINGS)) {
            $widget['padding'] = (string) $widget['padding'];
        } else {
            unset($widget['padding']);
        }

        if (is_string($widget['vpadding'] ?? null) && $widget['vpadding'] !== 'default' && array_key_exists($widget['vpadding'], self::VPADDINGS)) {
            $widget['vpadding'] = (string) $widget['vpadding'];
        } else {
            unset($widget['vpadding']);
        }

        if (in_array($widget['type'] ?? null, ['chart', 'table'], true) && is_string($widget['height'] ?? null) && $widget['height'] !== 'default' && array_key_exists($widget['height'], self::HEIGHTS)) {
            $widget['height'] = (string) $widget['height'];
        } else {
            unset($widget['height']);
        }

        if (is_string($widget['border'] ?? null) && $widget['border'] !== 'default' && array_key_exists($widget['border'], self::BORDERS)) {
            $widget['border'] = (string) $widget['border'];
        } else {
            unset($widget['border']);
        }

        if (is_string($widget['radius'] ?? null) && $widget['radius'] !== 'default' && array_key_exists($widget['radius'], self::RADII)) {
            $widget['radius'] = (string) $widget['radius'];
        } else {
            unset($widget['radius']);
        }

        if (is_string($widget['align'] ?? null) && $widget['align'] !== 'left' && array_key_exists($widget['align'], self::ALIGNS)) {
            $widget['align'] = (string) $widget['align'];
        } else {
            unset($widget['align']);
        }

        if (is_string($widget['valign'] ?? null) && $widget['valign'] !== 'top' && array_key_exists($widget['valign'], self::VALIGNS)) {
            $widget['valign'] = (string) $widget['valign'];
        } else {
            unset($widget['valign']);
        }

        if (($widget['type'] ?? null) === 'chart' && is_string($widget['palette'] ?? null) && $widget['palette'] !== 'default' && array_key_exists($widget['palette'], InsightChart::PALETTES)) {
            $widget['palette'] = (string) $widget['palette'];
        } else {
            unset($widget['palette']);
        }

        if (blank($widget['description'] ?? null)) {
            unset($widget['description']);
        }

        if (is_string($widget['color'] ?? null) && array_key_exists($widget['color'], InsightStat::COLORS)) {
            $widget['color'] = (string) $widget['color'];
        } else {
            unset($widget['color']);
        }

        if (is_string($widget['icon'] ?? null) && array_key_exists($widget['icon'], InsightStat::ICONS)) {
            $widget['icon'] = (string) $widget['icon'];
        } else {
            unset($widget['icon']);
        }

        return $widget;
    }

    /**
     * @param  array<int|string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    protected function normalizeFilters(array $filters): array
    {
        $normalized = [];

        foreach ($filters as $filter) {
            if (! is_array($filter) || blank($filter['column'] ?? null)) {
                continue;
            }

            $operator = (string) ($filter['operator'] ?? 'equals');
            $entry = [
                'column' => (string) $filter['column'],
                'operator' => $operator,
            ];

            if (! in_array($operator, ['is_null', 'is_not_null'], true)) {
                $value = match (true) {
                    in_array($operator, ['in', 'not_in'], true) && is_array($filter['value_multi'] ?? null) && $filter['value_multi'] !== [] => array_values($filter['value_multi']),
                    array_key_exists('value_select', $filter) && filled($filter['value_select']) => $filter['value_select'],
                    array_key_exists('value_text', $filter) && filled($filter['value_text']) => $filter['value_text'],
                    array_key_exists('value', $filter) && filled($filter['value']) => $filter['value'],
                    default => null,
                };

                if ($value === null || $value === '' || $value === []) {
                    continue;
                }

                $entry['value'] = $value;
            }

            $normalized[] = $entry;
        }

        return $normalized;
    }

    /**
     * Populates form-only filter value fields from saved widget JSON when editing.
     *
     * @param  array<string, mixed>  $widget
     * @return array<string, mixed>
     */
    protected function hydrateWidget(array $widget): array
    {
        $type = $widget['type'] ?? null;

        if (static::isMultiResource() && in_array($type, ['stat', 'chart', 'table'], true)) {
            $widget['resource'] = $this->resolveFormResource(
                is_string($widget['resource'] ?? null) ? $widget['resource'] : null
            );
        }

        if ($type !== 'section') {
            $widget['surface'] = is_string($widget['surface'] ?? null) && array_key_exists($widget['surface'], self::SURFACES)
                ? $widget['surface']
                : 'solid';
            $widget['padding'] = is_string($widget['padding'] ?? null) && array_key_exists($widget['padding'], self::PADDINGS)
                ? $widget['padding']
                : 'default';
            $widget['border'] = is_string($widget['border'] ?? null) && array_key_exists($widget['border'], self::BORDERS)
                ? $widget['border']
                : 'default';
            $widget['radius'] = is_string($widget['radius'] ?? null) && array_key_exists($widget['radius'], self::RADII)
                ? $widget['radius']
                : 'default';
        }

        if (in_array($type, ['chart', 'table'], true)) {
            $widget['height'] = is_string($widget['height'] ?? null) && array_key_exists($widget['height'], self::HEIGHTS)
                ? $widget['height']
                : 'default';
        }

        if ($type === 'chart') {
            $widget['palette'] = is_string($widget['palette'] ?? null) && array_key_exists($widget['palette'], InsightChart::PALETTES)
                ? $widget['palette']
                : 'default';
        }

        $widget['align'] = is_string($widget['align'] ?? null) && array_key_exists($widget['align'], self::ALIGNS)
            ? $widget['align']
            : 'left';
        $widget['vpadding'] = is_string($widget['vpadding'] ?? null) && array_key_exists($widget['vpadding'], self::VPADDINGS)
            ? $widget['vpadding']
            : 'default';

        if ($type === 'section') {
            $widget['divider'] = is_string($widget['divider'] ?? null) && array_key_exists($widget['divider'], self::SECTION_DIVIDERS)
                ? $widget['divider']
                : 'none';
            $widget['divider_weight'] = is_string($widget['divider_weight'] ?? null) && array_key_exists($widget['divider_weight'], self::SECTION_DIVIDER_WEIGHTS)
                ? $widget['divider_weight']
                : 'thin';
        }

        if ($type !== 'section') {
            $widget['valign'] = is_string($widget['valign'] ?? null) && array_key_exists($widget['valign'], self::VALIGNS)
                ? $widget['valign']
                : 'top';
        }

        if ($type === 'hero') {
            $widget['variant'] = is_string($widget['variant'] ?? null) && array_key_exists($widget['variant'], InsightHero::VARIANTS)
                ? $widget['variant']
                : 'banner';
            $widget['size'] = is_string($widget['size'] ?? null) && array_key_exists($widget['size'], InsightHero::SIZES)
                ? $widget['size']
                : 'md';
            $widget['metrics'] = is_array($widget['metrics'] ?? null) ? $widget['metrics'] : [];
            $widget['cards'] = is_array($widget['cards'] ?? null) ? $widget['cards'] : [];
        }

        if ($type === 'note') {
            $widget['note_style'] = is_string($widget['note_style'] ?? null) && array_key_exists($widget['note_style'], InsightNote::STYLES)
                ? $widget['note_style']
                : 'callout';
        }

        if (in_array($type, ['stat', 'chart', 'table'], true)) {
            $widget['show_period'] = (bool) ($widget['show_period'] ?? true);
            $widget['show_filters'] = (bool) ($widget['show_filters'] ?? false);

            if ($type === 'chart') {
                $widget['show_insight'] = (bool) ($widget['show_insight'] ?? true);
            }

            if ($type === 'table') {
                $tableMode = ($widget['table_mode'] ?? null) === 'summary'
                    || (blank($widget['columns'] ?? null) && filled($widget['group_by'] ?? null))
                    ? 'summary'
                    : 'records';
                $widget['table_mode'] = $tableMode;

                if ($tableMode === 'summary') {
                    $widget['show_total'] = (bool) ($widget['show_total'] ?? true);
                } else {
                    $widget['searchable'] = (bool) ($widget['searchable'] ?? true);
                    $widget['sort_direction'] = strtolower((string) ($widget['sort_direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
                    if (! is_array($widget['columns'] ?? null) || $widget['columns'] === []) {
                        $insights = $this->insightQueryFor(is_string($widget['resource'] ?? null) ? $widget['resource'] : null);
                        $widget['columns'] = $insights?->defaultDisplayColumns(4) ?? [];
                    }
                }
            }

            if (filled($widget['date_column'] ?? null) && blank($widget['range'] ?? null)) {
                $widget['range'] = 'all';
            }
        }

        if (! is_array($widget['filters'] ?? null) || $widget['filters'] === []) {
            return $widget;
        }

        $insights = $this->insightQueryFor(is_string($widget['resource'] ?? null) ? $widget['resource'] : null);

        if ($insights === null) {
            return $widget;
        }

        $widget['filters'] = array_map(function (array $filter) use ($insights): array {
            $column = (string) ($filter['column'] ?? '');
            $operator = (string) ($filter['operator'] ?? 'equals');
            $value = $filter['value'] ?? null;
            $hasOptions = $column !== '' && $insights->supportsValueSelect($column);

            if (in_array($operator, ['in', 'not_in'], true)) {
                if ($hasOptions) {
                    $filter['value_multi'] = is_array($value)
                        ? array_values(array_map('strval', $value))
                        : array_values(array_filter(array_map('trim', explode(',', (string) $value))));
                } else {
                    $filter['value_text'] = is_array($value) ? implode(', ', $value) : (string) $value;
                }
            } elseif (in_array($operator, ['equals', 'not_equals'], true) && $hasOptions) {
                $filter['value_select'] = $value !== null ? (string) $value : null;
            } elseif (! in_array($operator, ['is_null', 'is_not_null'], true)) {
                $filter['value_text'] = is_array($value) ? implode(', ', $value) : (string) ($value ?? '');
            }

            return $filter;
        }, $widget['filters']);

        return $widget;
    }
}
