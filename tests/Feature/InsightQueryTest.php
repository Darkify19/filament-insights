<?php

use CarlJanzell\FilamentInsights\Support\InsightQuery;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Filament\CustomerResource;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Filament\OrderResource;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Models\Customer;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Models\CustomerProfile;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Models\Person;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Models\Tag;
use CarlJanzell\FilamentInsights\Tests\Fixtures\Models\User;

it('offers only real, visible columns that suit each role', function () {
    $insights = insights();

    expect($insights->options('numeric'))
        ->toHaveKeys(['total', 'quantity'])
        // Keys and foreign keys are never summed.
        ->not->toHaveKeys(['id', 'customer_id']);

    expect($insights->options('date'))->toHaveKeys(['ordered_at', 'created_at']);

    expect($insights->options('group'))
        ->toHaveKeys(['status', 'customer_id', 'is_paid'])
        // Free text and amounts make one group per row; dates have their own buckets.
        ->not->toHaveKeys(['id', 'notes', 'total', 'ordered_at'])
        ->and($insights->options('group')['customer_id'])->toBe('Customer');

    foreach (['numeric', 'date', 'group'] as $kind) {
        // Hidden, encrypted and page-excluded columns are never offered.
        expect($insights->options($kind))->not->toHaveKeys(['internal_code', 'secret', 'channel']);
    }
});

it('refuses a column that is not offered before it reaches SQL', function (array $config) {
    expect(fn () => insights()->series($config))->toThrow(InvalidArgumentException::class);
})->with([
    'injected sum' => [['aggregate' => 'sum', 'column' => 'total) from users --', 'group_by' => 'status']],
    'encrypted sum' => [['aggregate' => 'sum', 'column' => 'secret', 'group_by' => 'status']],
    'summed key' => [['aggregate' => 'sum', 'column' => 'id', 'group_by' => 'status']],
    'injected group' => [['group_by' => 'status; drop table orders']],
    'hidden group' => [['group_by' => 'internal_code']],
    'excluded group' => [['group_by' => 'channel']],
    'text as date' => [['group_by' => '@day', 'date_column' => 'notes', 'range' => 30]],
]);

it('counts only the records the list page shows', function () {
    order();
    order();
    order(['archived' => true]); // hidden by the resource's getEloquentQuery()
    order(['status' => 'void']); // hidden by the table's modifyQueryUsing()

    expect(insights()->value(['aggregate' => 'count']))->toBe(2.0);
});

it('sums, averages and finds the extremes of a field', function () {
    order(['total' => 100]);
    order(['total' => 250]);
    order(['total' => 50]);

    expect(insights()->value(['aggregate' => 'sum', 'column' => 'total']))->toBe(400.0)
        ->and(round(insights()->value(['aggregate' => 'avg', 'column' => 'total']), 2))->toBe(133.33)
        ->and(insights()->value(['aggregate' => 'min', 'column' => 'total']))->toBe(50.0)
        ->and(insights()->value(['aggregate' => 'max', 'column' => 'total']))->toBe(250.0);
});

it('limits a value to its period and measures the one before it', function () {
    $this->travelTo('2026-03-31 12:00');

    order(['ordered_at' => '2026-03-30']);
    order(['ordered_at' => '2026-03-15']);
    order(['ordered_at' => '2026-02-20']); // previous 30 days
    order(['ordered_at' => '2025-12-01']); // outside both

    $config = ['aggregate' => 'count', 'date_column' => 'ordered_at', 'range' => 30];

    expect(insights()->value($config))->toBe(2.0)
        ->and(insights()->value($config, period: 1))->toBe(1.0)
        ->and(InsightQuery::describe($config))->toBe('Last 30 days')
        ->and(InsightQuery::describe(['aggregate' => 'count']))->toBe('All time');
});

it('labels groups with record titles, enum labels and yes or no', function () {
    $ada = Customer::create(['name' => 'Ada']);
    $lin = Customer::create(['name' => 'Lin']);

    order(['customer_id' => $ada->id, 'is_paid' => true]);
    order(['customer_id' => $ada->id, 'is_paid' => true]);
    order(['customer_id' => $lin->id, 'status' => 'pending']);
    order(['status' => 'pending']);

    $grouped = fn (string $column): array => array_combine(...insights()->series(['group_by' => $column]));

    expect($grouped('customer_id'))->toEqual(['Ada' => 2.0, 'Lin' => 1.0, '(none)' => 1.0])
        ->and($grouped('status'))->toEqual(['Paid' => 2.0, 'Pending' => 2.0])
        ->and($grouped('is_paid'))->toEqual(['Yes' => 2.0, 'No' => 2.0]);
});

it('labels an untitled owner with their name, and a person with their full name', function () {
    $ana = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'secret']);
    $ada = Person::create(['first_name' => 'Ada', 'surname' => 'Lovelace']);

    order(['user_id' => $ana->id]);
    order(['user_id' => $ana->id]);
    order(['person_id' => $ada->id]);

    $grouped = fn (string $column): array => array_combine(...insights()->series(['group_by' => $column]));

    expect($grouped('user_id'))->toEqual(['Ana' => 2.0, '(none)' => 1.0])
        ->and($grouped('user_id'))->not->toHaveKey((string) $ana->id)
        ->and($grouped('person_id'))->toEqual(['Ada Lovelace' => 1.0, '(none)' => 2.0])
        ->and($grouped('person_id'))->not->toHaveKey((string) $ada->id);
});

it('labels a missing owner from another relation that has that id', function () {
    $ada = Person::create(['first_name' => 'Ada', 'surname' => 'Lovelace']);

    order(['user_id' => $ada->id]);

    expect(array_combine(...insights()->series(['group_by' => 'user_id'])))->toEqual(['Ada Lovelace' => 1.0]);
});

it('keeps a top-N chart between 1 and 50 groups', function () {
    order(['quantity' => 1]);
    order(['quantity' => 2]);
    order(['quantity' => 3]);

    expect(insights()->series(['group_by' => 'quantity', 'limit' => 2])[0])->toHaveCount(2)
        ->and(insights()->series(['group_by' => 'quantity', 'limit' => 0])[0])->toHaveCount(1)
        ->and(insights()->series(['group_by' => 'quantity', 'limit' => 999])[0])->toHaveCount(3);
});

it('zero-fills every bucket of a timeline', function () {
    $this->travelTo('2026-03-10 12:00');

    order(['ordered_at' => '2026-03-08 09:00']);
    order(['ordered_at' => '2026-03-08 17:00']);
    order(['ordered_at' => '2026-03-10 08:00']);

    [$labels, $values] = insights()->series(['group_by' => '@day', 'date_column' => 'ordered_at', 'range' => 7]);

    expect($labels)->toBe(['Mar 4', 'Mar 5', 'Mar 6', 'Mar 7', 'Mar 8', 'Mar 9', 'Mar 10'])
        ->and($values)->toBe([0.0, 0.0, 0.0, 0.0, 2.0, 0.0, 1.0]);
});

it('plots only buckets with data when an all-time timeline spans centuries', function () {
    order(['ordered_at' => '0004-01-15']); // a typo'd year
    order(['ordered_at' => '2026-03-01']);

    [$labels] = insights()->series(['group_by' => '@month', 'date_column' => 'ordered_at']);

    expect($labels)->toBe(['Jan 0004', 'Mar 2026']);
});

it('lists every column a widget reads', function () {
    expect(InsightQuery::columnsIn(['column' => 'total', 'date_column' => 'ordered_at', 'group_by' => 'status']))
        ->toBe(['total', 'ordered_at', 'status'])
        ->and(InsightQuery::columnsIn(['group_by' => '@month', 'date_column' => 'ordered_at']))
        ->toBe(['ordered_at'])
        ->and(InsightQuery::columnsIn([
            'aggregate' => 'count',
            'filters' => [
                ['column' => 'status', 'operator' => 'equals', 'value' => 'paid'],
                ['column' => 'channel', 'operator' => 'is_not_null'],
            ],
        ]))
        ->toBe(['status', 'channel']);
});

it('filters stats and series with safe per-widget conditions', function () {
    $ada = Customer::create(['name' => 'Ada']);
    $lin = Customer::create(['name' => 'Lin']);

    order(['customer_id' => $ada->id, 'status' => 'paid', 'total' => 100, 'is_paid' => true, 'notes' => 'Priority rush']);
    order(['customer_id' => $ada->id, 'status' => 'paid', 'total' => 250, 'is_paid' => true, 'notes' => 'Regular']);
    order(['customer_id' => $lin->id, 'status' => 'pending', 'total' => 50, 'is_paid' => false, 'notes' => null]);

    expect(insights()->value([
        'aggregate' => 'count',
        'filters' => [['column' => 'status', 'operator' => 'equals', 'value' => 'paid']],
    ]))->toBe(2.0)
        ->and(insights()->value([
            'aggregate' => 'count',
            'filters' => [['column' => 'status', 'operator' => 'not_equals', 'value' => 'paid']],
        ]))->toBe(1.0)
        ->and(insights()->value([
            'aggregate' => 'count',
            'filters' => [['column' => 'status', 'operator' => 'in', 'value' => ['paid', 'pending']]],
        ]))->toBe(3.0)
        ->and(insights()->value([
            'aggregate' => 'count',
            'filters' => [['column' => 'status', 'operator' => 'not_in', 'value' => 'pending']],
        ]))->toBe(2.0)
        ->and(insights()->value([
            'aggregate' => 'sum',
            'column' => 'total',
            'filters' => [
                ['column' => 'is_paid', 'operator' => 'equals', 'value' => '1'],
                ['column' => 'total', 'operator' => 'gte', 'value' => 150],
            ],
        ]))->toBe(250.0)
        ->and(insights()->value([
            'aggregate' => 'count',
            'filters' => [['column' => 'notes', 'operator' => 'contains', 'value' => 'rush']],
        ]))->toBe(1.0)
        ->and(insights()->value([
            'aggregate' => 'count',
            'filters' => [['column' => 'notes', 'operator' => 'is_null']],
        ]))->toBe(1.0)
        ->and(insights()->value([
            'aggregate' => 'count',
            'filters' => [['column' => 'notes', 'operator' => 'is_not_null']],
        ]))->toBe(2.0);
});

it('refuses disallowed filter columns and operators before they reach SQL', function (array $filter) {
    expect(fn () => insights()->value(['aggregate' => 'count', 'filters' => [$filter]]))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'injected column' => [['column' => 'status; drop table orders', 'operator' => 'equals', 'value' => 'paid']],
    'hidden column' => [['column' => 'internal_code', 'operator' => 'equals', 'value' => 'x']],
    'encrypted column' => [['column' => 'secret', 'operator' => 'is_not_null']],
    'excluded column' => [['column' => 'channel', 'operator' => 'equals', 'value' => 'web']],
    'unknown operator' => [['column' => 'status', 'operator' => 'raw_sql', 'value' => 'paid']],
]);

it('counts unique values with count_distinct', function () {
    $ada = Customer::create(['name' => 'Ada']);
    $lin = Customer::create(['name' => 'Lin']);

    order(['customer_id' => $ada->id]);
    order(['customer_id' => $ada->id]);
    order(['customer_id' => $lin->id]);

    expect(insights()->value(['aggregate' => 'count_distinct', 'column' => 'customer_id']))->toBe(2.0);
});

it('supports calendar period presets and hourly buckets', function () {
    $this->travelTo('2026-03-10 14:30:00');

    order(['ordered_at' => '2026-03-10 09:15:00']);
    order(['ordered_at' => '2026-03-10 09:45:00']);
    order(['ordered_at' => '2026-03-09 11:00:00']); // yesterday

    $todayConfig = ['aggregate' => 'count', 'date_column' => 'ordered_at', 'range' => 'today'];

    expect(insights()->value($todayConfig))->toBe(2.0)
        ->and(insights()->value($todayConfig, period: 1))->toBe(1.0)
        ->and(InsightQuery::describe($todayConfig))->toBe('Today')
        ->and(InsightQuery::describe(['date_column' => 'ordered_at', 'range' => 'this_month']))->toBe('This month');

    [$labels, $values] = insights()->series([...$todayConfig, 'group_by' => '@hour']);

    expect($labels)->toHaveCount(24)
        ->and($labels[9])->toBe('9 AM')
        ->and($values[9])->toBe(2.0);
});

it('suggests enum, boolean and relation value options for filters and summarizes them', function () {
    $ada = Customer::create(['name' => 'Ada']);
    $insights = insights();

    expect($insights->filterValueOptions('status'))->toHaveKeys(['paid', 'pending', 'void'])
        ->and($insights->filterValueOptions('status')['paid'])->toBe('Paid')
        ->and($insights->filterValueOptions('is_paid'))->toBe(['1' => 'Yes', '0' => 'No'])
        ->and($insights->filterValueOptions('customer_id')[(string) $ada->id])->toBe('Ada')
        ->and($insights->filterSummary([
            'filters' => [
                ['column' => 'status', 'operator' => 'equals', 'value' => 'paid'],
                ['column' => 'is_paid', 'operator' => 'equals', 'value' => '1'],
            ],
        ]))->toBe('Status is Paid · Is Paid is Yes');
});

it('shows money in the plugin currency only when a widget asks for it', function () {
    expect(InsightQuery::currencyFor(['format' => 'money']))->toBe('PHP')
        ->and(InsightQuery::currencyFor(['format' => 'number']))->toBeNull()
        ->and(InsightQuery::currencyFor([]))->toBeNull();
});

it('discovers 1-hop relationship fields while hiding related hidden columns and exclusions', function () {
    $orders = new InsightQuery(OrderResource::class, ['channel', 'customer.credit_limit', 'owner.*']);
    $customers = new InsightQuery(CustomerResource::class);

    expect($orders->options('group'))
        ->toHaveKeys(['status', 'customer.tier', 'customer.is_vip'])
        ->not->toHaveKeys(['customer.secret_note', 'owner.email', 'tags.name'])
        ->and($orders->options('numeric'))
        ->toHaveKeys(['total', 'tags.weight'])
        ->not->toHaveKeys(['customer.credit_limit'])
        ->and($orders->options('filter'))
        ->toHaveKeys(['customer.tier', 'customer.is_vip', 'tags.name', '@rel:tags'])
        ->not->toHaveKeys(['customer.secret_note', 'owner.email'])
        ->and($orders->options('distinct'))
        ->toHaveKeys(['status', 'customer.tier'])
        ->not->toHaveKeys(['tags.name', '@rel:tags'])
        ->and($orders->options('related_count'))
        ->toBe(['tags' => 'Tags']);

    // Grouped options organize base and related models cleanly for Filament Select optgroups.
    expect($orders->groupedOptions('group'))->toHaveKeys(['Order', 'Customer (related)'])
        ->and($orders->groupedOptions('group')['Customer (related)'])->toHaveKey('customer.tier', 'Tier');

    // Excluding a BelongsTo foreign key also hides that relation's dot-columns.
    $fkExcluded = new InsightQuery(OrderResource::class, ['user_id']);
    expect($fkExcluded->options('group'))->not->toHaveKey('owner.email')
        ->and($fkExcluded->excludesWidget(['group_by' => 'owner.email']))->toBeTrue();

    // HasOne and HasMany on CustomerResource.
    expect($customers->options('group'))->toHaveKeys(['tier', 'profile.country'])
        ->and($customers->options('related_count'))->toBe(['orders' => 'Orders'])
        ->and($customers->options('numeric'))->toHaveKeys(['credit_limit', 'orders.total'])
        ->and($customers->options('filter'))->toHaveKeys(['profile.country', 'orders.status', '@rel:orders']);
});

it('groups, filters, and aggregates across BelongsTo and HasOne relationships without duplicate joins', function () {
    $gold = Customer::create(['name' => 'Ada', 'tier' => 'gold', 'is_vip' => true, 'credit_limit' => 1000]);
    $silver = Customer::create(['name' => 'Lin', 'tier' => 'silver', 'is_vip' => false, 'credit_limit' => 300]);
    CustomerProfile::create(['customer_id' => $gold->id, 'country' => 'PH']);
    CustomerProfile::create(['customer_id' => $silver->id, 'country' => 'JP']);

    order(['customer_id' => $gold->id, 'total' => 120, 'status' => 'paid']);
    order(['customer_id' => $gold->id, 'total' => 80, 'status' => 'pending']);
    order(['customer_id' => $silver->id, 'total' => 50, 'status' => 'paid']);
    order(['customer_id' => null, 'total' => 25, 'status' => 'paid']);

    $orders = insights();

    // Group orders by related BelongsTo attribute.
    expect(array_combine(...$orders->series(['group_by' => 'customer.tier'])))
        ->toEqual(['gold' => 2.0, 'silver' => 1.0, '(none)' => 1.0]);

    // Filter AND group on the same BelongsTo relation (deduplicated LEFT JOIN).
    expect(array_combine(...$orders->series([
        'aggregate' => 'sum',
        'column' => 'total',
        'group_by' => 'customer.tier',
        'filters' => [
            ['column' => 'customer.is_vip', 'operator' => 'equals', 'value' => '1'],
        ],
    ])))->toEqual(['gold' => 200.0]);

    // Aggregate numeric & distinct columns on BelongsTo relation.
    expect($orders->value(['aggregate' => 'count_distinct', 'column' => 'customer.tier']))->toBe(2.0)
        ->and($orders->value(['aggregate' => 'max', 'column' => 'customer.credit_limit']))->toBe(1000.0)
        ->and($orders->filterValueOptions('customer.is_vip'))->toBe(['1' => 'Yes', '0' => 'No'])
        ->and($orders->filterSummary([
            'filters' => [['column' => 'customer.is_vip', 'operator' => 'equals', 'value' => '1']],
        ]))->toBe('Customer → Is Vip is Yes');

    // HasOne grouping & filtering on CustomerResource.
    $customers = new InsightQuery(CustomerResource::class);
    expect(array_combine(...$customers->series(['group_by' => 'profile.country'])))
        ->toEqual(['PH' => 1.0, 'JP' => 1.0])
        ->and($customers->value([
            'aggregate' => 'count',
            'filters' => [['column' => 'profile.country', 'operator' => 'equals', 'value' => 'PH']],
        ]))->toBe(1.0);
});

it('filters and aggregates HasMany relationships accurately without multiplying parent rows', function () {
    $ada = Customer::create(['name' => 'Ada', 'tier' => 'gold']);
    $grace = Customer::create(['name' => 'Grace', 'tier' => 'gold']);
    $lin = Customer::create(['name' => 'Lin', 'tier' => 'silver']);
    Customer::create(['name' => 'Zero', 'tier' => 'silver']); // 0 orders

    // Ada: 3 orders totaling 300 (avg 100). Grace: 1 order of 100. Lin: 1 order of 50.
    // Overall weighted avg across all 5 orders = 450 / 5 = 90 (not average-of-averages!).
    order(['customer_id' => $ada->id, 'total' => 100, 'status' => 'paid']);
    order(['customer_id' => $ada->id, 'total' => 100, 'status' => 'paid']);
    order(['customer_id' => $ada->id, 'total' => 100, 'status' => 'pending']);
    order(['customer_id' => $grace->id, 'total' => 100, 'status' => 'paid']);
    order(['customer_id' => $lin->id, 'total' => 50, 'status' => 'pending']);

    $customers = new InsightQuery(CustomerResource::class);

    // related_count value and grouped series.
    expect($customers->value(['aggregate' => 'related_count', 'column' => 'orders']))->toBe(5.0)
        ->and(array_combine(...$customers->series([
            'aggregate' => 'related_count',
            'column' => 'orders',
            'group_by' => 'tier',
        ])))->toEqual(['gold' => 4.0, 'silver' => 1.0]);

    // Plural numeric aggregates: sum, exact weighted avg, min, max.
    expect($customers->value(['aggregate' => 'sum', 'column' => 'orders.total']))->toBe(450.0)
        ->and($customers->value(['aggregate' => 'avg', 'column' => 'orders.total']))->toBe(90.0)
        ->and($customers->value(['aggregate' => 'min', 'column' => 'orders.total']))->toBe(50.0)
        ->and($customers->value(['aggregate' => 'max', 'column' => 'orders.total']))->toBe(100.0)
        ->and(array_combine(...$customers->series([
            'aggregate' => 'sum',
            'column' => 'orders.total',
            'group_by' => 'tier',
        ])))->toEqual(['gold' => 400.0, 'silver' => 50.0]);

    // whereHas child attribute filter counts each matching parent once (no multiplication).
    expect($customers->value([
        'aggregate' => 'count',
        'filters' => [['column' => 'orders.status', 'operator' => 'equals', 'value' => 'paid']],
    ]))->toBe(2.0);

    // Relation existence filters (@rel:orders).
    expect($customers->value([
        'aggregate' => 'count',
        'filters' => [['column' => '@rel:orders', 'operator' => 'is_not_null']],
    ]))->toBe(3.0)
        ->and($customers->value([
            'aggregate' => 'count',
            'filters' => [['column' => '@rel:orders', 'operator' => 'is_null']],
        ]))->toBe(1.0)
        ->and($customers->filterSummary([
            'filters' => [['column' => '@rel:orders', 'operator' => 'is_not_null']],
        ]))->toBe('Orders has any');
});

it('filters and aggregates BelongsToMany relationships safely', function () {
    $urgent = Tag::create(['name' => 'urgent', 'weight' => 10]);
    $vip = Tag::create(['name' => 'vip', 'weight' => 5]);

    $first = order(['status' => 'paid']);
    $first->tags()->attach([$urgent->id, $vip->id]);

    $second = order(['status' => 'pending']);
    $second->tags()->attach([$vip->id]);

    order(['status' => 'pending']); // untagged

    $orders = insights();

    expect($orders->value(['aggregate' => 'related_count', 'column' => 'tags']))->toBe(3.0)
        ->and($orders->value(['aggregate' => 'sum', 'column' => 'tags.weight']))->toBe(20.0)
        ->and(array_combine(...$orders->series([
            'aggregate' => 'related_count',
            'column' => 'tags',
            'group_by' => 'status',
        ])))->toEqual(['Paid' => 2.0, 'Pending' => 1.0])
        ->and($orders->value([
            'aggregate' => 'count',
            'filters' => [['column' => 'tags.name', 'operator' => 'equals', 'value' => 'urgent']],
        ]))->toBe(1.0)
        ->and($orders->value([
            'aggregate' => 'count',
            'filters' => [['column' => '@rel:tags', 'operator' => 'is_not_null']],
        ]))->toBe(2.0)
        ->and($orders->value([
            'aggregate' => 'count',
            'filters' => [['column' => '@rel:tags', 'operator' => 'is_null']],
        ]))->toBe(1.0);
});

it('refuses disallowed, hidden, injected, or multi-hop relationship specs before SQL', function (array $config) {
    expect(fn () => insights()->value($config))->toThrow(InvalidArgumentException::class);
})->with([
    'hidden related column' => [['aggregate' => 'count', 'filters' => [['column' => 'customer.secret_note', 'operator' => 'is_not_null']]]],
    'unknown relation' => [['aggregate' => 'count', 'filters' => [['column' => 'ghost.name', 'operator' => 'equals', 'value' => 'x']]]],
    'multi-hop relation' => [['aggregate' => 'count', 'filters' => [['column' => 'customer.profile.country', 'operator' => 'equals', 'value' => 'PH']]]],
    'plural count_distinct' => [['aggregate' => 'count_distinct', 'column' => 'tags.name']],
    'invalid related_count relation' => [['aggregate' => 'related_count', 'column' => 'customer']],
    'injected related_count' => [['aggregate' => 'related_count', 'column' => 'tags; drop table orders']],
    'invalid @rel operator' => [['aggregate' => 'count', 'filters' => [['column' => '@rel:tags', 'operator' => 'contains', 'value' => '1']]]],
    'unknown @rel relation' => [['aggregate' => 'count', 'filters' => [['column' => '@rel:customer', 'operator' => 'is_not_null']]]],
]);

it('refuses grouping by a plural relationship column', function () {
    expect(fn () => insights()->series(['group_by' => 'tags.name']))->toThrow(InvalidArgumentException::class);
});

it('ignores null date rows in all-time timelines and stacked timelines without crashing', function () {
    order(['ordered_at' => null, 'status' => 'paid']);
    order(['ordered_at' => '2026-02-10 10:00:00', 'status' => 'paid']);
    order(['ordered_at' => '2026-02-12 10:00:00', 'status' => 'pending']);

    [$labels, $values] = insights()->series([
        'aggregate' => 'count',
        'group_by' => '@day',
        'date_column' => 'ordered_at',
    ]);

    expect($labels)->toBe(['Feb 10', 'Feb 11', 'Feb 12'])
        ->and($values)->toBe([1.0, 0.0, 1.0]);

    $stacked = insights()->stackedSeries([
        'aggregate' => 'count',
        'group_by' => '@day',
        'stack_by' => 'status',
        'date_column' => 'ordered_at',
    ]);

    expect($stacked['labels'])->toBe(['Feb 10', 'Feb 11', 'Feb 12'])
        ->and($stacked['totals'])->toBe([1.0, 0.0, 1.0]);
});

it('reports exact totalCount for records both under and over the configured limit', function () {
    order(['total' => 10]);
    order(['total' => 20]);
    order(['total' => 30]);

    $under = insights()->records(['columns' => ['status', 'total'], 'limit' => 10]);
    $over = insights()->records(['columns' => ['status', 'total'], 'limit' => 2]);

    expect($under['rows'])->toHaveCount(3)
        ->and($under['totalCount'])->toBe(3)
        ->and($over['rows'])->toHaveCount(2)
        ->and($over['totalCount'])->toBe(3);
});
