## Filament Insights (carljanzell/filament-insights)

Admin-built stat and chart dashboards on any Filament resource, for Filament 3.3, 4 and 5. A dashboard is a page under one resource. Admins add stats and charts from an **Edit dashboard** slide-over and drag them into order. No data-source classes: every number is a query over the resource's own list-page table query, so a chart counts exactly the records its viewer could see there (`getEloquentQuery()` and the table's `modifyQueryUsing()` both apply).

### Install

@verbatim
<code-snippet name="Install" lang="bash">
composer require carljanzell/filament-insights:^0.5
php artisan migrate
php artisan filament:assets
</code-snippet>
@endverbatim

- `migrate` creates `insight_dashboards` (one row per insights page). The package's migration loads automatically; nothing to publish.
- `filament:assets` publishes the motion scripts. Most apps get this from `filament:upgrade`. Without them the dashboard works the same, just without animation.
- No config file, no service provider to register (auto-discovered). All panel setup is on the plugin object.

### Register on a panel and add a page

@verbatim
<code-snippet name="Plugin on a panel" lang="php">
use CarlJanzell\FilamentInsights\FilamentInsightsPlugin;

$panel->plugin(
    FilamentInsightsPlugin::make()
        ->canManage(fn (): bool => auth()->user()?->hasRole('super_admin') ?? false)
        ->widgets([UsageStatsOverviewWidget::class])
        ->currency('PHP'),
);
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Insights page under a resource" lang="php">
use CarlJanzell\FilamentInsights\Pages\InsightsPage;

class AttendanceInsights extends InsightsPage
{
    protected static string $resource = AttendanceResource::class;
}

// AttendanceResource::getPages()
'insights' => Pages\AttendanceInsights::route('/insights'),

// ListAttendances::getHeaderActions(): a button to get there
AttendanceInsights::linkAction(),
</code-snippet>
@endverbatim

### Plugin methods

Only these six are fluent config. Each returns the plugin, so chain them in `$panel->plugin(...)`.

| Method | Default | Notes |
|---|---|---|
| `widgets(array)` | `[]` | Hand-written widget classes admins may place as-is (type `widget`). Each one still needs its own `canView()` to pass. |
| `templates(array)` | `[]` | Custom pre-made dashboard/section blueprints offered alongside built-in smart templates in the Templates gallery. |
| `canManage(bool\|Closure)` | `true` | Who may edit dashboards: the builder actions, templates, and drag-to-reorder. Viewing is not gated here. The default lets everyone who opens a page edit it, so set this. |
| `currency(?string)` | `null` | ISO 4217 code such as `PHP`. Enables the Money option for sum, average, min and max. Null means no money formatting. |
| `lazyWidgets(bool)` | `true` (outside tests) | Enables Livewire lazy loading with shape-matched skeletal shimmer placeholders for dashboard widgets. |
| `excludeModels(array)` | `[]` | Eloquent model classes or wildcard patterns (e.g. `App\Models\Kafka*`, `*Staging`) to unlist from `StandaloneInsightsPage` auto-discovery. Merges with `config/filament-insights.php` (`php artisan insights:exclude-models`) and page-level `$excludedModels`. |

Other public methods, read-only or static: `make()`, `get()` (the plugin for the current panel, at runtime), `getWidgets()`, `getTemplates()`, `getCurrency()`, `isManageable()` (evaluates `canManage`), `getId()` (`insights`).

### Page members

| Member | Default | Notes |
|---|---|---|
| `protected static string $resource` | required | The resource whose list query the numbers come from. |
| `protected static ?string $title` | `{Model} insights` | Page title. |
| `protected static array $excludedColumns` | `[]` | Columns or relation patterns (`col`, `relation.column`, `relation.*`) the page never offers. Excluding a `BelongsTo` foreign key also hides that relation's fields. Widgets that read an excluded field are skipped, not deleted. |
| `static getExcludedColumns(): array` | returns `$excludedColumns` | Override when exclusions depend on the viewer. |
| `static linkAction(): Action` | "Insights" button | Header action for the list page, linking to this page. |

### Dashboard config (what gets saved)

Each saved widget is one entry in `insight_dashboards.widgets`. Admins build these in the form; write them by hand only when seeding.

| Key | Values | Notes |
|---|---|---|
| `type` | `stat`, `chart`, `table`, `hero`, `note`, `section`, `widget` | Anything else is skipped. `widget` takes `widget` (a class from `widgets()`). `section` renders a full-width heading banner grouping the widgets below it until the next `section`. `hero` renders an editorial hero banner or compact page header (`InsightHero`). `note` renders a sub-header, callout box, or footer/footnote (`InsightNote`). |
| `label` | string, max 120 | Required (except `note` with `note_style: footer`). Stat title, chart/table heading, hero headline, or section title. |
| `description` | string, max 260 | Optional subtitle/note shown on the stat, chart, table, hero, or section. |
| `span` | `3`, `4`, `6`, `8`, `12` | Width on a 12-column grid. Default `6`. Ignored on `section` (always full width). |
| `surface` | `solid` (default), `translucent`, `frosted`, `transparent` | Optional card background transparency preset; text and charts remain 100% sharp. |
| `aggregate` | `count` (default), `count_distinct`, `related_count`, `sum`, `avg`, `min`, `max` | `count` needs no `column`. `count_distinct` accepts any base or singular-related filterable column. `related_count` counts child rows of a `HasMany` / `BelongsToMany` relation (`column` = relation name). |
| `column` | numeric, filterable, `relation.column`, or plural relation name | Required for every aggregate except `count`. Ids, `*_id` and relations are refused for numeric aggregates. Supports 1-hop `BelongsTo` / `HasOne` dot-columns and (for `sum`/`avg`/`min`/`max`) `HasMany` / `BelongsToMany` numeric dot-columns. |
| `format` | `number` (default), `money` | `money` only applies with `currency()` set and a numeric aggregate (`sum`, `avg`, `min`, `max`). |
| `chart` | `bar` (default), `horizontal_bar`, `stacked_bar`, `line`, `area`, `doughnut`, `pie`, `distribution`, `cards` | Charts only. `distribution` and `cards` mount `InsightBreakdown`; the rest mount `InsightChart`. |
| `stack_by` | groupable column | Stacked bar charts (`chart: stacked_bar`) only. |
| `table_mode` | `records` (default), `summary` | Tables only. `records` displays searchable, sortable individual records (`columns`, `sort_by`, `sort_direction`, `searchable`); `summary` displays grouped aggregates (`group_by`, `aggregate`, `show_total`). |
| `group_by` | `@hour`, `@day`, `@month`, `@year`, a column, or a singular `relation.column` | Used by `chart` and `table`. Time buckets need `date_column`. A field gives top N, sized by `limit` (1 to 50, default 10). Dates, text, JSON, binary and decimal fields are not groupable. |
| `date_column` | date or datetime field (base or singular `relation.column`) | Needed for `range` and time buckets. |
| `range` | `today`, `7`, `30`, `90`, `365`, `this_week`, `this_month`, `this_year`, or absent | Rolling days or calendar period against `date_column`. Absent means all time. |
| `color` | `primary`, `info`, `success`, `warning`, `danger`, `gray` | Optional accent color for stats, bar/line charts, tables, and sections. |
| `icon` | Heroicon name from `InsightStat::ICONS` | Optional icon for stat cards and sections. |
| `collapsible` | boolean | Sections only. Allows viewers to collapse/expand the widgets under this section. |
| `collapsed` | boolean | Sections only (when `collapsible` is true). Starts the section collapsed by default. |
| `show_total` | boolean | Tables only (default `true`). Shows or hides the summary `Total` footer row for `count`, `related_count`, and `sum` tables. |
| `filters` | list of `{column, operator, value?}` | Optional per-widget conditions (`equals`, `not_equals`, `in`, `not_in`, `contains`, `gt`, `gte`, `lt`, `lte`, `is_null`, `is_not_null`). Supports base columns, 1-hop `relation.column` (`LEFT JOIN` for `BelongsTo`/`HasOne`, `whereHas` for `HasMany`/`BelongsToMany`), and `@rel:{relation}` existence checks (`is_not_null` = has any, `is_null` = has none). All specs are allowlisted and checked against `$excludedColumns`. |

Stats also show change against the previous period when `range` is set.

### Common tasks

- **Add a hand-written widget:** write a normal Filament widget, pass its class to `->widgets([...])`. Admins pick it under Custom widget. Removing it from `widgets()` hides it from dashboards without touching the saved row.
- **Hide personal fields or relations:** `protected static array $excludedColumns = ['spouse', 'owner.*'];`, or override `getExcludedColumns()` per viewer.
- **Show money:** set `->currency('PHP')` on the plugin, then `format` `money` on sum, average, min or max.
- **Query the same numbers in code:** `new InsightQuery(AttendanceResource::class, ['spouse'])` from `CarlJanzell\FilamentInsights\Support\InsightQuery`, then `->value($config)` for one number or `->series($config)` for `[$labels, $values]`. Configs use the same keys as above (including `relation.column`, `@rel:{relation}`, and `related_count`). `->options()` takes `numeric`, `date`, `group`, `filter`, `distinct`, or `related_count` and lists the columns/relations usable for that role; `->groupedOptions()` returns the same options organized by model for optgroup selects.
- **Link to a dashboard:** `AttendanceInsights::getUrl()`.

@verbatim
<code-snippet name="Numbers outside the page" lang="php">
use CarlJanzell\FilamentInsights\Support\InsightQuery;

$insights = new InsightQuery(OrderResource::class);

$revenue = $insights->value([
    'aggregate' => 'sum', 'column' => 'total', 'date_column' => 'ordered_at', 'range' => 30,
]);

[$labels, $values] = $insights->series([
    'aggregate' => 'count', 'date_column' => 'ordered_at', 'group_by' => '@day', 'range' => 7,
]);
</code-snippet>
@endverbatim

### Data

- `insight_dashboards`: `key` (unique, the page's class name) and `widgets` (JSON list). One dashboard per page, shared by everyone who can open it. Model: `CarlJanzell\FilamentInsights\Models\InsightDashboard`.
- Renaming a page class orphans its saved dashboard, because the key is the class name.
- Columns are checked against the real table. Hidden, encrypted and excluded columns are never offered. Accessors don't exist in SQL, so they can't be grouped or summed.

### Limits

- Date grouping supports MySQL/MariaDB, PostgreSQL and SQLite.
- Table filters and tabs don't narrow the numbers. Each widget sets its own period.
- Money needs `currency()`. The form offers it only for sum, average, min and max.

### Don't

- Don't build a custom query, data-source class or chart page for an admin dashboard. Add an `InsightsPage` subclass.
- Don't use an accessor as a stat column or a group key. It has no SQL column.
- Don't assume table filters narrow the charts. They don't.
- Don't leave `canManage` at its default if only some admins should edit. Everyone who opens the page can edit it by default.
- Don't rename a page class after saving its dashboard. The saved row is keyed by class name.
- Don't add `InsightStat` or `InsightChart` to a panel or a page. They render saved configs; use `widgets()` for your own widgets.
- Don't write `format` `money` without `currency()`. It silently shows plain numbers.
- Don't style the dashboard with the app's Tailwind classes. Views use Filament components and inline styles.
