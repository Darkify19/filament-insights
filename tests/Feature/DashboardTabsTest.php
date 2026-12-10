<?php

use CarlJanzell\FilamentInsights\FilamentInsightsPlugin;
use CarlJanzell\FilamentInsights\Models\InsightDashboard;
use CarlJanzell\FilamentInsights\Pages\StandaloneInsightsPage;
use CarlJanzell\FilamentInsights\Support\InsightTemplate;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Filament\CustomerResource;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Filament\OrderInsights;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Filament\OrderResource;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Models\Customer;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Models\CustomerProfile;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Models\Order;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Models\Tag;
use CarlJanzell\FilamentInsights\Widgets\InsightBreakdown;
use CarlJanzell\FilamentInsights\Widgets\InsightChart;
use CarlJanzell\FilamentInsights\Widgets\InsightHero;
use CarlJanzell\FilamentInsights\Widgets\InsightStat;
use CarlJanzell\FilamentInsights\Widgets\InsightTable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

it('keeps legacy flat-list dashboards backward compatible and hides the tab bar from viewers', function () {
    dashboard([statWidget('Total Orders')]);

    signIn(false);

    $this->get(OrderInsights::getUrl())
        ->assertOk()
        ->assertDontSee('role="tablist"', escape: false)
        ->assertSee('Total Orders');

    signIn(true);

    $this->get(OrderInsights::getUrl())
        ->assertOk()
        ->assertSee('role="tablist"', escape: false)
        ->assertSee('Overview')
        ->assertSee('New tab');
});

it('creates blank and template-powered virtual sub-page tabs in one step', function () {
    signIn(true);
    dashboard([statWidget('Initial KPI')]);

    // 1. Blank tab
    $page = Livewire::test(OrderInsights::class)
        ->callAction('addTab', [
            'label' => 'Operations',
            'icon' => 'heroicon-m-bolt',
            'description' => 'Live operational telemetry',
            'starter' => 'blank',
        ])
        ->assertHasNoActionErrors()
        ->assertSet('activeTab', 'operations')
        ->assertSee('No widgets in "Operations" yet')
        ->assertSee('Live operational telemetry');

    expect($page->instance()->getDashboardMounts())->toBe([]);

    // 2. Template-powered tab ("Start from a template" inside + New tab)
    $page->callAction('addTab', [
        'label' => 'Executive View',
        'icon' => 'heroicon-m-sparkles',
        'starter' => 'template',
        'template' => 'observatory',
    ])
        ->assertHasNoActionErrors()
        ->assertSet('activeTab', 'executive-view');

    $saved = InsightDashboard::query()->where('key', OrderInsights::class)->value('widgets');

    expect($saved['version'] ?? null)->toBe(2)
        ->and(array_column($saved['tabs'], 'id'))->toBe(['overview', 'operations', 'executive-view'])
        ->and($saved['tabs'][0]['widgets'])->toHaveCount(1)
        ->and($saved['tabs'][1]['widgets'])->toHaveCount(0)
        ->and($saved['tabs'][2]['widgets'])->not->toBeEmpty()
        ->and($page->instance()->getDashboardMounts())->not->toBeEmpty();
});

it('isolates widget mutations and reordering strictly to the active tab and supports URL tab selection', function () {
    signIn(true);
    InsightDashboard::query()->updateOrCreate(['key' => OrderInsights::class], [
        'widgets' => [
            'version' => 2,
            'tabs' => [
                [
                    'id' => 'overview',
                    'label' => 'Overview',
                    'icon' => null,
                    'description' => '',
                    'widgets' => [statWidget('Tab A First'), statWidget('Tab A Second')],
                ],
                [
                    'id' => 'sales',
                    'label' => 'Sales',
                    'icon' => 'heroicon-m-banknotes',
                    'description' => '',
                    'widgets' => [statWidget('Tab B First'), statWidget('Tab B Second')],
                ],
            ],
        ],
    ]);

    // Deep-link directly to ?tab=sales — only Sales mounts, never Overview
    $salesPage = Livewire::withQueryParams(['tab' => 'sales'])->test(OrderInsights::class);
    $salesMounts = $salesPage->instance()->getDashboardMounts();

    expect(array_column($salesMounts, 'label'))->toBe(['Tab B First', 'Tab B Second']);

    // Reorder Sales widgets — Overview must stay intact
    [$b1, $b2] = array_column($salesMounts, 'key');
    $salesPage->call('reorderWidgets', [$b2, $b1]);

    // Resize a widget on Sales
    $salesPage->call('resizeWidget', $b2, 6);

    $saved = InsightDashboard::query()->where('key', OrderInsights::class)->value('widgets');

    expect(array_column($saved['tabs'][0]['widgets'], 'label'))->toBe(['Tab A First', 'Tab A Second'])
        ->and(array_column($saved['tabs'][1]['widgets'], 'label'))->toBe(['Tab B Second', 'Tab B First'])
        ->and($saved['tabs'][1]['widgets'][0]['span'])->toBe(6);

    // Unknown ?tab=nonexistent falls back cleanly to first tab
    $fallbackPage = Livewire::withQueryParams(['tab' => 'nonexistent'])->test(OrderInsights::class);
    expect($fallbackPage->instance()->resolveActiveTabId())->toBe('overview')
        ->and(array_column($fallbackPage->instance()->getDashboardMounts(), 'label'))->toBe(['Tab A First', 'Tab A Second']);
});

it('lets managers edit, reorder, duplicate, and delete tabs while protecting the final remaining tab', function () {
    signIn(true);
    dashboard([statWidget('Main Stat')]);

    $page = Livewire::test(OrderInsights::class)
        ->callAction('addTab', ['label' => 'Revenue', 'starter' => 'blank'])
        ->assertSet('activeTab', 'revenue');

    // Edit Revenue: rename, add icon, move to position 0 (first)
    $page->mountAction('editTab', ['tab_id' => 'revenue'])
        ->setActionData([
            'label' => 'Finance',
            'icon' => 'heroicon-m-banknotes',
            'description' => 'Monthly finance overview',
            'position' => 0,
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $tabs = $page->instance()->dashboardTabs();
    expect(array_column($tabs, 'label'))->toBe(['Finance', 'Overview'])
        ->and($tabs[0]['icon'])->toBe('heroicon-m-banknotes')
        ->and($tabs[0]['description'])->toBe('Monthly finance overview');

    // Duplicate Overview (with its Main Stat widget)
    $page->call('duplicateTab', 'overview')
        ->assertSet('activeTab', 'overview-copy');

    expect(array_column($page->instance()->dashboardTabs(), 'id'))->toBe(['revenue', 'overview', 'overview-copy'])
        ->and(array_column($page->instance()->getDashboardMounts(), 'label'))->toBe(['Main Stat']);

    // Delete the duplicated active tab -> falls back cleanly to Overview
    $page->mountAction('deleteTab', ['tab_id' => 'overview-copy'])
        ->callMountedAction()
        ->assertSet('activeTab', 'overview');

    expect(array_column($page->instance()->dashboardTabs(), 'id'))->toBe(['revenue', 'overview']);

    // Delete Finance -> leaves 1 tab (Overview); cannot delete the final remaining tab
    $page->mountAction('deleteTab', ['tab_id' => 'revenue'])
        ->callMountedAction();

    expect(array_column($page->instance()->dashboardTabs(), 'id'))->toBe(['overview']);
    $page->assertActionHidden('deleteTab');
});

it('hides empty and column-excluded tabs from viewers and preview mode and forbids viewer tab mutations', function () {
    InsightDashboard::query()->updateOrCreate(['key' => OrderInsights::class], [
        'widgets' => [
            'version' => 2,
            'tabs' => [
                [
                    'id' => 'overview',
                    'label' => 'Overview',
                    'icon' => null,
                    'description' => '',
                    'widgets' => [statWidget('Orders')],
                ],
                [
                    'id' => 'draft',
                    'label' => 'Empty Draft',
                    'icon' => null,
                    'description' => '',
                    'widgets' => [],
                ],
                [
                    'id' => 'restricted',
                    'label' => 'Restricted Channel',
                    'icon' => null,
                    'description' => '',
                    // 'channel' is an excluded column on OrderInsights
                    'widgets' => [statWidget('Channel Count', ['aggregate' => 'count', 'group_by' => 'channel'])],
                ],
                [
                    'id' => 'summary',
                    'label' => 'Summary',
                    'icon' => null,
                    'description' => '',
                    'widgets' => [statWidget('Paid Orders')],
                ],
            ],
        ],
    ]);

    // Viewer sees ONLY Overview & Summary (Empty Draft & Restricted Channel hidden in-memory with 0 queries)
    signIn(false);
    $viewerPage = Livewire::test(OrderInsights::class);
    expect(array_column($viewerPage->instance()->visibleDashboardTabs(), 'id'))->toBe(['overview', 'summary']);

    $this->get(OrderInsights::getUrl())
        ->assertOk()
        ->assertSee('Overview')
        ->assertSee('Summary')
        ->assertDontSee('Empty Draft')
        ->assertDontSee('Restricted Channel')
        ->assertDontSee('New tab');

    // Non-manager cannot duplicate tabs
    $viewerPage->call('duplicateTab', 'overview')->assertForbidden();

    // Manager sees all 4 tabs, then Preview mode hides Empty Draft & Restricted Channel
    signIn(true);
    $managerPage = Livewire::test(OrderInsights::class);
    expect(array_column($managerPage->instance()->visibleDashboardTabs(), 'id'))
        ->toBe(['overview', 'draft', 'restricted', 'summary']);

    $managerPage->callAction('togglePreview')
        ->assertSet('previewing', true);

    expect(array_column($managerPage->instance()->visibleDashboardTabs(), 'id'))
        ->toBe(['overview', 'summary']);
});

it('supports creating a new tab from Templates and moving widgets between tabs in Edit widget', function () {
    signIn(true);
    dashboard([statWidget('Movable KPI')]);

    // Use Templates -> Create as new tab
    $page = Livewire::test(OrderInsights::class)
        ->callAction('useTemplate', [
            'template' => 'snapshot_section',
            'mode' => 'new_tab',
            'new_tab_label' => 'Snapshots',
        ])
        ->assertHasNoActionErrors()
        ->assertSet('activeTab', 'snapshots');

    expect(array_column($page->instance()->dashboardTabs(), 'id'))->toBe(['overview', 'snapshots'])
        ->and($page->instance()->getDashboardMounts())->not->toBeEmpty();

    // Switch back to Overview and move 'Movable KPI' to Snapshots via editWidget
    $page->call('selectTab', 'overview');
    $movableKey = $page->instance()->getDashboardMounts()[0]['key'];

    $page->mountAction('editWidget', ['key' => $movableKey])
        ->setActionData(['tab_id' => 'snapshots'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($page->instance()->getDashboardMounts())->toBe([]);

    $page->call('selectTab', 'snapshots');
    expect(array_column($page->instance()->getDashboardMounts(), 'label'))->toContain('Movable KPI');
});

it('supports optional widget padding presets and omits default icons from template sections', function () {
    signIn(true);

    // Built-in templates do not attach icons to sections by default
    $built = InsightTemplate::build('observatory', OrderResource::class, insights(), 'Orders');
    $sections = array_values(array_filter($built, static fn (array $item): bool => ($item['type'] ?? null) === 'section'));

    expect($sections)->not->toBeEmpty();
    foreach ($sections as $section) {
        expect($section)->not->toHaveKey('icon');
    }

    // Widget padding defaults to 'default' (standard) for canvas charts & tables,
    // and 'none' for KPI stats, breakdown charts (distribution / metric cards), heroes & notes.
    // Footer notes default to transparent surface.
    dashboard([
        statWidget('Default Flush Stat'),
        statWidget('Compact Stat', ['padding' => 'compact']),
        statWidget('Spacious Stat', ['padding' => 'spacious']),
        statWidget('Standard Stat', ['padding' => 'default']),
        ['type' => 'chart', 'chart' => 'bar', 'label' => 'Default Bar', 'aggregate' => 'count', 'group_by' => 'status', 'span' => 6],
        ['type' => 'chart', 'chart' => 'doughnut', 'label' => 'Default Donut', 'aggregate' => 'count', 'group_by' => 'status', 'span' => 6],
        ['type' => 'chart', 'chart' => 'distribution', 'label' => 'Flush Dist', 'aggregate' => 'count', 'group_by' => 'status', 'span' => 6],
        ['type' => 'chart', 'chart' => 'cards', 'label' => 'Flush Cards', 'aggregate' => 'count', 'group_by' => 'status', 'span' => 6],
        ['type' => 'table', 'table_mode' => 'records', 'label' => 'Default Table', 'columns' => ['status'], 'span' => 12],
        ['type' => 'note', 'note_style' => 'footer', 'label' => 'Source', 'body' => 'Live data.', 'span' => 12],
    ]);

    $mounts = Livewire::test(OrderInsights::class)->instance()->getDashboardMounts();
    expect(array_column($mounts, 'padding'))->toBe([
        'none',
        'compact',
        'spacious',
        null,
        null,
        null,
        'none',
        'none',
        null,
        'none',
    ])
        ->and($mounts[9]['surface'])->toBe('transparent');

    $this->get(OrderInsights::getUrl())
        ->assertOk()
        ->assertSee('data-padding="none"', escape: false)
        ->assertSee('data-padding="compact"', escape: false)
        ->assertSee('data-padding="spacious"', escape: false);

    // Optional tab bar background surface persists across saves and renders on the tab bar
    $tabPage = Livewire::test(OrderInsights::class)
        ->callAction('addTab', [
            'label' => 'Clean Tab',
            'starter' => 'blank',
            'tab_surface' => 'transparent',
        ])
        ->assertHasNoActionErrors();

    expect($tabPage->instance()->dashboardTabSurface())->toBe('transparent');

    $this->get(OrderInsights::getUrl())
        ->assertOk()
        ->assertSee('data-surface="transparent"', escape: false);

    // Hero widget text size presets render responsive scale classes
    Livewire::test(InsightHero::class, [
        'config' => ['variant' => 'banner', 'size' => 'xl', 'label' => 'Big Observatory'],
    ])
        ->assertOk()
        ->assertSee('fi-insights-hero--size-xl', escape: false);
});

it('applies curated chart palettes, height presets, border chrome, corner radius, and alignment', function () {
    signIn(true);
    order(['status' => 'paid']);
    order(['status' => 'pending']);

    dashboard([
        [
            'type' => 'chart',
            'label' => 'Ocean Donut',
            'span' => 6,
            'chart' => 'doughnut',
            'aggregate' => 'count',
            'group_by' => 'status',
            'palette' => 'ocean',
            'height' => 'tall',
            'border' => 'accent_left',
            'radius' => 'soft',
        ],
        [
            'type' => 'chart',
            'label' => 'Colorblind Cards',
            'span' => 6,
            'chart' => 'cards',
            'aggregate' => 'count',
            'group_by' => 'status',
            'palette' => 'okabe_ito',
            'border' => 'none',
            'radius' => 'sharp',
        ],
        statWidget('Centered KPI', ['align' => 'center']),
    ]);

    $mounts = Livewire::test(OrderInsights::class)->instance()->getDashboardMounts();
    expect($mounts[0]['height'])->toBe('tall')
        ->and($mounts[0]['border'])->toBe('accent_left')
        ->and($mounts[0]['radius'])->toBe('soft')
        ->and($mounts[1]['border'])->toBe('none')
        ->and($mounts[1]['radius'])->toBe('sharp')
        ->and($mounts[2]['align'])->toBe('center');

    $this->get(OrderInsights::getUrl())
        ->assertOk()
        ->assertSee('data-height="tall"', escape: false)
        ->assertSee('data-border="accent_left"', escape: false)
        ->assertSee('data-radius="soft"', escape: false)
        ->assertSee('data-border="none"', escape: false)
        ->assertSee('data-radius="sharp"', escape: false)
        ->assertSee('data-align="center"', escape: false);

    // Verify InsightChart renders the selected Ocean palette color and tall max-height (320px for round)
    Livewire::test(InsightChart::class, [
        'config' => $mounts[0]['props']['config'],
        'resource' => OrderResource::class,
    ])
        ->assertOk()
        ->assertSee('320px')
        ->assertSee(InsightChart::PALETTES['ocean'][0]);

    // Verify InsightBreakdown renders the Colorblind-Safe palette color
    Livewire::test(InsightBreakdown::class, [
        'config' => $mounts[1]['props']['config'],
        'resource' => OrderResource::class,
    ])
        ->assertOk()
        ->assertSee(InsightChart::PALETTES['okabe_ito'][0]);
});

it('overrides widget date windows via the per-tab global date filter bar without mutating saved config', function () {
    signIn(true);
    InsightDashboard::query()->updateOrCreate(['key' => OrderInsights::class], [
        'widgets' => [
            'version' => 2,
            'tabs' => [
                [
                    'id' => 'overview',
                    'label' => 'Overview',
                    'icon' => null,
                    'description' => '',
                    'show_date_filter' => true,
                    'widgets' => [statWidget('Orders', ['date_column' => 'created_at', 'range' => '90'])],
                ],
            ],
        ],
    ]);

    $page = Livewire::test(OrderInsights::class)
        ->assertSee('Period')
        ->assertSee('30d');

    // Default preserves the widget's saved 90-day range
    expect($page->instance()->getDashboardMounts()[0]['props']['config']['range'])->toBe('90');

    // Selecting '7' overrides mounted widget config to '7' without changing the DB
    $page->call('selectPeriod', '7')->assertSet('activePeriod', '7');
    expect($page->instance()->getDashboardMounts()[0]['props']['config']['range'])->toBe('7');

    // Selecting 'all' clears the range filter dynamically
    $page->call('selectPeriod', 'all')->assertSet('activePeriod', 'all');
    expect($page->instance()->getDashboardMounts()[0]['props']['config'])->not->toHaveKey('range');

    // Persisted DB record still holds original 90-day widget config untouched
    $saved = InsightDashboard::query()->where('key', OrderInsights::class)->value('widgets');
    expect($saved['tabs'][0]['widgets'][0]['range'])->toBe('90');
});

it('groups Add widget, Add section, and Templates into a single header action group and removes export/import', function () {
    signIn(true);

    $page = Livewire::test(OrderInsights::class)
        ->assertActionExists('addWidget')
        ->assertActionExists('addSection')
        ->assertActionExists('useTemplate')
        ->assertActionDoesNotExist('importExport');

    $hasModalMacro = Testable::hasMacro('assertMountedActionModalSeeHtml');

    $addWidgetModal = $page->mountAction('addWidget');
    if ($hasModalMacro) {
        $addWidgetModal
            ->assertMountedActionModalSeeHtml('fi-insights-tile-desc')
            ->assertMountedActionModalSee('Single headline metric with icon and period comparison')
            ->assertMountedActionModalSee('Bars, lines, donuts, breakdowns, and metric cards');
    } else {
        $addWidgetModal
            ->assertSeeHtml('fi-insights-tile-desc')
            ->assertSee('Single headline metric with icon and period comparison')
            ->assertSee('Bars, lines, donuts, breakdowns, and metric cards');
    }

    $templateModal = Livewire::test(OrderInsights::class)->mountAction('useTemplate');
    if ($hasModalMacro) {
        $templateModal
            ->assertMountedActionModalSeeHtml('fi-insights-tile-desc')
            ->assertMountedActionModalSee('Widgets added:')
            ->assertMountedActionModalSee('Hero Banner');
    } else {
        $templateModal
            ->assertSeeHtml('fi-insights-tile-desc')
            ->assertSee('Widgets added:')
            ->assertSee('Hero Banner');
    }
});

it('enforces canViewTab access hook for viewers while allowing managers to edit all tabs', function () {
    $guardedPageClass = new class extends OrderInsights
    {
        public static function getDashboardKey(): string
        {
            return OrderInsights::class;
        }

        public static function canViewTab(string $tabId, array $tab = []): bool
        {
            return $tabId !== 'admin-only';
        }
    };

    InsightDashboard::query()->updateOrCreate(['key' => OrderInsights::class], [
        'widgets' => [
            'version' => 2,
            'tabs' => [
                [
                    'id' => 'public',
                    'label' => 'Public',
                    'icon' => null,
                    'description' => '',
                    'widgets' => [statWidget('Public Stat')],
                ],
                [
                    'id' => 'admin-only',
                    'label' => 'Admin Only',
                    'icon' => null,
                    'description' => '',
                    'widgets' => [statWidget('Secret Stat')],
                ],
            ],
        ],
    ]);

    // Viewer cannot see or select 'admin-only'
    signIn(false);
    $viewerInstance = new $guardedPageClass;
    expect(array_column($viewerInstance->visibleDashboardTabs(), 'id'))->toBe(['public']);
    $viewerInstance->activeTab = 'admin-only';
    expect($viewerInstance->resolveActiveTabId())->toBe('public');

    // Manager outside Preview still sees both tabs to configure them
    signIn(true);
    $managerInstance = new $guardedPageClass;
    expect(array_column($managerInstance->visibleDashboardTabs(), 'id'))->toBe(['public', 'admin-only']);

    // Manager inside Preview sees the viewer-gated tab list
    $managerInstance->previewing = true;
    expect(array_column($managerInstance->visibleDashboardTabs(), 'id'))->toBe(['public']);
});

it('builds all 10 built-in templates cleanly with zero section icons and auto-enables date filters where recommended', function () {
    signIn(true);

    $all = InsightTemplate::all();
    expect(array_keys($all))->toContain(
        'observatory',
        'kpi_command',
        'editorial_brief',
        'pulse_monitor',
        'snapshot_section',
        'trends_section',
        'directory_section',
        'kpi_strip',
        'comparison_matrix',
        'numeric_breakdown',
    );

    foreach (array_keys($all) as $templateId) {
        $built = InsightTemplate::build($templateId, OrderResource::class, insights(), 'Orders');
        expect($built)->not->toBeEmpty();

        foreach ($built as $item) {
            if (($item['type'] ?? null) === 'section') {
                expect($item)->not->toHaveKey('icon');
            }
        }

        // Also degrades cleanly when dataset metadata is unavailable
        $fallback = InsightTemplate::build($templateId, OrderResource::class, null, 'Orders');
        expect($fallback)->not->toBeEmpty();
    }

    // Numeric breakdown generates sum/avg/max KPIs for models with numeric columns (Order has total_cents)
    $numeric = InsightTemplate::build('numeric_breakdown', OrderResource::class, insights(), 'Orders');
    $aggregates = array_values(array_filter(array_column($numeric, 'aggregate')));
    expect($aggregates)->toContain('sum', 'avg', 'max');

    // Launching kpi_command as a new tab auto-enables show_date_filter
    $page = Livewire::test(OrderInsights::class)
        ->callAction('addTab', [
            'label' => 'Command',
            'starter' => 'template',
            'template' => 'kpi_command',
        ])
        ->assertHasNoActionErrors()
        ->assertSet('activeTab', 'command');

    $commandTab = collect($page->instance()->dashboardTabs())->firstWhere('id', 'command');
    expect($commandTab['show_date_filter'])->toBeTrue()
        ->and($commandTab['widget_count'])->toBeGreaterThanOrEqual(4);

    // Launching pulse_monitor via Templates -> Create as new tab also auto-enables show_date_filter
    $page->callAction('useTemplate', [
        'template' => 'pulse_monitor',
        'mode' => 'new_tab',
        'new_tab_label' => 'Pulse',
    ])->assertHasNoActionErrors();

    $pulseTab = collect($page->instance()->dashboardTabs())->firstWhere('id', 'pulse');
    expect($pulseTab['show_date_filter'])->toBeTrue()
        ->and($pulseTab['widget_count'])->toBeGreaterThanOrEqual(3);
});

it('auto-enables global date filter when applying a recommended template into the current tab', function () {
    signIn(true);

    $page = Livewire::test(OrderInsights::class)
        ->callAction('useTemplate', [
            'template' => 'kpi_command',
            'mode' => 'replace',
        ])
        ->assertHasNoActionErrors();

    $overview = collect($page->instance()->dashboardTabs())->firstWhere('id', 'overview');
    expect($overview['show_date_filter'])->toBeTrue();
});

it('moves a section together with all its child widgets when changing tabs in editWidget', function () {
    signIn(true);

    InsightDashboard::create([
        'key' => OrderInsights::class,
        'widgets' => [
            'version' => 2,
            'tabs' => [
                [
                    'id' => 'overview',
                    'label' => 'Overview',
                    'icon' => null,
                    'description' => '',
                    'widgets' => [
                        ['type' => 'section', 'label' => 'Sales Block'],
                        statWidget('Revenue KPI'),
                        statWidget('Orders KPI'),
                        ['type' => 'section', 'label' => 'Keep Here'],
                        statWidget('Stay KPI'),
                    ],
                ],
                [
                    'id' => 'archive',
                    'label' => 'Archive',
                    'icon' => null,
                    'description' => '',
                    'widgets' => [],
                ],
            ],
        ],
    ]);

    $page = Livewire::test(OrderInsights::class);
    $sectionKey = $page->instance()->getDashboardMounts()[0]['key'];

    $page->callAction('editWidget', [
        'type' => 'section',
        'label' => 'Sales Block',
        'tab_id' => 'archive',
    ], ['key' => $sectionKey])
        ->assertHasNoActionErrors();

    $saved = InsightDashboard::where('key', OrderInsights::class)->first()->widgets;
    $overviewLabels = array_column($saved['tabs'][0]['widgets'], 'label');
    $archiveLabels = array_column($saved['tabs'][1]['widgets'], 'label');

    expect($overviewLabels)->toBe(['Keep Here', 'Stay KPI'])
        ->and($archiveLabels)->toBe(['Sales Block', 'Revenue KPI', 'Orders KPI']);
});

it('hides empty sections and deduplicates section anchor IDs in preview mode', function () {
    signIn(true);

    InsightDashboard::create([
        'key' => OrderInsights::class,
        'widgets' => [
            ['type' => 'section', 'label' => 'Empty Heading'],
            ['type' => 'section', 'label' => 'Overview'],
            statWidget('Count A'),
            ['type' => 'section', 'label' => 'Overview'],
            statWidget('Count B'),
        ],
    ]);

    $page = Livewire::test(OrderInsights::class)
        ->assertSeeHtml('id="section-overview"')
        ->assertSeeHtml('id="section-overview-2"')
        ->assertSee('Empty Heading');

    $page->callAction('togglePreview')
        ->assertDontSee('Empty Heading')
        ->assertSeeHtml('id="section-overview"')
        ->assertSeeHtml('id="section-overview-2"');

    $mountLabels = array_column($page->instance()->getDashboardMounts(), 'label');
    expect($mountLabels)->toBe(['Overview', 'Count A', 'Overview', 'Count B']);
});

it('persists, hydrates, renders, and sanitizes horizontal and vertical alignment across sections and widgets', function () {
    signIn(true);

    $page = Livewire::test(OrderInsights::class)
        ->callAction('addSection', [
            'label' => 'Centered Section',
            'align' => 'center',
        ])
        ->assertHasNoActionErrors()
        ->callAction('addWidget', [
            'type' => 'chart',
            'label' => 'Aligned Breakdown',
            'chart' => 'cards',
            'aggregate' => 'count',
            'group_by' => 'status',
            'span' => 6,
            'align' => 'right',
            'valign' => 'center',
        ])
        ->assertHasNoActionErrors()
        ->callAction('addWidget', [
            'type' => 'stat',
            'label' => 'Bottom KPI',
            'aggregate' => 'count',
            'span' => 6,
            'align' => 'center',
            'valign' => 'bottom',
        ])
        ->assertHasNoActionErrors()
        ->callAction('addWidget', [
            'type' => 'stat',
            'label' => 'Default KPI',
            'aggregate' => 'count',
            'span' => 6,
            'align' => 'left',
            'valign' => 'top',
        ])
        ->assertHasNoActionErrors();

    $saved = InsightDashboard::where('key', OrderInsights::class)->first()->widgets;
    expect($saved[0]['align'])->toBe('center')
        ->and($saved[1]['align'])->toBe('right')
        ->and($saved[1]['valign'])->toBe('center')
        ->and($saved[2]['align'])->toBe('center')
        ->and($saved[2]['valign'])->toBe('bottom')
        ->and($saved[3])->not->toHaveKey('align')
        ->and($saved[3])->not->toHaveKey('valign');

    $page->assertSeeHtml('data-align="center"')
        ->assertSeeHtml('data-align="right"')
        ->assertSeeHtml('data-valign="center"')
        ->assertSeeHtml('data-valign="bottom"');
});

it('saves an active tab as a reusable template, lists it under Saved, and deletes it cleanly', function () {
    signIn(true);

    InsightDashboard::create([
        'key' => OrderInsights::class,
        'widgets' => [
            'version' => 2,
            'tabs' => [
                [
                    'id' => 'orders-brief',
                    'label' => 'Orders Brief',
                    'icon' => 'heroicon-m-sparkles',
                    'description' => 'Executive order layout',
                    'show_date_filter' => true,
                    'widgets' => [
                        [
                            'type' => 'stat',
                            'label' => 'Total Orders',
                            'aggregate' => 'count',
                            'span' => 4,
                            'padding' => 'compact',
                            'align' => 'center',
                            'valign' => 'center',
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $page = Livewire::test(OrderInsights::class)
        ->assertSeeHtml('Save tab as reusable template')
        ->callAction('saveTabAsTemplate', [
            'name' => 'Executive Unit Layout',
            'description' => 'Reusable KPI layout',
            'icon' => 'heroicon-m-chart-bar',
            'recommends_date_filter' => true,
        ])
        ->assertHasNoActionErrors();

    $saved = InsightTemplate::saved();
    expect($saved)->toHaveKey('saved_executive_unit_layout')
        ->and($saved['saved_executive_unit_layout']['scope'])->toBe('Saved')
        ->and($saved['saved_executive_unit_layout']['recommends_date_filter'])->toBeTrue()
        ->and(InsightTemplate::all())->toHaveKey('saved_executive_unit_layout')
        ->and(InsightTemplate::isSaved('saved_executive_unit_layout'))->toBeTrue();

    // Viewers cannot see the save-as-template action button or delete saved templates.
    signIn(false);
    Livewire::test(OrderInsights::class)
        ->assertDontSeeHtml('Save tab as reusable template')
        ->assertActionHidden('saveTabAsTemplate')
        ->assertActionHidden('deleteSavedTemplate');

    // Manager can delete the saved template cleanly.
    signIn(true);
    Livewire::test(OrderInsights::class)
        ->callAction('deleteSavedTemplate', [
            'template_id' => 'saved_executive_unit_layout',
        ])
        ->assertHasNoActionErrors();

    expect(InsightTemplate::saved())->toBeEmpty()
        ->and(InsightTemplate::isSaved('saved_executive_unit_layout'))->toBeFalse();
});

it('rebinds a saved template to a different data source while preserving visual styles and remapping columns', function () {
    signIn(true);
    order(['status' => 'paid', 'total' => 500]);
    Customer::create(['name' => 'Acme Corp']);

    $multiPageClass = new class extends StandaloneInsightsPage
    {
        public static function getDashboardKey(): string
        {
            return 'test.multi-source.saved-template';
        }

        public static function getDataSources(): array
        {
            return [
                OrderResource::class => 'Orders',
                CustomerResource::class => 'Customers',
            ];
        }
    };

    InsightDashboard::create([
        'key' => $multiPageClass::getDashboardKey(),
        'widgets' => [
            'version' => 2,
            'tabs' => [
                [
                    'id' => 'orders',
                    'label' => 'Orders',
                    'icon' => null,
                    'description' => '',
                    'show_date_filter' => true,
                    'widgets' => [
                        [
                            'type' => 'hero',
                            'variant' => 'banner',
                            'label' => 'Orders Overview',
                            'highlight' => 'Orders',
                            'metrics' => [
                                ['source' => 'model', 'resource' => OrderResource::class, 'label' => 'Total Orders'],
                            ],
                            'span' => 12,
                            'surface' => 'transparent',
                            'padding' => 'compact',
                        ],
                        [
                            'type' => 'stat',
                            'resource' => OrderResource::class,
                            'label' => 'Total Orders Revenue',
                            'aggregate' => 'sum',
                            'column' => 'total',
                            'date_column' => 'ordered_at',
                            'range' => '30',
                            'filters' => [
                                ['column' => 'status', 'operator' => 'equals', 'value' => 'paid'],
                            ],
                            'span' => 4,
                            'border' => 'accent_left',
                            'radius' => 'soft',
                            'align' => 'center',
                            'valign' => 'center',
                        ],
                        [
                            'type' => 'chart',
                            'resource' => OrderResource::class,
                            'label' => 'Orders by Status',
                            'chart' => 'bar',
                            'aggregate' => 'count',
                            'group_by' => 'status',
                            'span' => 8,
                            'palette' => 'ocean',
                            'surface' => 'frosted',
                        ],
                        [
                            'type' => 'table',
                            'table_mode' => 'records',
                            'resource' => OrderResource::class,
                            'label' => 'Orders Directory',
                            'columns' => ['status', 'total'],
                            'sort_by' => 'total',
                            'span' => 12,
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $page = Livewire::test($multiPageClass::class)
        ->callAction('saveTabAsTemplate', [
            'name' => 'Reusable Observatory',
            'description' => 'Standard multi-source blueprint',
            'icon' => 'heroicon-m-sparkles',
            'recommends_date_filter' => true,
        ])
        ->assertHasNoActionErrors();

    // Launch the saved template as a new tab bound to CustomerResource instead of OrderResource!
    $page->callAction('addTab', [
        'label' => 'Customers',
        'starter' => 'template',
        'template' => 'saved_reusable_observatory',
        'resources' => [CustomerResource::class],
    ])
        ->assertHasNoActionErrors()
        ->assertSet('activeTab', 'customers');

    $saved = InsightDashboard::where('key', $multiPageClass::getDashboardKey())->first()->widgets;
    $customerTab = collect($saved['tabs'])->firstWhere('id', 'customers');
    $widgets = $customerTab['widgets'];

    expect($customerTab['show_date_filter'])->toBeTrue()
        ->and($widgets)->toHaveCount(4)
        // Hero metric and headline rebound to Customers
        ->and($widgets[0]['label'])->toBe('Customers Overview')
        ->and($widgets[0]['highlight'])->toBe('Customers')
        ->and($widgets[0]['metrics'][0]['resource'])->toBe(CustomerResource::class)
        ->and($widgets[0]['metrics'][0]['label'])->toBe('Total Customers')
        ->and($widgets[0]['padding'])->toBe('compact')
        // Stat rebound to CustomerResource: sum(total) smartly remapped to sum(credit_limit), ordered_at -> created_at, filters cleared, styles preserved
        ->and($widgets[1]['resource'])->toBe(CustomerResource::class)
        ->and($widgets[1]['label'])->toBe('Total Customers Revenue')
        ->and($widgets[1]['aggregate'])->toBe('sum')
        ->and($widgets[1]['column'])->toBe('credit_limit')
        ->and($widgets[1]['date_column'])->toBe('created_at')
        ->and($widgets[1])->not->toHaveKey('filters')
        ->and($widgets[1]['border'])->toBe('accent_left')
        ->and($widgets[1]['radius'])->toBe('soft')
        ->and($widgets[1]['align'])->toBe('center')
        ->and($widgets[1]['valign'])->toBe('center')
        // Chart rebound to CustomerResource with valid group_by and preserved palette/surface
        ->and($widgets[2]['resource'])->toBe(CustomerResource::class)
        ->and($widgets[2]['label'])->toBe('Customers by Status')
        ->and($widgets[2]['palette'])->toBe('ocean')
        ->and($widgets[2]['surface'])->toBe('frosted')
        // Records table rebound to Customer display columns
        ->and($widgets[3]['resource'])->toBe(CustomerResource::class)
        ->and($widgets[3]['label'])->toBe('Customers Directory')
        ->and($widgets[3]['columns'])->toContain('name')
        ->and($widgets[3])->not->toHaveKey('sort_by');
});

it('switches a tab data source inside editTab with optional source scoping', function () {
    signIn(true);
    order(['status' => 'paid', 'total' => 250]);
    Customer::create(['name' => 'Beta Co']);

    $multiPageClass = new class extends StandaloneInsightsPage
    {
        public static function getDashboardKey(): string
        {
            return 'test.multi-source.switch-tab';
        }

        public static function getDataSources(): array
        {
            return [
                OrderResource::class => 'Orders',
                CustomerResource::class => 'Customers',
            ];
        }
    };

    InsightDashboard::create([
        'key' => $multiPageClass::getDashboardKey(),
        'widgets' => [
            'version' => 2,
            'tabs' => [
                [
                    'id' => 'ops',
                    'label' => 'Operations',
                    'icon' => null,
                    'description' => '',
                    'widgets' => [
                        [
                            'type' => 'stat',
                            'resource' => OrderResource::class,
                            'label' => 'Total Orders',
                            'aggregate' => 'count',
                            'span' => 6,
                        ],
                        [
                            'type' => 'stat',
                            'resource' => CustomerResource::class,
                            'label' => 'Existing Customers',
                            'aggregate' => 'count',
                            'span' => 6,
                        ],
                    ],
                ],
            ],
        ],
    ]);

    // Switch ONLY OrderResource widgets in the tab to CustomerResource via editTab
    Livewire::test($multiPageClass::class)
        ->callAction('editTab', [
            'label' => 'Customer Ops',
            'tab_surface' => 'frosted',
            'show_date_filter' => false,
            'switch_data_source' => CustomerResource::class,
            'rebind_scope' => OrderResource::class,
            'rebind_titles' => true,
        ], ['tab_id' => 'ops'])
        ->assertHasNoActionErrors();

    $saved = InsightDashboard::where('key', $multiPageClass::getDashboardKey())->first()->widgets;
    $widgets = $saved['tabs'][0]['widgets'];

    expect($saved['tabs'][0]['label'])->toBe('Customer Ops')
        ->and($widgets[0]['resource'])->toBe(CustomerResource::class)
        ->and($widgets[0]['label'])->toBe('Total Customers')
        ->and($widgets[1]['resource'])->toBe(CustomerResource::class)
        ->and($widgets[1]['label'])->toBe('Existing Customers');
});

it('persists, renders, and sanitizes vertical-only padding for sections and non-KPI widgets', function () {
    signIn(true);

    $page = Livewire::test(OrderInsights::class)
        ->callAction('addSection', [
            'label' => 'Airy Section',
            'vpadding' => 'xl',
        ])
        ->assertHasNoActionErrors()
        ->callAction('addWidget', [
            'type' => 'note',
            'note_style' => 'callout',
            'label' => 'Spacious Note',
            'body' => 'Extra vertical breathing room.',
            'span' => 6,
            'vpadding' => 'spacious',
        ])
        ->assertHasNoActionErrors()
        ->callAction('addWidget', [
            'type' => 'stat',
            'label' => 'KPI Without Vpadding',
            'aggregate' => 'count',
            'span' => 6,
            'vpadding' => 'spacious',
        ])
        ->assertHasNoActionErrors();

    $saved = InsightDashboard::where('key', OrderInsights::class)->first()->widgets;

    expect($saved[0]['vpadding'])->toBe('xl')
        ->and($saved[1]['vpadding'])->toBe('spacious')
        ->and($saved[2])->not->toHaveKey('vpadding');

    $page->assertSeeHtml('data-vpadding="xl"')
        ->assertSeeHtml('data-vpadding="spacious"');
});

it('supports optional top and bottom horizontal divider lines on sections', function () {
    signIn(true);

    $page = Livewire::test(OrderInsights::class)
        ->callAction('addSection', [
            'label' => 'Top Line',
            'divider' => 'top',
        ])
        ->assertHasNoActionErrors()
        ->callAction('addSection', [
            'label' => 'Bottom Line',
            'divider' => 'bottom',
        ])
        ->assertHasNoActionErrors()
        ->callAction('addSection', [
            'label' => 'Both Lines',
            'divider' => 'both',
            'divider_weight' => 'bold',
            'divider_opacity' => 'strong',
        ])
        ->assertHasNoActionErrors()
        ->callAction('addSection', [
            'label' => 'No Line',
            'divider' => 'none',
            'divider_weight' => 'heavy',
            'divider_opacity' => 'full',
        ])
        ->assertHasNoActionErrors();

    $saved = InsightDashboard::where('key', OrderInsights::class)->first()->widgets;

    expect($saved[0]['divider'])->toBe('top')
        ->and($saved[0])->not->toHaveKey('divider_weight')
        ->and($saved[0])->not->toHaveKey('divider_opacity')
        ->and($saved[1]['divider'])->toBe('bottom')
        ->and($saved[2]['divider'])->toBe('both')
        ->and($saved[2]['divider_weight'])->toBe('bold')
        ->and($saved[2]['divider_opacity'])->toBe('strong')
        ->and($saved[3])->not->toHaveKey('divider')
        ->and($saved[3])->not->toHaveKey('divider_weight')
        ->and($saved[3])->not->toHaveKey('divider_opacity');

    $page->assertSeeHtml('data-divider="top"')
        ->assertSeeHtml('data-divider="bottom"')
        ->assertSeeHtml('data-divider="both"')
        ->assertSeeHtml('data-divider-weight="bold"')
        ->assertSeeHtml('data-divider-opacity="strong"')
        ->assertSeeHtml('class="fi-insights-section-end"');

    // Bottom horizontal line renders AFTER the section's child widgets, not directly under the header.
    InsightDashboard::where('key', OrderInsights::class)->update([
        'widgets' => [
            ['type' => 'section', 'label' => 'Bounded Section', 'divider' => 'bottom'],
            statWidget('Child Metric'),
        ],
    ]);

    $html = Livewire::test(OrderInsights::class)->html();
    $headerPos = strpos($html, 'Bounded Section');
    $childPos = strpos($html, 'Edit Child Metric');
    $footerPos = strpos($html, 'fi-insights-section-end');

    expect($headerPos)->toBeInt()
        ->and($childPos)->toBeGreaterThan($headerPos)
        ->and($footerPos)->toBeGreaterThan($childPos);
});

it('builds combined multi-model templates when multiple data sources are selected', function () {
    signIn(true);

    // Every built-in template exposes a clear description and widget breakdown list.
    foreach (InsightTemplate::all() as $tpl) {
        expect($tpl['description'])->toBeString()->not->toBe('')
            ->and($tpl['includes'])->toBeArray()->not->toBeEmpty();
    }

    $multiPageClass = new class extends StandaloneInsightsPage
    {
        public static function getDashboardKey(): string
        {
            return 'test.multi-source.combined-template';
        }

        public static function getDataSources(): array
        {
            return [
                OrderResource::class => 'Orders',
                CustomerResource::class => 'Customers',
            ];
        }
    };

    $page = Livewire::test($multiPageClass::class)
        ->callAction('useTemplate', [
            'template' => 'observatory',
            'resources' => [OrderResource::class, CustomerResource::class],
            'mode' => 'replace',
        ])
        ->assertHasNoActionErrors();

    $widgets = InsightDashboard::where('key', $multiPageClass::getDashboardKey())->first()->widgets;

    // Unified top Hero contains live model metrics for BOTH Orders and Customers.
    $heroes = array_values(array_filter($widgets, fn (array $w): bool => ($w['type'] ?? null) === 'hero'));
    expect($heroes)->toHaveCount(1);

    $heroMetricResources = array_column($heroes[0]['metrics'] ?? [], 'resource');
    expect($heroMetricResources)->toContain(OrderResource::class)
        ->and($heroMetricResources)->toContain(CustomerResource::class);

    // Both selected resources have generated data widgets in the combined layout.
    $boundResources = array_values(array_unique(array_filter(array_column($widgets, 'resource'))));
    expect($boundResources)->toContain(OrderResource::class)
        ->and($boundResources)->toContain(CustomerResource::class);

    // Creating a new tab from a template with multiple models also works cleanly.
    $page->callAction('addTab', [
        'label' => 'Combined View',
        'starter' => 'template',
        'template' => 'snapshot_section',
        'resources' => [OrderResource::class, CustomerResource::class],
    ])->assertHasNoActionErrors();

    $doc = InsightDashboard::where('key', $multiPageClass::getDashboardKey())->first()->widgets;
    $combinedTab = $doc['tabs'][count($doc['tabs']) - 1];
    $tabResources = array_values(array_unique(array_filter(array_column($combinedTab['widgets'], 'resource'))));

    expect($combinedTab['label'])->toBe('Combined View')
        ->and($tabResources)->toContain(OrderResource::class)
        ->and($tabResources)->toContain(CustomerResource::class);
});

it('renders shape-matched skeletal loading placeholders for lazy widgets and tab/period switches', function () {
    signIn(true);

    // Every data widget renders a tailored skeleton placeholder matching its visual layout.
    expect((new InsightStat)->placeholder()->render())
        ->toContain('fi-insights-skeleton--stat');
    expect((new InsightChart)->placeholder(['config' => ['chart' => 'doughnut']])->render())
        ->toContain('fi-insights-skeleton--chart')
        ->toContain('fi-insights-skel-donut');
    expect((new InsightBreakdown)->placeholder(['config' => ['chart' => 'cards']])->render())
        ->toContain('fi-insights-skeleton--breakdown')
        ->toContain('fi-insights-skel-mini-grid');
    expect((new InsightTable)->placeholder(['config' => ['height' => 'tall']])->render())
        ->toContain('fi-insights-skeleton--table')
        ->toContain('fi-insights-skeleton--tall');
    expect((new InsightHero)->placeholder(['config' => ['variant' => 'banner']])->render())
        ->toContain('fi-insights-skeleton--hero');

    // Enabling lazyWidgets renders lazy placeholders on initial page load + tab-switching skeleton board.
    dashboard([
        statWidget('Lazy KPI'),
        ['type' => 'chart', 'chart' => 'doughnut', 'label' => 'Lazy Donut', 'aggregate' => 'count', 'group_by' => 'status', 'span' => 6],
        ['type' => 'note', 'note_style' => 'footer', 'label' => 'Static Footnote', 'body' => 'Always eager.', 'span' => 12],
    ]);

    $plugin = FilamentInsightsPlugin::get();
    $plugin->lazyWidgets(true);

    try {
        $this->get(OrderInsights::getUrl())
            ->assertOk()
            ->assertSee('fi-insights-skeleton-board', escape: false)
            ->assertSee('wire:target="selectTab,selectPeriod"', escape: false)
            ->assertSee('fi-insights-skeleton--stat', escape: false)
            ->assertSee('fi-insights-skel-donut', escape: false)
            ->assertSee('Always eager.');
    } finally {
        $plugin->lazyWidgets(false);
    }
});

it('excludes models via config/filament-insights.php, plugin API, wildcards, and insights:exclude-models command', function () {
    $autoDiscoverPage = new class extends StandaloneInsightsPage
    {
        public static function getDashboardKey(): string
        {
            return 'test.standalone.excluded-models';
        }

        public static function getModelPaths(): array
        {
            return [__DIR__.'/../Fixtures/Models'];
        }
    };

    $plugin = FilamentInsightsPlugin::get();
    $configFile = config_path('filament-insights.php');
    $hadConfigFile = file_exists($configFile);
    $originalConfigContents = $hadConfigFile ? file_get_contents($configFile) : null;

    try {
        // Baseline: all fixture models with tables are discovered.
        $autoDiscoverPage::flushDataSourceCache();
        $baseline = $autoDiscoverPage::getFlatDataSources();
        expect($baseline)->toHaveKey(Order::class)
            ->and($baseline)->toHaveKey(Customer::class)
            ->and($baseline)->toHaveKey(CustomerProfile::class)
            ->and($baseline)->toHaveKey(Tag::class);

        // 1. Config-level exact class + wildcard pattern + plugin API exclusion all merge cleanly.
        config()->set('filament-insights.excluded_models', [
            Customer::class,
            '*Profile',
        ]);
        $plugin->excludeModels(['*Tag']);
        $autoDiscoverPage::flushDataSourceCache();

        $filtered = $autoDiscoverPage::getFlatDataSources();
        expect($filtered)->toHaveKey(Order::class)
            ->and($filtered)->not->toHaveKey(Customer::class)
            ->and($filtered)->not->toHaveKey(CustomerProfile::class)
            ->and($filtered)->not->toHaveKey(Tag::class)
            ->and($autoDiscoverPage::resolveWidgetResource(Customer::class))->toBeNull()
            ->and($autoDiscoverPage::resolveWidgetResource(Order::class))
            ->toBe(Order::class);

        // 2. Artisan command creates config/filament-insights.php, merges, and supports --replace.
        $this->artisan('insights:exclude-models', [
            'models' => [Customer::class, 'App\\Models\\Kafka*'],
            '--replace' => true,
        ])->assertSuccessful();

        expect(file_exists($configFile))->toBeTrue();
        $written = require $configFile;
        expect($written['excluded_models'])->toBe([Customer::class, 'App\\Models\\Kafka*']);

        $this->artisan('insights:exclude-models', [
            'models' => ['*Staging'],
        ])->assertSuccessful();

        $merged = require $configFile;
        expect($merged['excluded_models'])->toBe([Customer::class, 'App\\Models\\Kafka*', '*Staging']);
    } finally {
        config()->set('filament-insights.excluded_models', []);
        $plugin->excludeModels([]);
        $autoDiscoverPage::flushDataSourceCache();

        if ($hadConfigFile && $originalConfigContents !== null) {
            file_put_contents($configFile, $originalConfigContents);
        } elseif (file_exists($configFile)) {
            unlink($configFile);
        }
    }
});
