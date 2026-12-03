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

trait InteractsWithInsightsDashboard
{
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

    /**
     * Columns this page never offers, e.g. personal fields that shouldn't be charted.
     *
     * @var list<string>
     */
    protected static array $excludedColumns = [];

    /** @var list<array<string, mixed>>|null */
    protected ?array $cachedWidgets = null;

    /** @var array<string, InsightQuery> */
    protected array $insightQueryCache = [];

    /** When true, managers see the dashboard exactly as viewers do (no toolbars or drag handles). */
    public bool $previewing = false;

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
     * @return list<array<string, mixed>>
     */
    public function dashboardWidgets(): array
    {
        return $this->cachedWidgets ??= InsightDashboard::query()
            ->where('key', static::getDashboardKey())
            ->value('widgets') ?? [];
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
        $manageable = $plugin->isManageable();
        $flatSources = static::getFlatDataSources();
        $multiResource = static::isMultiResource();
        $keys = static::widgetKeys($this->dashboardWidgets());

        $mounts = collect($this->dashboardWidgets())
            ->map(function (array $widget, int $index) use ($custom, $flatSources, $multiResource, $keys): ?array {
                $type = $widget['type'] ?? null;

                $color = is_string($widget['color'] ?? null) && array_key_exists($widget['color'], InsightStat::COLORS)
                    ? $widget['color']
                    : null;

                if ($type === 'section') {
                    $icon = is_string($widget['icon'] ?? null) && array_key_exists($widget['icon'], InsightStat::ICONS)
                        ? $widget['icon']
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

                return $class === null ? null : [
                    'type' => (string) $type,
                    'class' => $class,
                    'props' => [
                        ...$class::getDefaultProperties(),
                        ...match (true) {
                            $type === 'widget' => [],
                            in_array($type, ['hero', 'note'], true) => ['config' => $widget],
                            default => ['config' => $widget, 'resource' => $widgetResource],
                        },
                    ],
                    'key' => $keys[$index],
                    'span' => (int) ($widget['span'] ?? 6),
                    'label' => (string) ($widget['label'] ?? ''),
                    'color' => $color,
                    'surface' => $surface,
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

        InsightDashboard::query()->updateOrCreate(['key' => static::getDashboardKey()], ['widgets' => $widgets]);

        // The browser already shows this order. A morph would re-insert every widget and drop keyboard focus.
        $this->skipRender();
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

                $oldSectionKey = ($widgets[$index]['type'] ?? null) === 'section'
                    ? null
                    : $this->sectionKeyForWidget($widgets, $index);
                $updated = $this->normalizeWidget($data);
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
                ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable() && filled($this->dashboardWidgets()))
                ->action(function (): void {
                    abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                    $this->previewing = ! $this->previewing;
                }),

            Action::make('useTemplate')
                ->label('Templates')
                ->icon('heroicon-o-rectangle-stack')
                ->color('gray')
                ->visible(fn (): bool => FilamentInsightsPlugin::get()->isManageable() && ! $this->previewing)
                ->slideOver()
                ->modalHeading('Apply a dashboard template')
                ->modalDescription('Drop in a pre-made section or full observatory layout tailored automatically to your dataset.')
                ->modalWidth('2xl')
                ->modalSubmitActionLabel('Apply template')
                ->fillForm(fn (): array => [
                    'template' => array_key_first(InsightTemplate::all()) ?? 'observatory',
                    'resource' => static::defaultWidgetResource(),
                    'mode' => filled($this->dashboardWidgets()) ? 'append' : 'replace',
                ])
                ->form(fn (): array => $this->templateFields())
                ->action(function (array $data): void {
                    abort_unless(FilamentInsightsPlugin::get()->isManageable(), 403);

                    $templateId = (string) ($data['template'] ?? '');
                    $resource = $this->resolveFormResource(is_string($data['resource'] ?? null) ? $data['resource'] : null);
                    $insights = $this->insightQueryFor($resource);
                    $flatSources = static::getFlatDataSources();
                    $sourceLabel = ($resource !== null && isset($flatSources[$resource]))
                        ? $flatSources[$resource]
                        : 'Records';

                    $generated = InsightTemplate::build($templateId, $resource, $insights, $sourceLabel);

                    if ($generated === []) {
                        return;
                    }

                    $normalized = array_map(
                        fn (array $item): array => $this->normalizeWidget($item),
                        $generated,
                    );

                    $mode = (string) ($data['mode'] ?? 'append');
                    $widgets = $mode === 'replace'
                        ? $normalized
                        : [...$this->dashboardWidgets(), ...$normalized];

                    $sectionCount = count(array_filter($normalized, fn (array $w): bool => ($w['type'] ?? null) === 'section'));
                    $widgetCount = count($normalized) - $sectionCount;
                    $parts = array_filter([
                        $sectionCount > 0 ? $sectionCount.' '.($sectionCount === 1 ? 'section' : 'sections') : null,
                        $widgetCount > 0 ? $widgetCount.' '.($widgetCount === 1 ? 'widget' : 'widgets') : null,
                    ]);

                    $this->persistWidgets($widgets, 'Template applied — '.implode(' & ', $parts).' added');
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
        ];
    }

    /**
     * Form fields for the "Templates" slide-over gallery.
     *
     * @return array<int, mixed>
     */
    protected function templateFields(): array
    {
        $templates = InsightTemplate::all();
        $options = [];
        $icons = [];

        foreach ($templates as $id => $tpl) {
            $options[$id] = $tpl['name'];
            $icons[$id] = $tpl['icon'];
        }

        $fields = [
            ToggleButtons::make('template')
                ->label('Choose a template')
                ->options($options)
                ->icons($icons)
                ->extraAttributes(['class' => 'fi-insights-square-tiles fi-insights-template-tiles'])
                ->default(array_key_first($options) ?? 'observatory')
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

                    return new HtmlString(
                        '<div style="padding: 0.75rem 0.95rem; border-radius: 0.65rem; border: 1px solid color-mix(in srgb, currentColor 14%, transparent); background: color-mix(in srgb, currentColor 4%, transparent); font-size: 0.84rem; line-height: 1.45;">'
                        .'<div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.25rem;">'
                        .'<strong>'.e($tpl['name']).'</strong>'
                        .'<span style="font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.1rem 0.45rem; border-radius: 9999px; background: color-mix(in srgb, currentColor 10%, transparent);">'.e($tpl['scope']).'</span>'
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

        if (filled($this->dashboardWidgets())) {
            $fields[] = ToggleButtons::make('mode')
                ->label('How to apply')
                ->options([
                    'append' => 'Add below existing widgets',
                    'replace' => 'Replace current dashboard',
                ])
                ->icons([
                    'append' => 'heroicon-m-plus',
                    'replace' => 'heroicon-m-arrow-path',
                ])
                ->helperText('Add keeps everything currently on your dashboard; Replace clears the page first.')
                ->default('append')
                ->grouped()
                ->required()
                ->columnSpanFull();
        }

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
        $sections = $this->sectionOptions();

        if ($sections === []) {
            return [];
        }

        return [
            Select::make('section_key')
                ->label($forEdit ? 'Section' : 'Place in section')
                ->options($sections)
                ->native(false)
                ->placeholder($forEdit ? 'None (outside sections)' : 'End of dashboard')
                ->helperText($forEdit
                    ? 'Move this widget into a section, or leave empty to place it outside sections.'
                    : 'Drops the new widget directly inside the chosen section.')
                ->visible(fn ($get): bool => $get('type') !== 'section')
                ->columnSpanFull(),
        ];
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
     * @param  list<array<string, mixed>>  $widgets
     */
    protected function persistWidgets(array $widgets, string $toast): void
    {
        InsightDashboard::query()->updateOrCreate(
            ['key' => static::getDashboardKey()],
            ['widgets' => array_values($widgets)],
        );

        $this->cachedWidgets = null;

        // Sent from the browser, as in reorderWidgets(): an edited widget remounts in this render and would claim it.
        $this->js('new FilamentNotification().title('.json_encode($toast).').success().send()');
    }

    /**
     * Strips form-only helper keys and normalizes filter rows before storing in JSON.
     *
     * @param  array<string, mixed>  $widget
     * @return array<string, mixed>
     */
    protected function normalizeWidget(array $widget): array
    {
        unset($widget['preset'], $widget['preview'], $widget['section_key'], $widget['placement'], $widget['show_related_fields']);

        if (($widget['type'] ?? null) === 'section') {
            $collapsible = (bool) ($widget['collapsible'] ?? false);

            return array_filter([
                'type' => 'section',
                'label' => trim((string) ($widget['label'] ?? '')),
                'description' => filled($widget['description'] ?? null) ? trim((string) $widget['description']) : null,
                'icon' => filled($widget['icon'] ?? null) ? (string) $widget['icon'] : null,
                'color' => filled($widget['color'] ?? null) ? (string) $widget['color'] : null,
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
                        'icon' => filled($card['icon'] ?? null) ? (string) $card['icon'] : null,
                        'title' => trim((string) $card['title']),
                        'subtitle' => filled($card['subtitle'] ?? null) ? trim((string) $card['subtitle']) : null,
                        'url' => InsightHero::sanitizeUrl(is_string($card['url'] ?? null) ? $card['url'] : null),
                    ], fn (mixed $v): bool => $v !== null);
                }
            }

            $surface = is_string($widget['surface'] ?? null) && $widget['surface'] !== 'solid' && array_key_exists($widget['surface'], self::SURFACES)
                ? $widget['surface']
                : null;

            return array_filter([
                'type' => 'hero',
                'variant' => $variant,
                'eyebrow' => filled($widget['eyebrow'] ?? null) ? trim((string) $widget['eyebrow']) : null,
                'label' => trim((string) ($widget['label'] ?? '')),
                'highlight' => ($variant !== 'header' && filled($widget['highlight'] ?? null)) ? trim((string) $widget['highlight']) : null,
                'description' => filled($widget['description'] ?? null) ? trim((string) $widget['description']) : null,
                'metrics' => $metrics !== [] ? $metrics : null,
                'cards' => $cards !== [] ? $cards : null,
                'color' => filled($widget['color'] ?? null) ? (string) $widget['color'] : null,
                'surface' => $surface,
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

            return array_filter([
                'type' => 'note',
                'note_style' => $noteStyle,
                'eyebrow' => ($noteStyle !== 'footer' && filled($widget['eyebrow'] ?? null)) ? trim((string) $widget['eyebrow']) : null,
                'label' => filled($widget['label'] ?? null) ? trim((string) $widget['label']) : null,
                'body' => filled($widget['body'] ?? null) ? trim((string) $widget['body']) : null,
                'icon' => filled($widget['icon'] ?? null) ? (string) $widget['icon'] : null,
                'color' => filled($widget['color'] ?? null) ? (string) $widget['color'] : null,
                'surface' => $surface,
                'span' => array_key_exists((int) ($widget['span'] ?? 12), self::SPANS) ? (int) ($widget['span'] ?? 12) : 12,
            ], fn (mixed $value): bool => $value !== null);
        }

        unset($widget['collapsible'], $widget['collapsed'], $widget['variant'], $widget['note_style'], $widget['eyebrow'], $widget['highlight'], $widget['body'], $widget['metrics'], $widget['cards']);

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

        foreach (['description', 'color', 'icon'] as $optional) {
            if (blank($widget[$optional] ?? null)) {
                unset($widget[$optional]);
            }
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
        }

        if ($type === 'hero') {
            $widget['variant'] = is_string($widget['variant'] ?? null) && array_key_exists($widget['variant'], InsightHero::VARIANTS)
                ? $widget['variant']
                : 'banner';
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
