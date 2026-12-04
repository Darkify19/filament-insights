<?php

use CarlJanzell\FilamentInsights\Tests\Fixtures\Filament\CustomerResource;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Filament\OrderResource;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Models\Customer;
use CarlJanzell\FilamentInsights\Widgets\InsightBreakdown;
use CarlJanzell\FilamentInsights\Widgets\InsightChart;
use CarlJanzell\FilamentInsights\Widgets\InsightHero;
use CarlJanzell\FilamentInsights\Widgets\InsightNote;
use CarlJanzell\FilamentInsights\Widgets\InsightStat;
use CarlJanzell\FilamentInsights\Widgets\InsightTable;
use Filament\Support\RawJs;
use Illuminate\Support\Number;
use Livewire\Livewire;

/**
 * @param  class-string  $widget
 * @param  array<string, mixed>  $config
 */
function widget(string $widget, array $config): object
{
    return Livewire::test($widget, ['config' => $config, 'resource' => OrderResource::class])->instance();
}

/**
 * Calls one of the widget's protected methods, the way Filament does when it renders.
 */
function invoke(object $widget, string $method): mixed
{
    return (fn () => $this->{$method}())->call($widget);
}

it('shows a stat with its change against the previous period', function () {
    $this->travelTo('2026-03-31 12:00');

    order(['ordered_at' => '2026-03-30']);
    order(['ordered_at' => '2026-03-20']);
    order(['ordered_at' => '2026-02-20']);

    Livewire::test(InsightStat::class, [
        'config' => ['label' => 'Orders', 'aggregate' => 'count', 'date_column' => 'ordered_at', 'range' => 30],
        'resource' => OrderResource::class,
    ])
        ->assertSee('Orders')
        ->assertSee('Last 30 days · +100% vs previous')
        ->assertDontSeeHtml('fi-wi-stats-overview-stat-chart');
});

it('shows an amount as money in the plugin currency', function () {
    order(['total' => 1250.5]);

    Livewire::test(InsightStat::class, [
        'config' => ['label' => 'Revenue', 'aggregate' => 'sum', 'column' => 'total', 'format' => 'money'],
        'resource' => OrderResource::class,
    ])
        ->assertSee(Number::currency(1250.5, 'PHP'))
        ->assertSee('All time');
});

it('charts each group, coloured slice by slice when round', function () {
    order();
    order();
    order(['status' => 'pending']);

    $data = invoke(widget(InsightChart::class, ['label' => 'By status', 'chart' => 'pie', 'group_by' => 'status']), 'getData');

    expect($data['labels'])->toBe(['Paid', 'Pending'])
        ->and($data['datasets'][0]['data'])->toBe([2.0, 1.0])
        ->and($data['datasets'][0]['backgroundColor'])->toHaveCount(2);
});

it('falls back to a bar chart for an unknown chart type', function () {
    expect(invoke(widget(InsightChart::class, ['chart' => '"><script>', 'group_by' => 'status']), 'getType'))->toBe('bar');
});

it('formats money axes and tooltips in the browser', function () {
    $options = invoke(widget(InsightChart::class, ['chart' => 'bar', 'aggregate' => 'sum', 'column' => 'total', 'format' => 'money', 'group_by' => 'status']), 'getOptions');

    expect($options)->toBeInstanceOf(RawJs::class)
        ->and((string) $options)->toContain("currency: 'PHP'");
});

it('renders stat notes, filters, custom colors and icons', function () {
    order(['status' => 'paid']);
    order(['status' => 'pending']);

    Livewire::test(InsightStat::class, [
        'config' => [
            'label' => 'Paid orders',
            'description' => 'Settled only',
            'aggregate' => 'count',
            'color' => 'success',
            'icon' => 'heroicon-m-check-circle',
            'filters' => [['column' => 'status', 'operator' => 'equals', 'value' => 'paid']],
            'show_filters' => true,
        ],
        'resource' => OrderResource::class,
    ])
        ->assertSee('Paid orders')
        ->assertSee('1')
        ->assertSee('Settled only · All time · Status is Paid');
});

it('applies accent colors and filters on charts', function () {
    order(['status' => 'paid', 'total' => 100]);
    order(['status' => 'pending', 'total' => 50]);

    $chart = widget(InsightChart::class, [
        'label' => 'Paid totals',
        'description' => 'Approved only',
        'chart' => 'bar',
        'color' => 'danger',
        'aggregate' => 'sum',
        'column' => 'total',
        'group_by' => 'status',
        'filters' => [['column' => 'status', 'operator' => 'equals', 'value' => 'paid']],
        'show_filters' => true,
    ]);

    $data = invoke($chart, 'getData');

    expect($data['labels'])->toBe(['Paid'])
        ->and($data['datasets'][0]['data'])->toBe([100.0])
        ->and($data['datasets'][0]['borderColor'])->toBe('#ef4444')
        ->and($chart->getDescription())->toBe('Approved only · All time · Status is Paid');
});

it('renders a records list table with formatted columns, live search, sorting, and filters', function () {
    order(['status' => 'paid', 'total' => 300, 'is_paid' => true]);
    order(['status' => 'pending', 'total' => 100, 'is_paid' => false]);

    Livewire::test(InsightTable::class, [
        'config' => [
            'label' => 'Recent Orders',
            'description' => 'All orders',
            'columns' => ['status', 'total', 'is_paid'],
            'sort_by' => 'total',
            'sort_direction' => 'desc',
            'limit' => 10,
            'searchable' => true,
        ],
        'resource' => OrderResource::class,
    ])
        ->assertSee('Recent Orders')
        ->assertSee('All orders · All time')
        ->assertSee('Paid')
        ->assertSee('Pending')
        ->assertSee('300')
        ->assertSee('100')
        ->assertSee('Yes')
        ->assertSee('No')
        ->set('search', 'paid')
        ->assertSee('300')
        ->assertDontSee('Pending');
});

it('renders an empty state when no records match a table filter', function () {
    order(['status' => 'paid', 'total' => 100]);

    Livewire::test(InsightTable::class, [
        'config' => [
            'label' => 'Pending Only',
            'columns' => ['status', 'total'],
            'filters' => [['column' => 'status', 'operator' => 'equals', 'value' => 'pending']],
        ],
        'resource' => OrderResource::class,
    ])->assertSee('No matching records');
});

it('renders records tables with BelongsTo titles and stats with related filters', function () {
    $ada = Customer::create(['name' => 'Ada', 'tier' => 'Gold', 'is_vip' => true]);
    $lin = Customer::create(['name' => 'Lin', 'tier' => 'Silver', 'is_vip' => false]);

    order(['customer_id' => $ada->id, 'total' => 100]);
    order(['customer_id' => $ada->id, 'total' => 100]);
    order(['customer_id' => $ada->id, 'total' => 100]);
    order(['customer_id' => $lin->id, 'total' => 50]);

    Livewire::test(InsightTable::class, [
        'config' => [
            'label' => 'Customer Directory',
            'columns' => ['name', 'tier', 'is_vip'],
            'sort_by' => 'name',
            'sort_direction' => 'asc',
        ],
        'resource' => CustomerResource::class,
    ])
        ->assertSee('Customer Directory')
        ->assertSee('Ada')
        ->assertSee('Lin')
        ->assertSee('Gold')
        ->assertSee('Silver');

    Livewire::test(InsightStat::class, [
        'config' => [
            'label' => 'VIP Orders',
            'aggregate' => 'count',
            'filters' => [['column' => 'customer.is_vip', 'operator' => 'equals', 'value' => '1']],
            'show_filters' => true,
        ],
        'resource' => OrderResource::class,
    ])
        ->assertSee('VIP Orders')
        ->assertSee('3')
        ->assertSee('Customer → Is Vip is Yes');
});

it('renders modern horizontal bar, stacked bar, doughnut center KPI, and breakdown widgets', function () {
    order(['status' => 'paid', 'total' => 200, 'is_paid' => true]);
    order(['status' => 'paid', 'total' => 100, 'is_paid' => true]);
    order(['status' => 'pending', 'total' => 100, 'is_paid' => false]);

    $horizontal = widget(InsightChart::class, [
        'label' => 'By Status (Horizontal)',
        'chart' => 'horizontal_bar',
        'aggregate' => 'sum',
        'column' => 'total',
        'group_by' => 'status',
    ]);
    expect(invoke($horizontal, 'getType'))->toBe('bar')
        ->and((string) invoke($horizontal, 'getOptions'))->toContain("indexAxis: 'y'");

    $stacked = widget(InsightChart::class, [
        'label' => 'Stacked by Paid Flag',
        'chart' => 'stacked_bar',
        'aggregate' => 'count',
        'group_by' => 'status',
        'stack_by' => 'is_paid',
    ]);
    $stackedData = invoke($stacked, 'getData');
    expect($stackedData['labels'])->toBe(['Paid', 'Pending'])
        ->and($stackedData['datasets'])->toHaveCount(2);

    Livewire::test(InsightChart::class, [
        'config' => [
            'label' => 'Revenue Share',
            'chart' => 'doughnut',
            'aggregate' => 'sum',
            'column' => 'total',
            'group_by' => 'status',
        ],
        'resource' => OrderResource::class,
    ])
        ->assertSee('Revenue Share')
        ->assertSee('400')
        ->assertSee('Paid leads at 75.0% (300).');

    Livewire::test(InsightBreakdown::class, [
        'config' => [
            'label' => 'Status Distribution',
            'chart' => 'distribution',
            'aggregate' => 'sum',
            'column' => 'total',
            'group_by' => 'status',
        ],
        'resource' => OrderResource::class,
    ])
        ->assertSee('Status Distribution')
        ->assertSee('75.0%')
        ->assertSee('25.0%');

    Livewire::test(InsightBreakdown::class, [
        'config' => [
            'label' => 'Status Metric Cards',
            'chart' => 'cards',
            'aggregate' => 'sum',
            'column' => 'total',
            'group_by' => 'status',
            'show_insight' => false,
        ],
        'resource' => OrderResource::class,
    ])
        ->assertSee('Status Metric Cards')
        ->assertSee('75.0% of total')
        ->assertDontSee('Paid leads at');
});

it('renders editorial hero banners and note blocks with safe URL sanitization', function () {
    order(['status' => 'paid', 'total' => 100]);
    order(['status' => 'pending', 'total' => 50]);

    Livewire::test(InsightHero::class, [
        'config' => [
            'variant' => 'split',
            'eyebrow' => 'Live Dashboard',
            'label' => 'Order Performance Observatory',
            'highlight' => 'Performance',
            'description' => 'Live order metrics.',
            'metrics' => [
                ['source' => 'model', 'resource' => OrderResource::class, 'label' => 'Orders'],
                ['source' => 'custom', 'value' => '98%', 'label' => 'Fulfilled'],
            ],
            'cards' => [
                ['icon' => 'heroicon-m-chart-bar', 'title' => 'Overview', 'subtitle' => 'Jump down', 'url' => '#section-overview'],
                ['icon' => 'heroicon-m-sparkles', 'title' => 'Blocked', 'url' => 'javascript:alert(1)'],
            ],
        ],
    ])
        ->assertSee('Live Dashboard')
        ->assertSeeHtml('<span class="fi-insights-hero-accent">Performance</span>')
        ->assertSee('2')
        ->assertSee('98%')
        ->assertSeeHtml('href="#section-overview"')
        ->assertDontSeeHtml('href="javascript:alert(1)"');

    Livewire::test(InsightNote::class, [
        'config' => [
            'note_style' => 'footer',
            'label' => 'Source',
            'body' => 'Calculated live from order records.',
        ],
    ])
        ->assertSee('Source')
        ->assertSee('Calculated live from order records.');
});

it('blocks protocol-relative URLs in InsightHero::sanitizeUrl while allowing safe links', function () {
    expect(InsightHero::sanitizeUrl('#section-overview'))->toBe('#section-overview')
        ->and(InsightHero::sanitizeUrl('/admin/orders'))->toBe('/admin/orders')
        ->and(InsightHero::sanitizeUrl('https://example.com/reports'))->toBe('https://example.com/reports')
        ->and(InsightHero::sanitizeUrl('//evil.com/phish'))->toBeNull()
        ->and(InsightHero::sanitizeUrl('/\\evil.com/phish'))->toBeNull()
        ->and(InsightHero::sanitizeUrl('javascript:alert(1)'))->toBeNull();
});
