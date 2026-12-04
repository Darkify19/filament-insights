<?php

namespace CarlJanzell\FilamentInsights\Support;

use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use CarlJanzell\FilamentInsights\FilamentInsightsPlugin;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Contracts\HasLabel;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

use function Livewire\trigger;

/**
 * Turns one widget's config into numbers.
 *
 * Every query starts from the resource's own list-page table query, so a chart
 * counts exactly the records its viewer could see in that table: the resource's
 * `getEloquentQuery()` and the table's `modifyQueryUsing()` scopes both apply.
 * Column and relationship names come from the widget config and end up in raw
 * SQL, so each one is checked against the model's real schema and typed
 * relationships before it is used.
 */
class InsightQuery
{
    public const AGGREGATES = [
        'count' => 'Total records',
        'count_distinct' => 'Unique values',
        'related_count' => 'Related items count',
        'sum' => 'Total (Sum)',
        'avg' => 'Average',
        'min' => 'Lowest (Min)',
        'max' => 'Highest (Max)',
    ];

    /** Bucket => [key format, display format]. Key formats are also translated to SQL. */
    public const BUCKETS = [
        'hour' => ['Y-m-d H', 'g A'],
        'day' => ['Y-m-d', 'M j'],
        'month' => ['Y-m', 'M Y'],
        'year' => ['Y', 'Y'],
    ];

    public const RANGES = [
        'today' => 'Today',
        '7' => 'Last 7 days',
        '30' => 'Last 30 days',
        '90' => 'Last 90 days',
        '365' => 'Last 365 days',
        'this_week' => 'This week',
        'this_month' => 'This month',
        'this_year' => 'This year',
    ];

    public const FILTER_OPERATORS = [
        'equals' => 'is',
        'not_equals' => 'is not',
        'in' => 'is any of',
        'not_in' => 'is none of',
        'contains' => 'contains',
        'gt' => 'greater than',
        'gte' => 'at least',
        'lt' => 'less than',
        'lte' => 'at most',
        'is_null' => 'is empty',
        'is_not_null' => 'is not empty',
    ];

    public const RELATION_EXISTENCE_OPERATORS = [
        'is_not_null' => 'has any',
        'is_null' => 'has none',
    ];

    public const RELATION_OPERATORS = [
        'equals' => 'includes',
        'not_equals' => 'does not include',
        'in' => 'includes any of',
        'not_in' => 'includes none of',
        'is_not_null' => 'has any',
        'is_null' => 'has none',
    ];

    protected const NUMERIC = ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint', 'decimal', 'numeric', 'float', 'double', 'double precision', 'real', 'int2', 'int4', 'int8', 'float4', 'float8', 'money'];

    protected const DATES = ['date', 'datetime', 'timestamp', 'timestamptz'];

    /** Free text, binary, and fractional amounts: every row its own group, so never a useful axis. */
    protected const UNGROUPABLE = ['text', 'tinytext', 'mediumtext', 'longtext', 'json', 'jsonb', 'blob', 'tinyblob', 'mediumblob', 'longblob', 'binary', 'varbinary', 'bytea', 'decimal', 'numeric', 'float', 'double', 'double precision', 'real', 'float4', 'float8', 'money'];

    protected const UNFILTERABLE = ['json', 'jsonb', 'blob', 'tinyblob', 'mediumblob', 'longblob', 'binary', 'varbinary', 'bytea'];

    /** Plain non-relation columns with more distinct values than this fall back to free-text entry instead of a truncated dropdown. */
    public const DROPDOWN_MAX_DISTINCT = 50;

    /** Attributes used to label and search related records when no Filament recordTitleAttribute is configured. */
    protected const TITLE_ATTRIBUTES = ['name', 'full_name', 'title', 'project_title', 'course_title', 'course_code', 'code', 'label'];

    /** Columns searched in SQL when typing into a BelongsTo or HasMany/BelongsToMany record dropdown. */
    protected const SEARCHABLE_TITLE_COLUMNS = ['name', 'full_name', 'title', 'project_title', 'course_title', 'course_code', 'code', 'label', 'first_name', 'last_name'];

    /** Technical/auth columns that should never clutter end-user dashboard pickers. */
    protected const IGNORED_COLUMNS = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'email_verified_at',
        'deleted_at',
        'uuid',
        'guid',
    ];

    /**
     * @var array<class-string<Model>, array{
     *     columns: array<string, array{type: string, boolean: bool}>,
     *     relations: array<string, string>,
     *     singular: array<string, array{kind: string, related: class-string<Model>, local_key: string, other_key: string, table: string, soft_deletes: bool, deleted_at: ?string}>,
     *     plural: array<string, array{kind: string, related: class-string<Model>}>
     * }>
     */
    protected static array $schemas = [];

    /** @var array<string, array<string, string>> */
    protected static array $tableLabels = [];

    /** @var array<string, Builder> */
    protected static array $baseQueries = [];

    protected static ?int $baseQueriesRequestId = null;

    /**
     * Clears in-memory schema, label, and base-query caches (useful between isolated test scenarios).
     */
    public static function flushCache(): void
    {
        static::$schemas = [];
        static::$tableLabels = [];
        static::$baseQueries = [];
        static::$baseQueriesRequestId = null;
    }

    /** @var class-string<resource>|null */
    protected ?string $resourceClass = null;

    protected Model $model;

    /** @var array<string, array<string, string>> */
    protected array $filterValueCache = [];

    /**
     * Accepts either a Filament Resource class or an Eloquent Model class directly.
     *
     * @param  class-string<resource>|class-string<Model>  $resource
     * @param  list<string>  $excluded  columns or relation patterns (`col`, `rel.col`, `rel.*`) never offered or accepted
     */
    public function __construct(protected string $resource, protected array $excluded = [])
    {
        if (is_subclass_of($resource, Model::class)) {
            $this->model = app($resource);
            $this->resourceClass = null;
        } elseif (is_subclass_of($resource, Resource::class)) {
            $this->resourceClass = $resource;
            $this->model = app($resource::getModel());
        } else {
            throw new InvalidArgumentException("[{$resource}] must be a Filament Resource or Eloquent Model class.");
        }
    }

    /**
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable} `$period` 1 is the window before the current one.
     */
    public static function window(array $config, int $period = 0): array
    {
        if (blank($config['date_column'] ?? null)) {
            return [null, null];
        }

        $range = $config['range'] ?? null;

        if ($range === 'today') {
            $day = CarbonImmutable::now()->subDays($period);

            return [$day->startOfDay(), $day->endOfDay()];
        }

        if ($range === 'this_week') {
            $start = CarbonImmutable::now()->startOfWeek()->subWeeks($period);

            return [$start, $start->endOfWeek()];
        }

        if ($range === 'this_month') {
            $start = CarbonImmutable::now()->startOfMonth()->subMonthsNoOverflow($period);

            return [$start, $start->endOfMonth()];
        }

        if ($range === 'this_year') {
            $start = CarbonImmutable::now()->startOfYear()->subYearsNoOverflow($period);

            return [$start, $start->endOfYear()];
        }

        $days = (int) $range;

        if ($days < 1) {
            return [null, null];
        }

        $until = CarbonImmutable::now()->endOfDay()->subDays($days * $period);

        return [$until->subDays($days - 1)->startOfDay(), $until];
    }

    /**
     * Time bucket used for a stat's trend sparkline.
     */
    public static function sparklineBucket(array $config): string
    {
        $range = (string) ($config['range'] ?? '');

        return match (true) {
            $range === 'today' => '@hour',
            $range === 'this_year', (int) $range > 90 => '@month',
            default => '@day',
        };
    }

    /**
     * @return list<string> every column or relation spec a widget config reads
     */
    public static function columnsIn(array $config): array
    {
        $group = (string) ($config['group_by'] ?? '');
        $filterColumns = collect($config['filters'] ?? [])
            ->filter(fn (mixed $filter): bool => is_array($filter) && filled($filter['column'] ?? null))
            ->map(fn (array $filter): string => (string) $filter['column'])
            ->all();
        $tableColumns = collect(is_array($config['columns'] ?? null) ? $config['columns'] : [])
            ->filter(fn (mixed $col): bool => is_string($col) && $col !== '')
            ->values()
            ->all();

        return array_values(array_unique(array_filter([
            $config['column'] ?? null,
            $config['date_column'] ?? null,
            $config['sort_by'] ?? null,
            $config['stack_by'] ?? null,
            str_starts_with($group, '@') ? null : $group,
            ...$tableColumns,
            ...$filterColumns,
        ])));
    }

    /**
     * Whether any column or relation spec read by `$config` matches `$excluded` (including `relation.*` wildcards).
     *
     * @param  list<string>  $excluded
     */
    public static function matchesExcluded(array $config, array $excluded): bool
    {
        if ($excluded === []) {
            return false;
        }

        foreach (static::columnsIn($config) as $spec) {
            if (static::specMatchesExcluded($spec, $excluded)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether any column or relation spec read by `$config` is excluded on this page
     * (including exact dot-columns, `relation.*` wildcards, and BelongsTo FK exclusions).
     */
    public function excludesWidget(array $config): bool
    {
        if ($this->excluded === []) {
            return false;
        }

        foreach (static::columnsIn($config) as $spec) {
            if ($this->isExcluded($spec)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The currency a widget's amounts are shown in, or null for plain numbers.
     */
    public static function currencyFor(array $config): ?string
    {
        return ($config['format'] ?? null) === 'money' ? FilamentInsightsPlugin::get()->getCurrency() : null;
    }

    public static function describe(array $config): string
    {
        if (static::window($config)[0] === null) {
            return 'All time';
        }

        $range = (string) ($config['range'] ?? '');

        return self::RANGES[$range] ?? "Last {$range} days";
    }

    /**
     * Friendly human-readable label for a base column, related dot-column (`rel.col`), or plural relation.
     */
    public function labelFor(string $column): string
    {
        if (str_starts_with($column, '@rel:')) {
            return Str::headline(substr($column, 5));
        }

        if (str_contains($column, '.')) {
            [$relation, $attr] = explode('.', $column, 2);
            $relMeta = $this->schema()['singular'][$relation] ?? $this->schema()['plural'][$relation] ?? null;
            $attrLabel = $relMeta !== null
                ? static::humanizeColumn($this->schemaFor(app($relMeta['related']))['relations'][$attr] ?? $attr)
                : static::humanizeColumn($attr);

            return Str::headline($relation).' → '.$attrLabel;
        }

        if (isset($this->schema()['plural'][$column])) {
            return Str::headline($column);
        }

        return $this->tableLabels()[$column]
            ?? static::humanizeColumn($this->schema()['relations'][$column] ?? $column);
    }

    /**
     * Turns a raw database column name into plain, user-friendly phrasing.
     */
    protected static function humanizeColumn(string $column): string
    {
        return match ($column) {
            'created_at' => 'Date created',
            'updated_at' => 'Last updated',
            default => str_ends_with($column, '_at') && strlen($column) > 3
                ? Str::headline(substr($column, 0, -3)).' date'
                : Str::headline($column),
        };
    }

    /**
     * Plain-English summary of a widget's active filters, or null when unfiltered.
     */
    public function filterSummary(array $config): ?string
    {
        $parts = collect($config['filters'] ?? [])
            ->filter(fn (mixed $filter): bool => is_array($filter) && filled($filter['column'] ?? null))
            ->map(function (array $filter): ?string {
                $column = (string) $filter['column'];
                $operator = (string) ($filter['operator'] ?? 'equals');
                $fieldLabel = $this->labelFor($column);

                if (str_starts_with($column, '@rel:')) {
                    $opLabel = self::RELATION_OPERATORS[$operator] ?? (self::FILTER_OPERATORS[$operator] ?? $operator);

                    if (in_array($operator, ['is_null', 'is_not_null'], true)) {
                        return "{$fieldLabel} {$opLabel}";
                    }

                    $value = $filter['value'] ?? null;

                    if ($value === null || $value === '' || $value === []) {
                        return null;
                    }

                    if (is_array($value)) {
                        $formatted = collect($value)
                            ->map(fn (mixed $item): string => $this->labelForFilterValue($column, $item) ?? (string) $item)
                            ->implode(', ');
                    } else {
                        $formatted = $this->labelForFilterValue($column, $value) ?? (string) $value;
                    }

                    return "{$fieldLabel} {$opLabel} {$formatted}";
                }

                $opLabel = self::FILTER_OPERATORS[$operator] ?? $operator;

                if (in_array($operator, ['is_null', 'is_not_null'], true)) {
                    return "{$fieldLabel} {$opLabel}";
                }

                $value = $filter['value'] ?? null;

                if ($value === null || $value === '' || $value === []) {
                    return null;
                }

                $options = $this->filterValueOptions($column);

                if (is_array($value)) {
                    $formatted = collect($value)
                        ->map(fn (mixed $item): string => $options[(string) $item] ?? (string) $item)
                        ->implode(', ');
                } else {
                    $formatted = $options[(string) $value] ?? (string) $value;
                }

                return "{$fieldLabel} {$opLabel} {$formatted}";
            })
            ->filter()
            ->values()
            ->all();

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * Flat select options for validation and direct callers: column/spec => label.
     *
     * @param  'numeric'|'date'|'group'|'filter'|'distinct'|'related_count'  $kind
     * @return array<string, string>
     */
    public function options(string $kind, bool $includeRelated = true): array
    {
        $options = [];

        if ($kind === 'related_count') {
            foreach (array_keys($this->schema()['plural']) as $relation) {
                if ($this->is('related_count', $relation)) {
                    $options[$relation] = Str::headline($relation);
                }
            }

            return $options;
        }

        // Base model columns first, ordered by dashboard usefulness.
        $baseOptions = [];
        foreach (array_keys($this->schema()['columns']) as $column) {
            if ($this->is($kind, $column)) {
                $baseOptions[$column] = $this->labelFor($column);
            }
        }
        $options = $this->sortModelColumns($this->model, $baseOptions);

        // One-to-many / many-to-many record pickers are always available in filters (1 clean entry per relation).
        if ($kind === 'filter') {
            foreach (array_keys($this->schema()['plural']) as $relation) {
                $relationSpec = "@rel:{$relation}";
                if ($this->is('filter', $relationSpec)) {
                    $options[$relationSpec] = Str::headline($relation);
                }
            }
        }

        if (! $includeRelated) {
            return $options;
        }

        // Singular related columns (BelongsTo / HasOne): safe for numeric, date, group, and filter.
        foreach ($this->schema()['singular'] as $relation => $meta) {
            $relModel = app($meta['related']);
            $relSchema = $this->schemaFor($relModel);
            $relOptions = [];

            foreach (array_keys($relSchema['columns']) as $col) {
                $spec = "{$relation}.{$col}";

                if ($this->is($kind, $spec)) {
                    $relOptions[$col] = $this->labelFor($spec);
                }
            }

            foreach ($this->sortModelColumns($relModel, $relOptions) as $col => $label) {
                $options["{$relation}.{$col}"] = $label;
            }
        }

        // Plural related columns (HasMany / BelongsToMany): safe for numeric subqueries and whereHas filters.
        if (in_array($kind, ['numeric', 'filter'], true)) {
            foreach ($this->schema()['plural'] as $relation => $meta) {
                $relModel = app($meta['related']);
                $relSchema = $this->schemaFor($relModel);
                $relOptions = [];

                foreach (array_keys($relSchema['columns']) as $col) {
                    $spec = "{$relation}.{$col}";

                    if ($this->is($kind, $spec)) {
                        $relOptions[$col] = $this->labelFor($spec);
                    }
                }

                foreach ($this->sortModelColumns($relModel, $relOptions) as $col => $label) {
                    $options["{$relation}.{$col}"] = $label;
                }
            }
        }

        return $options;
    }

    /**
     * Optgroup-organized select options for Filament form dropdowns.
     *
     * @param  'numeric'|'date'|'group'|'filter'|'distinct'|'related_count'  $kind
     * @return array<string, array<string, string>|string>
     */
    public function groupedOptions(string $kind, bool $includeRelated = true): array
    {
        $flat = $this->options($kind, includeRelated: $includeRelated);

        if ($kind === 'related_count' || $flat === []) {
            return $flat;
        }

        $baseLabel = $this->resourceClass !== null
            ? Str::ucfirst($this->resourceClass::getModelLabel())
            : Str::headline(class_basename($this->model));
        $baseRelations = $this->schema()['relations'];
        $groups = [];
        $hasMultipleGroups = false;

        foreach ($flat as $spec => $label) {
            if (str_starts_with($spec, '@rel:')) {
                $hasMultipleGroups = true;
                $relLabel = Str::headline(substr($spec, 5));
                $groups['Linked lists'][$spec] = "{$relLabel} (linked list)";
            } elseif (str_contains($spec, '.')) {
                $hasMultipleGroups = true;
                [$relation, $attr] = explode('.', $spec, 2);
                $relLabel = Str::headline($relation);
                $shortLabel = Str::after($label, ' → ');
                $relMeta = $this->schema()['singular'][$relation] ?? $this->schema()['plural'][$relation] ?? null;
                if ($relMeta !== null && isset($this->schemaFor(app($relMeta['related']))['relations'][$attr])) {
                    $shortLabel .= ' (linked)';
                }
                $groups["{$relLabel} (related)"][$spec] = $shortLabel;
            } else {
                $display = isset($baseRelations[$spec]) ? "{$label} (linked)" : $label;
                $groups[$baseLabel][$spec] = $display;
            }
        }

        if (! $hasMultipleGroups) {
            return $groups[$baseLabel] ?? $flat;
        }

        return $groups;
    }

    /**
     * Orders a model's columns so the most useful dashboard fields (linked FKs, booleans/enums,
     * short categories) appear at the top instead of raw database column order.
     *
     * @param  array<string, string>  $options
     * @return array<string, string>
     */
    protected function sortModelColumns(Model $model, array $options): array
    {
        if (count($options) <= 1) {
            return $options;
        }

        $schema = $this->schemaFor($model);
        $casts = $model->getCasts();
        $positions = array_flip(array_keys($options));

        uksort($options, function (string $a, string $b) use ($schema, $casts, $positions): int {
            $rankA = $this->columnDisplayRank($a, $schema, $casts);
            $rankB = $this->columnDisplayRank($b, $schema, $casts);

            return ($rankA <=> $rankB) ?: (($positions[$a] ?? 0) <=> ($positions[$b] ?? 0));
        });

        return $options;
    }

    /**
     * @param  array{columns: array<string, array{type: string, boolean: bool}>, relations: array<string, string>}  $schema
     * @param  array<string, mixed>  $casts
     */
    protected function columnDisplayRank(string $column, array $schema, array $casts): int
    {
        // 1. Linked BelongsTo foreign keys (e.g. office_id -> Office)
        if (isset($schema['relations'][$column])) {
            return 1;
        }

        $cast = $casts[$column] ?? null;
        $colMeta = $schema['columns'][$column] ?? ['type' => '', 'boolean' => false];
        $type = $colMeta['type'];

        // 2. Booleans & BackedEnums
        if ($colMeta['boolean'] || (is_string($cast) && is_subclass_of($cast, BackedEnum::class))) {
            return 2;
        }

        // 5. Long text / notes / personal name fields sink to the bottom
        $lower = strtolower($column);
        if (
            in_array($type, ['text', 'tinytext', 'mediumtext', 'longtext'], true)
            || in_array($lower, ['full_name', 'first_name', 'last_name', 'middle_name', 'description', 'remarks', 'notes', 'bio', 'address'], true)
            || str_ends_with($lower, '_description')
            || str_ends_with($lower, '_remarks')
        ) {
            return 5;
        }

        // 4. Dates & numeric values
        if (in_array($type, self::DATES, true) || in_array($type, self::NUMERIC, true)) {
            return 4;
        }

        // 3. Categorical string fields (e.g. category, status, current_office, degree_program_code)
        return 3;
    }

    /**
     * Whether a filter column should render as a searchable dropdown (`Select`) instead of a plain text box
     * for exact / multi-value operators (`is`, `is not`, `is any of`, `is none of`).
     */
    /**
     * Whether a plural relation (`@rel:relation`) has human-readable record titles
     * suitable for a record-picker dropdown (vs. existence-only `has any` / `has none`).
     */
    public function supportsRelationRecordPicker(string $column): bool
    {
        if (! str_starts_with($column, '@rel:') || ! $this->is('filter', $column)) {
            return false;
        }

        $relation = substr($column, 5);
        $meta = $this->schema()['plural'][$relation] ?? null;

        if ($meta === null) {
            return false;
        }

        /** @var Model $related */
        $related = app($meta['related']);
        $resource = Filament::getModelResource($related);

        if ($resource !== null && $resource::hasRecordTitle()) {
            return true;
        }

        $relCols = array_keys($this->schemaFor($related)['columns']);

        return array_intersect(self::TITLE_ATTRIBUTES, $relCols) !== []
            || (in_array('first_name', $relCols, true) && in_array('last_name', $relCols, true));
    }

    /**
     * Whether a filter column should render as a searchable dropdown (`Select`) instead of a plain text box
     * for exact / multi-value operators (`is`, `is not`, `is any of`, `is none of`).
     */
    public function supportsValueSelect(string $column): bool
    {
        if (! $this->is('filter', $column)) {
            return false;
        }

        if (str_starts_with($column, '@rel:')) {
            return $this->supportsRelationRecordPicker($column);
        }

        [$targetModel, $targetColumn] = $this->resolveTargetModelAndColumn($column);

        if ($targetModel === null) {
            return false;
        }

        $schema = $this->schemaFor($targetModel);
        $type = $schema['columns'][$targetColumn]['type'] ?? null;

        if ($type === null || in_array($type, self::DATES, true)) {
            return false;
        }

        $cast = $targetModel->getCasts()[$targetColumn] ?? null;

        if (
            (is_string($cast) && is_subclass_of($cast, BackedEnum::class))
            || ($schema['columns'][$targetColumn]['boolean'] ?? false)
            || isset($schema['relations'][$targetColumn])
        ) {
            return true;
        }

        // Plain non-relation columns only use a dropdown when ALL distinct values fit cleanly (<= DROPDOWN_MAX_DISTINCT).
        return $this->filterValueOptions($column) !== [];
    }

    /**
     * Suggested value options for a filter column (enums, booleans, belongsTo relations,
     * titled plural HasMany/BelongsToMany relations, and low-cardinality DB columns <= 50 distinct values).
     *
     * @return array<string, string>
     */
    public function filterValueOptions(string $column, int $limit = self::DROPDOWN_MAX_DISTINCT): array
    {
        $cacheKey = "{$column}:{$limit}";
        if (array_key_exists($cacheKey, $this->filterValueCache)) {
            return $this->filterValueCache[$cacheKey];
        }

        if (! $this->is('filter', $column)) {
            return $this->filterValueCache[$cacheKey] = [];
        }

        // One-to-many / many-to-many relation: populate searchable dropdown when the related model has human titles.
        if (str_starts_with($column, '@rel:')) {
            if (! $this->supportsRelationRecordPicker($column)) {
                return $this->filterValueCache[$cacheKey] = [];
            }

            $relation = substr($column, 5);
            $meta = $this->schema()['plural'][$relation] ?? null;

            if ($meta === null) {
                return $this->filterValueCache[$cacheKey] = [];
            }

            return $this->filterValueCache[$cacheKey] = rescue(function () use ($meta, $limit): array {
                /** @var Model $related */
                $related = app($meta['related']);
                $resource = Filament::getModelResource($related);
                $keyName = $related->getKeyName();

                return $related->newQuery()
                    ->limit(max($limit, 100))
                    ->get()
                    ->mapWithKeys(fn (Model $record): array => [
                        (string) $record->getAttribute($keyName) => $this->title($record, $resource),
                    ])
                    ->all();
            }, [], report: false);
        }

        [$targetModel, $targetColumn] = $this->resolveTargetModelAndColumn($column);

        if ($targetModel === null) {
            return $this->filterValueCache[$cacheKey] = [];
        }

        $schema = $this->schemaFor($targetModel);
        $type = $schema['columns'][$targetColumn]['type'] ?? null;
        $cast = $targetModel->getCasts()[$targetColumn] ?? null;

        if (is_string($cast) && is_subclass_of($cast, BackedEnum::class)) {
            return $this->filterValueCache[$cacheKey] = collect($cast::cases())
                ->mapWithKeys(fn (BackedEnum $case): array => [
                    (string) $case->value => $case instanceof HasLabel ? (string) $case->getLabel() : Str::headline($case->name),
                ])
                ->all();
        }

        if ($schema['columns'][$targetColumn]['boolean'] ?? false) {
            return $this->filterValueCache[$cacheKey] = ['1' => 'Yes', '0' => 'No'];
        }

        if ($relation = $schema['relations'][$targetColumn] ?? null) {
            return $this->filterValueCache[$cacheKey] = rescue(function () use ($targetModel, $relation, $limit): array {
                /** @var BelongsTo $belongsTo */
                $belongsTo = $targetModel->{$relation}();
                $ownerKey = $belongsTo->getOwnerKeyName();
                $resource = Filament::getModelResource($belongsTo->getRelated());

                return $belongsTo->getRelated()->newQuery()
                    ->limit(max($limit, 100))
                    ->get()
                    ->mapWithKeys(fn (Model $record): array => [
                        (string) $record->getAttribute($ownerKey) => $this->title($record, $resource),
                    ])
                    ->all();
            }, [], report: false);
        }

        if ($type === null || in_array($type, [...self::DATES, ...self::UNFILTERABLE], true)) {
            return $this->filterValueCache[$cacheKey] = [];
        }

        // Plain columns: fetch up to DROPDOWN_MAX_DISTINCT + 1 distinct values.
        // If more than DROPDOWN_MAX_DISTINCT exist (e.g. student names), return [] so the form renders a text entry instead of a truncated list.
        return $this->filterValueCache[$cacheKey] = rescue(function () use ($targetModel, $targetColumn, $type, $limit): array {
            $cap = min($limit, self::DROPDOWN_MAX_DISTINCT);
            $query = $targetModel->newQuery()
                ->select($targetColumn)
                ->distinct()
                ->whereNotNull($targetColumn);

            if (! in_array($type, self::NUMERIC, true)) {
                $query->where($targetColumn, '!=', '');
            }

            $values = $query
                ->orderBy($targetColumn)
                ->limit($cap + 1)
                ->pluck($targetColumn);

            if ($values->isEmpty() || $values->count() > $cap) {
                return [];
            }

            return $values
                ->mapWithKeys(fn (mixed $value): array => [(string) $value => (string) $value])
                ->all();
        }, [], report: false);
    }

    /**
     * Live DB-backed search for filter dropdowns (searches ALL rows in related BelongsTo / HasMany / BelongsToMany tables).
     *
     * @return array<string, string>
     */
    public function searchFilterValueOptions(string $column, string $search, int $limit = 50): array
    {
        $search = trim($search);

        if ($search === '') {
            return $this->filterValueOptions($column, $limit);
        }

        if (! $this->is('filter', $column)) {
            return [];
        }

        // One-to-many / many-to-many relation: SQL search across the full related table.
        if (str_starts_with($column, '@rel:')) {
            if (! $this->supportsRelationRecordPicker($column)) {
                return [];
            }

            $relation = substr($column, 5);
            $meta = $this->schema()['plural'][$relation] ?? null;

            return $meta === null
                ? []
                : $this->searchRelatedRecords(app($meta['related']), null, $search, $limit);
        }

        [$targetModel, $targetColumn] = $this->resolveTargetModelAndColumn($column);

        if ($targetModel === null) {
            return [];
        }

        $schema = $this->schemaFor($targetModel);
        $type = $schema['columns'][$targetColumn]['type'] ?? null;
        $cast = $targetModel->getCasts()[$targetColumn] ?? null;

        // BelongsTo relation: SQL search across the full related table (handles 3,000+ records cleanly).
        if ($relation = $schema['relations'][$targetColumn] ?? null) {
            return rescue(function () use ($targetModel, $relation, $search, $limit): array {
                /** @var BelongsTo $belongsTo */
                $belongsTo = $targetModel->{$relation}();

                return $this->searchRelatedRecords($belongsTo->getRelated(), $belongsTo->getOwnerKeyName(), $search, $limit);
            }, [], report: false);
        }

        // Enum & Boolean: filter in-memory labels cleanly.
        if (
            (is_string($cast) && is_subclass_of($cast, BackedEnum::class))
            || ($schema['columns'][$targetColumn]['boolean'] ?? false)
        ) {
            $needle = mb_strtolower($search);

            return collect($this->filterValueOptions($column, $limit))
                ->filter(fn (string $label, string $key): bool => str_contains(mb_strtolower($label), $needle) || str_contains(mb_strtolower($key), $needle))
                ->take($limit)
                ->all();
        }

        if ($type === null || in_array($type, [...self::DATES, ...self::UNFILTERABLE], true)) {
            return [];
        }

        return rescue(function () use ($targetModel, $targetColumn, $type, $search, $limit): array {
            $query = $targetModel->newQuery()
                ->select($targetColumn)
                ->distinct()
                ->whereNotNull($targetColumn);

            $driver = $query->getConnection()->getDriverName();
            $escaped = '%'.addcslashes($search, '\\%_').'%';

            if ($driver === 'pgsql' && in_array($type, self::NUMERIC, true)) {
                $wrapped = $query->getQuery()->getGrammar()->wrap($targetColumn);
                $query->whereRaw("CAST({$wrapped} AS TEXT) ILIKE ?", [$escaped]);
            } else {
                $query->where($targetColumn, $driver === 'pgsql' ? 'ilike' : 'like', $escaped);
            }

            return $query
                ->orderBy($targetColumn)
                ->limit($limit)
                ->pluck($targetColumn)
                ->mapWithKeys(fn (mixed $value): array => [(string) $value => (string) $value])
                ->all();
        }, [], report: false);
    }

    /**
     * Searches a related model's full table by human title columns (supports large related tables with thousands of rows).
     *
     * @return array<string, string>
     */
    protected function searchRelatedRecords(Model $related, ?string $ownerKey, string $search, int $limit = 50): array
    {
        return rescue(function () use ($related, $ownerKey, $search, $limit): array {
            $resource = Filament::getModelResource($related);
            $keyName = $ownerKey ?? $related->getKeyName();
            $relSchema = $this->schemaFor($related);
            $searchableCols = array_values(array_intersect(
                self::SEARCHABLE_TITLE_COLUMNS,
                array_keys($relSchema['columns']),
            ));

            if ($resource !== null && $resource::hasRecordTitle()) {
                $titleAttr = $resource::getRecordTitleAttribute();
                if (is_string($titleAttr) && isset($relSchema['columns'][$titleAttr]) && ! in_array($titleAttr, $searchableCols, true)) {
                    array_unshift($searchableCols, $titleAttr);
                }
            }

            $query = $related->newQuery();
            if ($searchableCols !== []) {
                $driver = $query->getConnection()->getDriverName();
                $op = $driver === 'pgsql' ? 'ilike' : 'like';
                $escaped = '%'.addcslashes($search, '\\%_').'%';

                $query->where(function (Builder $sub) use ($searchableCols, $op, $escaped): void {
                    foreach ($searchableCols as $col) {
                        $sub->orWhere($col, $op, $escaped);
                    }
                });

                return $query
                    ->limit($limit)
                    ->get()
                    ->mapWithKeys(fn (Model $record): array => [
                        (string) $record->getAttribute($keyName) => $this->title($record, $resource),
                    ])
                    ->all();
            }

            $needle = mb_strtolower($search);

            return $related->newQuery()
                ->limit(200)
                ->get()
                ->mapWithKeys(fn (Model $record): array => [
                    (string) $record->getAttribute($keyName) => $this->title($record, $resource),
                ])
                ->filter(fn (string $label): bool => str_contains(mb_strtolower($label), $needle))
                ->take($limit)
                ->all();
        }, [], report: false);
    }

    /**
     * Resolves a human label for a single saved filter value (even when outside the first 50 preloaded options).
     */
    public function labelForFilterValue(string $column, mixed $value): ?string
    {
        if ($value === null || $value === '' || ! $this->is('filter', $column)) {
            return null;
        }

        if (str_starts_with($column, '@rel:')) {
            $relation = substr($column, 5);
            $meta = $this->schema()['plural'][$relation] ?? null;

            if ($meta === null) {
                return (string) $value;
            }

            return rescue(function () use ($meta, $value): string {
                /** @var Model $related */
                $related = app($meta['related']);
                $record = $related->newQuery()
                    ->where($related->getKeyName(), $value)
                    ->first();

                if ($record === null) {
                    return (string) $value;
                }

                return $this->title($record, Filament::getModelResource($related));
            }, (string) $value, report: false);
        }

        [$targetModel, $targetColumn] = $this->resolveTargetModelAndColumn($column);

        if ($targetModel === null) {
            return (string) $value;
        }

        $schema = $this->schemaFor($targetModel);
        $cast = $targetModel->getCasts()[$targetColumn] ?? null;

        if (is_string($cast) && is_subclass_of($cast, BackedEnum::class)) {
            $case = $cast::tryFrom($value);

            return $case instanceof HasLabel ? (string) $case->getLabel() : ($case?->name ?? (string) $value);
        }

        if ($schema['columns'][$targetColumn]['boolean'] ?? false) {
            return ((string) $value === '1' || $value === true) ? 'Yes' : 'No';
        }

        if ($relation = $schema['relations'][$targetColumn] ?? null) {
            return rescue(function () use ($targetModel, $relation, $value): string {
                /** @var BelongsTo $belongsTo */
                $belongsTo = $targetModel->{$relation}();
                $record = $belongsTo->getRelated()->newQuery()
                    ->where($belongsTo->getOwnerKeyName(), $value)
                    ->first();

                if ($record === null) {
                    return (string) $value;
                }

                return $this->title($record, Filament::getModelResource($belongsTo->getRelated()));
            }, (string) $value, report: false);
        }

        return (string) $value;
    }

    public function value(array $config, int $period = 0): float
    {
        [$from, $until] = static::window($config, $period);
        $query = $this->constrain($this->query(), $config, $from, $until);
        $aggregate = $this->aggregateExpression($config, $query);

        return (float) $query->toBase()
            ->select([])
            ->selectRaw("{$aggregate} as aggregate")
            ->value('aggregate');
    }

    /**
     * @return array{0: list<string>, 1: list<float>} labels and values, aligned
     */
    public function series(array $config): array
    {
        [$from, $until] = static::window($config);
        $query = $this->constrain($this->query(), $config, $from, $until);
        $aggregate = $this->aggregateExpression($config, $query);
        $group = (string) ($config['group_by'] ?? '');

        if (str_starts_with($group, '@') && isset(self::BUCKETS[$unit = substr($group, 1)])) {
            $dateCol = $this->resolveColumn($query, $config['date_column'] ?? null, 'date');
            $query->whereNotNull($dateCol);
            $base = $query->toBase()->select([]);
            $bucket = $this->bucket($dateCol, $unit, $base);

            $rows = $base->selectRaw("{$bucket} as bucket, {$aggregate} as aggregate")
                ->groupByRaw($bucket)
                ->orderByRaw($bucket)
                ->pluck('aggregate', 'bucket');

            return $this->timeline($rows, $unit, $from, $until);
        }

        $column = $this->resolveColumn($query, $group, 'group');
        $base = $query->toBase()->select([]);

        $limit = filled($config['limit'] ?? null)
            ? min(max((int) $config['limit'], 1), 200)
            : 200;

        $rows = $base->selectRaw($base->getGrammar()->wrap($column)." as bucket, {$aggregate} as aggregate")
            ->groupBy($column)
            ->orderByRaw('aggregate desc')
            ->limit($limit)
            ->pluck('aggregate', 'bucket');

        return [$this->labels($group, $rows->keys()), $rows->values()->map(fn (mixed $value): float => (float) $value)->all()];
    }

    /**
     * Multi-series breakdown for Stacked Bar charts (group_by × stack_by).
     * Caps stack legends cleanly at top 8 series (+ optional "Other" rollup).
     *
     * @return array{
     *     labels: list<string>,
     *     series: list<array{label: string, data: list<float>}>,
     *     totals: list<float>
     * }
     */
    public function stackedSeries(array $config, int $maxStacks = 8): array
    {
        $stackBy = (string) ($config['stack_by'] ?? '');

        if ($stackBy === '' || ! $this->is('group', $stackBy)) {
            [$labels, $values] = $this->series($config);

            return [
                'labels' => $labels,
                'series' => [[
                    'label' => (string) ($config['label'] ?? 'Total'),
                    'data' => $values,
                ]],
                'totals' => $values,
            ];
        }

        [$from, $until] = static::window($config);
        $query = $this->constrain($this->query(), $config, $from, $until);
        $aggregate = $this->aggregateExpression($config, $query);
        $group = (string) ($config['group_by'] ?? '');
        $isTimeline = str_starts_with($group, '@') && isset(self::BUCKETS[substr($group, 1)]);

        $stackCol = $this->resolveColumn($query, $stackBy, 'group');

        if ($isTimeline) {
            $unit = substr($group, 1);
            $dateCol = $this->resolveColumn($query, $config['date_column'] ?? null, 'date');
            $query->whereNotNull($dateCol);
            $base = $query->toBase()->select([]);
            $bucketExpr = $this->bucket($dateCol, $unit, $base);
            $wrappedStack = $base->getGrammar()->wrap($stackCol);

            $rawRows = $base
                ->selectRaw("{$bucketExpr} as bucket, {$wrappedStack} as stack_bucket, {$aggregate} as aggregate")
                ->groupByRaw("{$bucketExpr}, {$wrappedStack}")
                ->get();
        } else {
            $groupCol = $this->resolveColumn($query, $group, 'group');
            $base = $query->toBase()->select([]);
            $wrappedGroup = $base->getGrammar()->wrap($groupCol);
            $wrappedStack = $base->getGrammar()->wrap($stackCol);

            $rawRows = $base
                ->selectRaw("{$wrappedGroup} as bucket, {$wrappedStack} as stack_bucket, {$aggregate} as aggregate")
                ->groupBy($groupCol, $stackCol)
                ->get();
        }

        if ($rawRows->isEmpty()) {
            return ['labels' => [], 'series' => [], 'totals' => []];
        }

        // Accumulate totals per X-axis bucket and per stack bucket.
        $bucketTotals = [];
        $stackTotals = [];
        $matrix = [];

        foreach ($rawRows as $row) {
            $bKey = (string) ($row->bucket ?? '');
            $sKey = (string) ($row->stack_bucket ?? '');
            $val = (float) ($row->aggregate ?? 0);

            $bucketTotals[$bKey] = ($bucketTotals[$bKey] ?? 0.0) + $val;
            $stackTotals[$sKey] = ($stackTotals[$sKey] ?? 0.0) + $val;
            $matrix[$bKey][$sKey] = ($matrix[$bKey][$sKey] ?? 0.0) + $val;
        }

        // Order X-axis buckets cleanly (chronological for timelines, top-N descending for categories).
        if ($isTimeline) {
            $unit = substr($group, 1);
            [$keyFmt, $displayFmt] = self::BUCKETS[$unit];
            $parse = fn (string $b): CarbonImmutable => CarbonImmutable::createFromFormat("!{$keyFmt}", $b);

            $sortedKeys = collect(array_keys($bucketTotals))->sort()->values();
            $rangeFrom = $from ?? $parse((string) $sortedKeys->first());
            $rangeUntil = $until ?? $parse((string) $sortedKeys->last());

            if ($rangeFrom->{'diffIn'.ucfirst($unit).'s'}($rangeUntil) <= 366) {
                $xKeys = [];
                $xLabels = [];
                foreach (CarbonPeriod::create($rangeFrom->startOf($unit), "1 {$unit}", $rangeUntil) as $date) {
                    $xKeys[] = $date->format($keyFmt);
                    $xLabels[] = $date->format($displayFmt);
                }
            } else {
                $xKeys = $sortedKeys->all();
                $xLabels = array_map(fn (string $b): string => $parse($b)->format($displayFmt), $xKeys);
            }
        } else {
            arsort($bucketTotals);
            $limit = filled($config['limit'] ?? null)
                ? min(max((int) $config['limit'], 1), 50)
                : 15;
            $xKeys = array_slice(array_keys($bucketTotals), 0, $limit);
            $xLabels = $this->labels($group, collect($xKeys));
        }

        // Keep top $maxStacks stack categories; fold any overflow into "Other".
        arsort($stackTotals);
        $allStackKeys = array_keys($stackTotals);
        $topStackKeys = array_slice($allStackKeys, 0, $maxStacks);
        $overflowStackKeys = array_slice($allStackKeys, $maxStacks);
        $topStackLabels = $this->labels($stackBy, collect($topStackKeys));

        $series = [];
        foreach ($topStackKeys as $idx => $sKey) {
            $data = [];
            foreach ($xKeys as $bKey) {
                $data[] = (float) ($matrix[$bKey][$sKey] ?? 0.0);
            }
            $series[] = [
                'label' => $topStackLabels[$idx] ?? ($sKey !== '' ? $sKey : '(none)'),
                'data' => $data,
            ];
        }

        if ($overflowStackKeys !== []) {
            $otherData = [];
            foreach ($xKeys as $bKey) {
                $sum = 0.0;
                foreach ($overflowStackKeys as $sKey) {
                    $sum += (float) ($matrix[$bKey][$sKey] ?? 0.0);
                }
                $otherData[] = $sum;
            }
            $series[] = [
                'label' => 'Other',
                'data' => $otherData,
            ];
        }

        $totals = array_map(fn (string $bKey): float => (float) ($bucketTotals[$bKey] ?? 0.0), $xKeys);

        return [
            'labels' => $xLabels,
            'series' => $series,
            'totals' => $totals,
        ];
    }

    /**
     * Generates a concise one-line auto-insight footer sentence (e.g. "Major / Departmental leads at 67.1% (104).").
     *
     * @param  list<string>  $labels
     * @param  list<float>  $values
     */
    public static function leadCaption(array $labels, array $values, ?string $currency = null, bool $includeShare = true): ?string
    {
        if ($labels === [] || $values === []) {
            return null;
        }

        $maxVal = max($values);
        if ($maxVal <= 0) {
            return null;
        }

        $maxIndex = array_search($maxVal, $values, true);
        if ($maxIndex === false || ! isset($labels[$maxIndex])) {
            return null;
        }

        $leadLabel = trim((string) $labels[$maxIndex]);
        if ($leadLabel === '') {
            return null;
        }

        $formatted = $currency
            ? Number::currency($maxVal, $currency)
            : Number::format($maxVal, maxPrecision: 2);

        $sum = array_sum($values);
        if ($includeShare && $sum > 0 && count($values) > 1) {
            $pct = number_format(($maxVal / $sum) * 100, 1);

            return "{$leadLabel} leads at {$pct}% ({$formatted}).";
        }

        return "{$leadLabel} leads with {$formatted}.";
    }

    /**
     * Picks sensible default display columns for a new Records List table (identifier first, then key links/categories).
     *
     * @return list<string>
     */
    public function defaultDisplayColumns(int $max = 4): array
    {
        $available = array_keys($this->options('display', includeRelated: false));

        if ($available === []) {
            return [];
        }

        $chosen = [];
        $preferredLead = ['full_name', 'name', 'title', 'project_title', 'course_title', 'course_code', 'code', 'first_name', 'last_name'];

        foreach ($preferredLead as $lead) {
            if (in_array($lead, $available, true)) {
                $chosen[] = $lead;
                if ($lead === 'first_name' && in_array('last_name', $available, true) && count($chosen) < $max) {
                    $chosen[] = 'last_name';
                }
                break;
            }
        }

        foreach ($available as $col) {
            if (count($chosen) >= $max) {
                break;
            }
            if (! in_array($col, $chosen, true)) {
                $chosen[] = $col;
            }
        }

        return $chosen;
    }

    /**
     * Queries and formats individual records for a Records List Table widget,
     * with optional live search, allow-listed column sorting, and batch BelongsTo title resolution.
     *
     * @return array{
     *     columns: list<array{key: string, label: string, align: 'left'|'right'}>,
     *     rows: list<array<string, array{text: string, kind: 'text'|'boolean'|'number'|'date'|'empty', bool: ?bool}>>,
     *     totalCount: int,
     *     sortColumn: ?string,
     *     sortDirection: 'asc'|'desc'
     * }
     */
    public function records(
        array $config,
        ?string $search = null,
        ?string $sortColumn = null,
        ?string $sortDirection = null,
    ): array {
        $schema = $this->schema();
        $casts = $this->model->getCasts();

        $requested = is_array($config['columns'] ?? null) ? $config['columns'] : [];
        $columns = array_values(array_unique(array_filter(
            $requested,
            fn (mixed $col): bool => is_string($col) && ! str_contains($col, '.') && $this->is('display', $col),
        )));

        if ($columns === []) {
            $columns = $this->defaultDisplayColumns(4);
        }

        $columnMeta = array_map(function (string $col) use ($schema): array {
            $type = $schema['columns'][$col]['type'] ?? '';
            $isNumeric = in_array($type, self::NUMERIC, true)
                && ! ($schema['columns'][$col]['boolean'] ?? false)
                && ! isset($schema['relations'][$col]);

            return [
                'key' => $col,
                'label' => $this->labelFor($col),
                'align' => $isNumeric ? 'right' : 'left',
            ];
        }, $columns);

        if ($columns === []) {
            return [
                'columns' => [],
                'rows' => [],
                'totalCount' => 0,
                'sortColumn' => null,
                'sortDirection' => 'desc',
            ];
        }

        [$from, $until] = static::window($config);
        $query = $this->constrain($this->query(), $config, $from, $until);

        $search = trim((string) $search);
        if ($search !== '') {
            $driver = $query->getConnection()->getDriverName();
            $op = $driver === 'pgsql' ? 'ilike' : 'like';
            $escaped = '%'.addcslashes($search, '\\%_').'%';

            $query->where(function (Builder $group) use ($columns, $schema, $driver, $op, $escaped): void {
                foreach ($columns as $col) {
                    $type = $schema['columns'][$col]['type'] ?? '';

                    if ($relation = $schema['relations'][$col] ?? null) {
                        $relMeta = $schema['singular'][$relation] ?? null;
                        if ($relMeta !== null) {
                            /** @var Model $relModel */
                            $relModel = app($relMeta['related']);
                            $relCols = array_values(array_intersect(
                                self::SEARCHABLE_TITLE_COLUMNS,
                                array_keys($this->schemaFor($relModel)['columns']),
                            ));

                            if ($relCols !== []) {
                                $group->orWhereHas($relation, function (Builder $sub) use ($relCols, $op, $escaped): void {
                                    $sub->where(function (Builder $inner) use ($relCols, $op, $escaped): void {
                                        foreach ($relCols as $rc) {
                                            $inner->orWhere($rc, $op, $escaped);
                                        }
                                    });
                                });
                            }
                        }

                        continue;
                    }

                    if (($schema['columns'][$col]['boolean'] ?? false) || in_array($type, self::DATES, true)) {
                        continue;
                    }

                    $qualified = $this->model->qualifyColumn($col);

                    if ($driver === 'pgsql' && in_array($type, self::NUMERIC, true)) {
                        $wrapped = $group->getQuery()->getGrammar()->wrap($qualified);
                        $group->orWhereRaw("CAST({$wrapped} AS TEXT) ILIKE ?", [$escaped]);
                    } else {
                        $group->orWhere($qualified, $op, $escaped);
                    }
                }
            });
        }

        $configuredSort = is_string($config['sort_by'] ?? null) && $this->is('display', $config['sort_by'])
            ? $config['sort_by']
            : null;
        $activeSort = is_string($sortColumn) && in_array($sortColumn, $columns, true)
            ? $sortColumn
            : $configuredSort;

        $directionCandidate = $sortDirection ?? ($config['sort_direction'] ?? 'desc');
        $activeDirection = strtolower((string) $directionCandidate) === 'asc' ? 'asc' : 'desc';

        $orderCol = $activeSort
            ?? (isset($schema['columns']['created_at']) ? 'created_at' : $this->model->getKeyName());

        $limit = filled($config['limit'] ?? null)
            ? min(max((int) $config['limit'], 1), 200)
            : 100;

        $selectCols = array_values(array_unique([$this->model->getKeyName(), ...$columns]));
        $qualifiedSelect = array_map(fn (string $c): string => $this->model->qualifyColumn($c), $selectCols);

        $records = (clone $query)
            ->select($qualifiedSelect)
            ->orderBy($this->model->qualifyColumn($orderCol), $activeDirection)
            ->limit($limit)
            ->get();

        // Only run an extra COUNT(*) query when the result hit the cap; otherwise we already have every matching row.
        $totalCount = $records->count() < $limit
            ? $records->count()
            : (int) (clone $query)->count();

        // Batch-resolve BelongsTo titles once per displayed foreign key column (zero N+1).
        $resolvedTitles = [];
        foreach ($columns as $col) {
            if ($relation = $schema['relations'][$col] ?? null) {
                $keys = $records->pluck($col)->filter(fn (mixed $v): bool => filled($v))->unique()->values();
                if ($keys->isNotEmpty()) {
                    $resolvedTitles[$col] = $this->titlesFor($this->model->{$relation}(), $keys);
                }
            }
        }

        $formattedRows = [];
        foreach ($records as $record) {
            $row = [];
            foreach ($columns as $col) {
                $raw = $record->getAttribute($col);
                $colMeta = $schema['columns'][$col] ?? ['type' => '', 'boolean' => false];
                $type = $colMeta['type'];
                $cast = $casts[$col] ?? null;

                if ($raw === null || $raw === '') {
                    $row[$col] = ['text' => '—', 'kind' => 'empty', 'bool' => null];
                } elseif (isset($schema['relations'][$col])) {
                    $title = $resolvedTitles[$col][$raw] ?? (string) $raw;
                    $row[$col] = ['text' => (string) $title, 'kind' => 'text', 'bool' => null];
                } elseif ($colMeta['boolean']) {
                    $bool = (bool) $raw;
                    $row[$col] = ['text' => $bool ? 'Yes' : 'No', 'kind' => 'boolean', 'bool' => $bool];
                } elseif ($raw instanceof BackedEnum) {
                    $text = $raw instanceof HasLabel ? (string) $raw->getLabel() : Str::headline($raw->name);
                    $row[$col] = ['text' => $text, 'kind' => 'text', 'bool' => null];
                } elseif (is_string($cast) && is_subclass_of($cast, BackedEnum::class)) {
                    $case = $cast::tryFrom($raw);
                    $text = $case instanceof HasLabel ? (string) $case->getLabel() : ($case?->name ?? (string) $raw);
                    $row[$col] = ['text' => $text, 'kind' => 'text', 'bool' => null];
                } elseif (in_array($type, self::DATES, true)) {
                    $dateText = rescue(
                        fn (): string => ($raw instanceof \DateTimeInterface ? CarbonImmutable::instance($raw) : CarbonImmutable::parse((string) $raw))->format('M j, Y'),
                        (string) $raw,
                        report: false,
                    );
                    $row[$col] = ['text' => $dateText, 'kind' => 'date', 'bool' => null];
                } elseif (in_array($type, self::NUMERIC, true) && is_numeric($raw)) {
                    $row[$col] = ['text' => Number::format((float) $raw, maxPrecision: 2), 'kind' => 'number', 'bool' => null];
                } else {
                    $row[$col] = ['text' => is_scalar($raw) ? (string) $raw : json_encode($raw), 'kind' => 'text', 'bool' => null];
                }
            }
            $formattedRows[] = $row;
        }

        return [
            'columns' => $columnMeta,
            'rows' => $formattedRows,
            'totalCount' => $totalCount,
            'sortColumn' => ($activeSort !== null && in_array($activeSort, $columns, true)) ? $activeSort : null,
            'sortDirection' => $activeDirection,
        ];
    }

    /**
     * The records to analyze: scoped via the Resource's list table when querying a Filament Resource,
     * or directly from the Eloquent Model when querying a Model class.
     */
    public function query(): Builder
    {
        if ($this->resourceClass === null) {
            return $this->model->newQuery()->reorder()->setEagerLoads([]);
        }

        $requestId = app()->bound('request') ? spl_object_id(app('request')) : null;
        if (static::$baseQueriesRequestId !== $requestId) {
            static::$baseQueries = [];
            static::$baseQueriesRequestId = $requestId;
        }

        $panelId = rescue(fn (): ?string => Filament::getCurrentPanel()?->getId(), null, report: false);
        $authId = rescue(fn (): mixed => Filament::auth()->id(), null, report: false);
        $tenantKey = rescue(fn (): mixed => Filament::getTenant()?->getKey(), null, report: false);
        $cacheKey = implode('|', [
            $this->resourceClass,
            (string) ($panelId ?? ''),
            (string) ($authId ?? ''),
            (string) ($tenantKey ?? ''),
        ]);

        if (! isset(static::$baseQueries[$cacheKey])) {
            $table = $this->listTable($this->resourceClass);
            static::$baseQueries[$cacheKey] = ($table?->getQuery() ?? $this->resourceClass::getEloquentQuery())
                ->reorder()
                ->setEagerLoads([]);
        }

        return clone static::$baseQueries[$cacheKey];
    }

    /**
     * @param  class-string<resource>|null  $resourceClass
     */
    protected function listTable(?string $resourceClass = null): mixed
    {
        $resourceClass ??= $this->resourceClass;

        if ($resourceClass === null) {
            return null;
        }

        $page = ($resourceClass::getPages()['index'] ?? null)?->getPage();

        if ($page === null || ! is_subclass_of($page, HasTable::class)) {
            return null;
        }

        // Filament's own InteractsWithPageTable does the same: boot the list page
        // off-screen to borrow its table. The tab is cleared so a default tab
        // doesn't silently narrow the numbers; filters are never applied.
        $livewire = app('livewire')->new($page);
        trigger('mount', $livewire, [], null, null, []);

        if (property_exists($livewire, 'activeTab')) {
            $livewire->activeTab = null;
        }

        $livewire->bootedInteractsWithTable();

        return $livewire->getTable();
    }

    /**
     * Human labels from the resource's own list table (or matched model resource), keyed by column name.
     *
     * @return array<string, string>
     */
    protected function tableLabels(): array
    {
        $labelSource = $this->resourceClass ?? rescue(
            fn (): ?string => Filament::getModelResource($this->model),
            null,
            report: false,
        );

        if ($labelSource === null) {
            return [];
        }

        return static::$tableLabels[$labelSource] ??= rescue(function () use ($labelSource): array {
            $table = $this->listTable($labelSource);

            if ($table === null) {
                return [];
            }

            return collect($table->getColumns())
                ->filter(fn (mixed $column): bool => is_object($column)
                    && method_exists($column, 'getName')
                    && method_exists($column, 'getLabel')
                    && ! str_contains((string) $column->getName(), '.'))
                ->mapWithKeys(function (object $column): array {
                    $label = $column->getLabel();

                    return is_string($label) && filled($label)
                        ? [(string) $column->getName() => $label]
                        : [];
                })
                ->all();
        }, [], report: false);
    }

    protected function constrain(Builder $query, array $config, ?CarbonImmutable $from, ?CarbonImmutable $until): Builder
    {
        if ($from !== null) {
            $query->whereBetween($this->resolveColumn($query, $config['date_column'] ?? null, 'date'), [$from, $until]);
        }

        $this->applyFilters($query, $config['filters'] ?? []);

        return $query;
    }

    /**
     * @param  array<int, mixed>  $filters
     */
    protected function applyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $filter) {
            if (! is_array($filter) || blank($filter['column'] ?? null)) {
                continue;
            }

            $spec = (string) $filter['column'];
            $operator = (string) ($filter['operator'] ?? 'equals');
            $value = $filter['value'] ?? null;

            // Plural relation filter: `@rel:committees` with includes/does not include/includes any of/has any/has none.
            if (str_starts_with($spec, '@rel:')) {
                if (! $this->is('filter', $spec)) {
                    throw new InvalidArgumentException("[{$spec}] is not a usable filter relation on [{$this->model->getTable()}].");
                }

                $relation = substr($spec, 5);
                $meta = $this->schema()['plural'][$relation] ?? null;

                if ($operator === 'is_not_null') {
                    $query->whereHas($relation);

                    continue;
                }

                if ($operator === 'is_null') {
                    $query->whereDoesntHave($relation);

                    continue;
                }

                if ($meta === null || $value === null || $value === '' || $value === []) {
                    continue;
                }

                /** @var Model $relatedModel */
                $relatedModel = app($meta['related']);
                $qualifiedKey = $relatedModel->getQualifiedKeyName();
                $values = is_array($value)
                    ? array_values(array_filter(array_map('strval', $value), fn (string $v): bool => $v !== ''))
                    : array_values(array_filter(array_map('trim', explode(',', (string) $value)), fn (string $v): bool => $v !== ''));

                match ($operator) {
                    'equals' => $query->whereHas($relation, fn (Builder $child) => $child->where($qualifiedKey, '=', $value)),
                    'not_equals' => $query->whereDoesntHave($relation, fn (Builder $child) => $child->where($qualifiedKey, '=', $value)),
                    'in' => $values !== [] ? $query->whereHas($relation, fn (Builder $child) => $child->whereIn($qualifiedKey, $values)) : null,
                    'not_in' => $values !== [] ? $query->whereDoesntHave($relation, fn (Builder $child) => $child->whereIn($qualifiedKey, $values)) : null,
                    default => throw new InvalidArgumentException("[{$operator}] is not a usable relation filter operator."),
                };

                continue;
            }

            // Plural relation column filter (`orders.status`): wrapped in whereHas so parent rows never multiply.
            if (str_contains($spec, '.')) {
                [$relation, $attr] = explode('.', $spec, 2);

                if (isset($this->schema()['plural'][$relation])) {
                    if (! $this->is('filter', $spec)) {
                        throw new InvalidArgumentException("[{$spec}] is not a usable filter column on [{$this->model->getTable()}].");
                    }

                    $relatedModel = app($this->schema()['plural'][$relation]['related']);
                    $qualifiedChild = $relatedModel->qualifyColumn($attr);

                    if (! in_array($operator, ['is_null', 'is_not_null'], true) && ($value === null || $value === '' || $value === [])) {
                        continue;
                    }

                    $query->whereHas($relation, function (Builder $child) use ($qualifiedChild, $attr, $relatedModel, $operator, $value): void {
                        $this->applyFilterCondition($child, $qualifiedChild, $attr, $relatedModel, $operator, $value);
                    });

                    continue;
                }
            }

            // Base column or singular (BelongsTo / HasOne) dot-column.
            $qualified = $this->resolveColumn($query, $spec, 'filter');
            [$targetModel, $targetColumn] = $this->resolveTargetModelAndColumn($spec);
            $this->applyFilterCondition($query, $qualified, $targetColumn, $targetModel ?? $this->model, $operator, $value);
        }
    }

    protected function applyFilterCondition(Builder $query, string $qualifiedColumn, string $rawColumn, Model $targetModel, string $operator, mixed $value): void
    {
        if ($operator === 'is_null') {
            $query->whereNull($qualifiedColumn);

            return;
        }

        if ($operator === 'is_not_null') {
            $query->whereNotNull($qualifiedColumn);

            return;
        }

        if ($value === null || $value === '' || $value === []) {
            return;
        }

        match ($operator) {
            'equals' => $query->where($qualifiedColumn, '=', $this->coerceFilterValue($targetModel, $rawColumn, $value)),
            'not_equals' => $query->where($qualifiedColumn, '!=', $this->coerceFilterValue($targetModel, $rawColumn, $value)),
            'gt' => $query->where($qualifiedColumn, '>', $value),
            'gte' => $query->where($qualifiedColumn, '>=', $value),
            'lt' => $query->where($qualifiedColumn, '<', $value),
            'lte' => $query->where($qualifiedColumn, '<=', $value),
            'contains' => (function () use ($query, $qualifiedColumn, $rawColumn, $targetModel, $value): void {
                $driver = $query->getConnection()->getDriverName();
                $escaped = '%'.addcslashes((string) $value, '\\%_').'%';
                $colType = $this->schemaFor($targetModel)['columns'][$rawColumn]['type'] ?? '';

                if ($driver === 'pgsql' && in_array($colType, self::NUMERIC, true)) {
                    $wrapped = $query->getQuery()->getGrammar()->wrap($qualifiedColumn);
                    $query->whereRaw("CAST({$wrapped} AS TEXT) ILIKE ?", [$escaped]);
                } else {
                    $query->where($qualifiedColumn, $driver === 'pgsql' ? 'ilike' : 'like', $escaped);
                }
            })(),
            'in' => $query->whereIn($qualifiedColumn, $this->parseFilterList($targetModel, $rawColumn, $value)),
            'not_in' => $query->whereNotIn($qualifiedColumn, $this->parseFilterList($targetModel, $rawColumn, $value)),
            default => throw new InvalidArgumentException("[{$operator}] is not a usable filter operator."),
        };
    }

    protected function coerceFilterValue(Model $targetModel, string $column, mixed $value): mixed
    {
        if (! ($this->schemaFor($targetModel)['columns'][$column]['boolean'] ?? false)) {
            return $value;
        }

        return match (strtolower((string) $value)) {
            '1', 'true', 'yes' => true,
            '0', 'false', 'no' => false,
            default => (bool) $value,
        };
    }

    /**
     * @return list<mixed>
     */
    protected function parseFilterList(Model $targetModel, string $column, mixed $value): array
    {
        $items = is_array($value)
            ? $value
            : explode(',', (string) $value);

        return collect($items)
            ->map(fn (mixed $item): string => trim((string) $item))
            ->filter(fn (string $item): bool => $item !== '')
            ->map(fn (string $item): mixed => $this->coerceFilterValue($targetModel, $column, $item))
            ->values()
            ->all();
    }

    /**
     * Builds the SQL aggregate expression, attaching any required derived-table joins.
     */
    protected function aggregateExpression(array $config, Builder $query): string
    {
        $function = (string) ($config['aggregate'] ?? 'count');
        $grammar = $query->getQuery()->getGrammar();

        if ($function === 'related_count') {
            $relation = (string) ($config['column'] ?? '');

            if (! $this->is('related_count', $relation)) {
                throw new InvalidArgumentException("[{$relation}] is not a usable related_count relation on [{$this->model->getTable()}].");
            }

            $alias = $this->joinPluralAggregate($query, $relation, 'count');

            return 'sum(coalesce('.$grammar->wrap("{$alias}.fi_val").', 0))';
        }

        if ($function === 'count_distinct') {
            return 'count(distinct '.$grammar->wrap($this->resolveColumn($query, $config['column'] ?? null, 'distinct')).')';
        }

        if (! in_array($function, ['sum', 'avg', 'min', 'max'], true)) {
            return 'count(*)';
        }

        $spec = (string) ($config['column'] ?? '');

        // Plural numeric aggregate (e.g. sum/avg/min/max of `orders.total` on `Customer`):
        // pre-aggregated per parent key in a LEFT JOIN derived table so parent rows never multiply
        // and GROUP BY works cleanly across SQLite, PostgreSQL, and MySQL.
        if (str_contains($spec, '.')) {
            [$relation, $attr] = explode('.', $spec, 2);

            if (isset($this->schema()['plural'][$relation])) {
                if (! $this->is('numeric', $spec)) {
                    throw new InvalidArgumentException("[{$spec}] is not a usable numeric column on [{$this->model->getTable()}].");
                }

                $alias = $this->joinPluralAggregate($query, $relation, $function, $attr);

                if ($function === 'avg') {
                    return '(sum(coalesce('.$grammar->wrap("{$alias}.fi_sum").', 0)) * 1.0 / nullif(sum(coalesce('.$grammar->wrap("{$alias}.fi_cnt").', 0)), 0))';
                }

                $wrapped = $grammar->wrap("{$alias}.fi_val");

                return $function === 'sum'
                    ? "sum(coalesce({$wrapped}, 0))"
                    : "{$function}({$wrapped})";
            }
        }

        return $function.'('.$grammar->wrap($this->resolveColumn($query, $spec, 'numeric')).')';
    }

    /**
     * Attaches a 1-row-per-parent derived-table LEFT JOIN for a plural (HasMany / BelongsToMany) aggregate.
     */
    protected function joinPluralAggregate(Builder $query, string $relation, string $function, ?string $column = null): string
    {
        /** @var HasMany|BelongsToMany $rel */
        $rel = Relation::noConstraints(fn (): Relation => $this->model->{$relation}());
        $sub = $rel->getQuery();
        $grammar = $sub->getQuery()->getGrammar();

        if ($rel instanceof HasMany) {
            $parentKey = $rel->getQualifiedParentKeyName();
            $groupKey = $rel->getQualifiedForeignKeyName();
        } else {
            $parentKey = $rel->getQualifiedParentKeyName();
            $groupKey = $rel->getQualifiedForeignPivotKeyName();
        }

        $wrappedGroupKey = $grammar->wrap($groupKey);
        $select = "{$wrappedGroupKey} as fi_parent_key";

        if ($function === 'count') {
            $select .= ', count(*) as fi_val';
        } else {
            $wrappedCol = $grammar->wrap($rel->getRelated()->qualifyColumn((string) $column));

            if ($function === 'avg') {
                $select .= ", sum({$wrappedCol}) as fi_sum, count({$wrappedCol}) as fi_cnt";
            } else {
                $select .= ", {$function}({$wrappedCol}) as fi_val";
            }
        }

        $sub->getQuery()->columns = [];
        $sub->reorder()->selectRaw($select)->groupBy($groupKey);

        $alias = 'fi_pl_'.$relation;
        $query->leftJoinSub($sub, $alias, $parentKey, '=', "{$alias}.fi_parent_key");

        return $alias;
    }

    // ponytail: mysql/mariadb, pgsql and sqlite only; add a sqlsrv arm (FORMAT()) if anyone needs it.
    protected function bucket(string $column, string $unit, QueryBuilder $query): string
    {
        $column = $query->getGrammar()->wrap($column);
        $format = self::BUCKETS[$unit][0];

        return match ($query->getConnection()->getDriverName()) {
            'pgsql' => "to_char({$column}, '".strtr($format, ['Y' => 'YYYY', 'm' => 'MM', 'd' => 'DD', 'H' => 'HH24'])."')",
            'sqlite' => "strftime('".strtr($format, ['Y' => '%Y', 'm' => '%m', 'd' => '%d', 'H' => '%H'])."', {$column})",
            default => "date_format({$column}, '".strtr($format, ['Y' => '%Y', 'm' => '%m', 'd' => '%d', 'H' => '%H'])."')",
        };
    }

    /**
     * Every bucket in the window, zero-filled, so a quiet day is a dip and not a gap.
     *
     * @param  Collection<string, mixed>  $rows
     * @return array{0: list<string>, 1: list<float>}
     */
    protected function timeline(Collection $rows, string $unit, ?CarbonImmutable $from, ?CarbonImmutable $until): array
    {
        if ($from === null && $rows->isEmpty()) {
            return [[], []];
        }

        [$key, $display] = self::BUCKETS[$unit];
        // `!` zeroes the unparsed fields; without it "2026-02" on the 31st overflows into March.
        $parse = fn (string $bucket): CarbonImmutable => CarbonImmutable::createFromFormat("!{$key}", $bucket);

        if ($from === null) {
            $from = $parse($rows->keys()->min());
            $until = $parse($rows->keys()->max());

            // ponytail: an all-time series with one stray date (a "year 4" typo) would zero-fill
            // thousands of buckets; past ~a year of buckets, plot only the ones with data.
            if ($from->{'diffIn'.ucfirst($unit).'s'}($until) > 366) {
                return [
                    $rows->keys()->map(fn (string $bucket): string => $parse($bucket)->format($display))->values()->all(),
                    $rows->values()->map(fn (mixed $value): float => (float) $value)->all(),
                ];
            }
        }

        $labels = $values = [];

        foreach (CarbonPeriod::create($from->startOf($unit), "1 {$unit}", $until) as $date) {
            $labels[] = $date->format($display);
            $values[] = (float) ($rows[$date->format($key)] ?? 0);
        }

        return [$labels, $values];
    }

    /**
     * @param  Collection<int, mixed>  $keys
     * @return list<string>
     */
    protected function labels(string $column, Collection $keys): array
    {
        [$targetModel, $targetColumn] = $this->resolveTargetModelAndColumn($column);
        $model = $targetModel ?? $this->model;
        $schema = $this->schemaFor($model);
        $cast = $model->getCasts()[$targetColumn] ?? null;

        if ($relation = $schema['relations'][$targetColumn] ?? null) {
            $titles = $this->titlesFor($model->{$relation}(), $keys);

            // ponytail: a missed key is labeled from another belongsTo on this model (created_by
            // often stores a personnel id, not a user id). Wrong name if two of those tables share
            // an id and the real row is gone.
            foreach ($schema['relations'] as $other) {
                if ($other === $relation) {
                    continue;
                }

                $missing = $keys->filter(fn (mixed $key): bool => filled($key) && ! isset($titles[$key]));

                if ($missing->isEmpty()) {
                    break;
                }

                $titles += $this->titlesFor($model->{$other}(), $missing);
            }
        }

        return $keys->map(fn (mixed $key): string => (string) match (true) {
            blank($key) => '(none)',
            isset($titles) => $titles[$key] ?? $key,
            is_string($cast) && is_subclass_of($cast, BackedEnum::class) => ($case = $cast::tryFrom($key)) instanceof HasLabel ? $case->getLabel() : ($case->name ?? $key),
            $schema['columns'][$targetColumn]['boolean'] ?? false => $key ? 'Yes' : 'No',
            default => $key,
        })->values()->all();
    }

    /**
     * @param  Collection<int, mixed>  $keys
     * @return array<int|string, string>
     */
    protected function titlesFor(BelongsTo $belongsTo, Collection $keys): array
    {
        $ownerKey = $belongsTo->getOwnerKeyName();
        $ids = $keys->filter(fn (mixed $key): bool => filled($key))->all();

        if ($ids === []) {
            return [];
        }

        $resource = Filament::getModelResource($belongsTo->getRelated());

        return $belongsTo->getRelated()->newQuery()
            ->whereIn($ownerKey, $ids)
            ->get()
            ->mapWithKeys(fn (Model $record): array => [
                $record->getAttribute($ownerKey) => $this->title($record, $resource),
            ])
            ->all();
    }

    /**
     * A related record's title, or its name when the resource never set one.
     *
     * @param  class-string<resource>|null  $resource
     */
    protected function title(Model $record, ?string $resource): string
    {
        if ($resource !== null && $resource::hasRecordTitle()) {
            return (string) ($resource::getRecordTitle($record) ?? $record->getKey());
        }

        foreach (self::TITLE_ATTRIBUTES as $attribute) {
            $value = $record->getAttribute($attribute);

            if (is_scalar($value) && filled($value)) {
                return (string) $value;
            }
        }

        $first = trim((string) ($record->getAttribute('first_name') ?? ''));
        $last = trim((string) ($record->getAttribute('last_name') ?? ''));
        if ($first !== '' || $last !== '') {
            return trim("{$first} {$last}");
        }

        return (string) $record->getKey();
    }

    /**
     * @param  'numeric'|'date'|'group'|'filter'|'distinct'|'related_count'  $kind
     */
    protected function is(string $kind, string $column): bool
    {
        if ($column === '' || $this->isExcluded($column)) {
            return false;
        }

        if ($kind === 'related_count') {
            return isset($this->schema()['plural'][$column]);
        }

        if (str_starts_with($column, '@rel:')) {
            return $kind === 'filter' && isset($this->schema()['plural'][substr($column, 5)]);
        }

        if (str_contains($column, '.')) {
            if (substr_count($column, '.') !== 1) {
                return false;
            }

            [$relation, $attr] = explode('.', $column, 2);

            if (isset($this->schema()['singular'][$relation])) {
                $relModel = app($this->schema()['singular'][$relation]['related']);

                return $this->isOnModel($relModel, $kind, $attr);
            }

            if (isset($this->schema()['plural'][$relation]) && in_array($kind, ['numeric', 'filter'], true)) {
                $relModel = app($this->schema()['plural'][$relation]['related']);

                return $this->isOnModel($relModel, $kind, $attr);
            }

            return false;
        }

        return $this->isOnModel($this->model, $kind, $column);
    }

    /**
     * @param  'numeric'|'date'|'group'|'filter'|'distinct'  $kind
     */
    protected function isOnModel(Model $model, string $kind, string $column): bool
    {
        $schema = $this->schemaFor($model);
        $type = $schema['columns'][$column]['type'] ?? null;

        return $type !== null && match ($kind) {
            // Summing ids or booleans is never what anyone meant.
            'numeric' => in_array($type, self::NUMERIC, true)
                && ! ($schema['columns'][$column]['boolean'] ?? false)
                && $column !== $model->getKeyName()
                && ! isset($schema['relations'][$column])
                && ! str_ends_with($column, '_id'),
            'date' => in_array($type, self::DATES, true),
            'group' => $column !== $model->getKeyName()
                && ! in_array($type, [...self::DATES, ...self::UNGROUPABLE], true)
                && ! (str_ends_with($column, '_id') && ! isset($schema['relations'][$column])),
            'filter', 'display' => $column !== $model->getKeyName()
                && ! in_array($type, self::UNFILTERABLE, true)
                && ! (str_ends_with($column, '_id') && ! isset($schema['relations'][$column])),
            'distinct' => ! in_array($type, self::UNFILTERABLE, true),
        };
    }

    protected function isExcluded(string $spec): bool
    {
        if (static::specMatchesExcluded($spec, $this->excluded)) {
            return true;
        }

        // If a page excludes a BelongsTo foreign key (e.g. `user_id`), also exclude `owner.*`.
        if (str_contains($spec, '.')) {
            [$relation] = explode('.', $spec, 2);
            $meta = $this->schema()['singular'][$relation] ?? null;

            if ($meta !== null && $meta['kind'] === 'belongs_to' && in_array($meta['local_key'], $this->excluded, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $excluded
     */
    protected static function specMatchesExcluded(string $spec, array $excluded): bool
    {
        if (in_array($spec, $excluded, true)) {
            return true;
        }

        if (str_starts_with($spec, '@rel:')) {
            $relation = substr($spec, 5);

            return in_array($relation, $excluded, true) || in_array("{$relation}.*", $excluded, true);
        }

        if (str_contains($spec, '.')) {
            [$relation] = explode('.', $spec, 2);

            return in_array("{$relation}.*", $excluded, true);
        }

        return in_array("{$spec}.*", $excluded, true);
    }

    /**
     * Validates a base or singular-related column and attaches its deduplicated LEFT JOIN if needed.
     *
     * @param  'numeric'|'date'|'group'|'filter'|'distinct'  $kind
     */
    protected function resolveColumn(Builder $query, ?string $spec, string $kind): string
    {
        $spec = (string) $spec;

        if (! $this->is($kind, $spec)) {
            throw new InvalidArgumentException("[{$spec}] is not a usable {$kind} column on [{$this->model->getTable()}].");
        }

        if (str_contains($spec, '.')) {
            [$relation, $attr] = explode('.', $spec, 2);

            if (! isset($this->schema()['singular'][$relation])) {
                throw new InvalidArgumentException("[{$spec}] is not a usable {$kind} column on [{$this->model->getTable()}].");
            }

            $alias = $this->joinSingular($query, $relation);

            return "{$alias}.{$attr}";
        }

        return $this->model->qualifyColumn($spec);
    }

    /**
     * Attaches a safe, deduplicated LEFT JOIN for a singular (BelongsTo / HasOne) relation.
     */
    protected function joinSingular(Builder $query, string $relation): string
    {
        $meta = $this->schema()['singular'][$relation];
        $alias = 'fi_rel_'.$relation;
        $base = $query->getQuery();

        $alreadyJoined = collect($base->joins ?? [])
            ->contains(fn (object $join): bool => is_string($join->table) && str_ends_with($join->table, " as {$alias}"));

        if (! $alreadyJoined) {
            $localKey = $this->model->qualifyColumn($meta['local_key']);
            $otherKey = "{$alias}.{$meta['other_key']}";

            $query->leftJoin("{$meta['table']} as {$alias}", function ($join) use ($localKey, $otherKey, $meta, $alias): void {
                $join->on($localKey, '=', $otherKey);

                if ($meta['soft_deletes'] && $meta['deleted_at'] !== null) {
                    $join->whereNull("{$alias}.{$meta['deleted_at']}");
                }
            });
        }

        return $alias;
    }

    /**
     * Resolves a base or `relation.column` spec into its owning Model instance and column name.
     *
     * @return array{0: ?Model, 1: string}
     */
    protected function resolveTargetModelAndColumn(string $spec): array
    {
        if (! str_contains($spec, '.')) {
            return [$this->model, $spec];
        }

        [$relation, $attr] = explode('.', $spec, 2);
        $meta = $this->schema()['singular'][$relation] ?? $this->schema()['plural'][$relation] ?? null;

        return $meta === null ? [null, $attr] : [app($meta['related']), $attr];
    }

    /**
     * Real columns minus hidden and encrypted ones, plus typed singular and plural relationships.
     *
     * @return array{
     *     columns: array<string, array{type: string, boolean: bool}>,
     *     relations: array<string, string>,
     *     singular: array<string, array{kind: string, related: class-string<Model>, local_key: string, other_key: string, table: string, soft_deletes: bool, deleted_at: ?string}>,
     *     plural: array<string, array{kind: string, related: class-string<Model>}>
     * }
     */
    protected function schema(): array
    {
        return $this->schemaFor($this->model);
    }

    /**
     * @return array{
     *     columns: array<string, array{type: string, boolean: bool}>,
     *     relations: array<string, string>,
     *     singular: array<string, array{kind: string, related: class-string<Model>, local_key: string, other_key: string, table: string, soft_deletes: bool, deleted_at: ?string}>,
     *     plural: array<string, array{kind: string, related: class-string<Model>}>
     * }
     */
    protected function schemaFor(Model $model): array
    {
        if (isset(static::$schemas[$model::class])) {
            return static::$schemas[$model::class];
        }

        $casts = $model->getCasts();
        $methods = collect((new ReflectionClass($model))->getMethods(ReflectionMethod::IS_PUBLIC))
            ->filter(fn (ReflectionMethod $method): bool => ! $method->isStatic()
                && $method->getNumberOfParameters() === 0
                && ($method->getReturnType() instanceof ReflectionNamedType));

        $relations = [];
        $singular = [];
        $plural = [];

        foreach ($methods as $method) {
            /** @var ReflectionNamedType $type */
            $type = $method->getReturnType();
            $typeName = $type->getName();
            $name = $method->getName();

            if (is_a($typeName, BelongsTo::class, true) && ! is_a($typeName, MorphTo::class, true)) {
                rescue(function () use ($model, $name, &$relations, &$singular): void {
                    /** @var BelongsTo $rel */
                    $rel = $model->{$name}();
                    $related = $rel->getRelated();
                    if (static::isVendorInternalRelation($model, $related)) {
                        return;
                    }
                    $softDeletes = in_array(SoftDeletes::class, class_uses_recursive($related), true);

                    $relations[$rel->getForeignKeyName()] = $name;
                    $singular[$name] = [
                        'kind' => 'belongs_to',
                        'related' => $related::class,
                        'local_key' => $rel->getForeignKeyName(),
                        'other_key' => $rel->getOwnerKeyName(),
                        'table' => $related->getTable(),
                        'soft_deletes' => $softDeletes,
                        'deleted_at' => $softDeletes ? $related->getDeletedAtColumn() : null,
                    ];
                }, report: false);
            } elseif (is_a($typeName, HasOne::class, true) && ! is_a($typeName, MorphOne::class, true)) {
                rescue(function () use ($model, $name, &$singular): void {
                    /** @var HasOne $rel */
                    $rel = $model->{$name}();
                    $related = $rel->getRelated();
                    if (static::isVendorInternalRelation($model, $related)) {
                        return;
                    }
                    $softDeletes = in_array(SoftDeletes::class, class_uses_recursive($related), true);

                    $singular[$name] = [
                        'kind' => 'has_one',
                        'related' => $related::class,
                        'local_key' => $rel->getLocalKeyName(),
                        'other_key' => $rel->getForeignKeyName(),
                        'table' => $related->getTable(),
                        'soft_deletes' => $softDeletes,
                        'deleted_at' => $softDeletes ? $related->getDeletedAtColumn() : null,
                    ];
                }, report: false);
            } elseif (
                (is_a($typeName, HasMany::class, true) && ! is_a($typeName, MorphMany::class, true))
                || (is_a($typeName, BelongsToMany::class, true) && ! is_a($typeName, MorphToMany::class, true))
            ) {
                rescue(function () use ($model, $name, $typeName, &$plural): void {
                    $rel = $model->{$name}();
                    $related = $rel->getRelated();
                    if (static::isVendorInternalRelation($model, $related)) {
                        return;
                    }
                    $plural[$name] = [
                        'kind' => is_a($typeName, BelongsToMany::class, true) ? 'belongs_to_many' : 'has_many',
                        'related' => $related::class,
                    ];
                }, report: false);
            }
        }

        return static::$schemas[$model::class] = [
            'columns' => collect($model->getConnection()->getSchemaBuilder()->getColumns($model->getTable()))
                ->reject(fn (array $column): bool => in_array($column['name'], $model->getHidden(), true)
                    || static::isInternalColumn($column['name'])
                    || str_contains(strtolower((string) ($casts[$column['name']] ?? '')), 'encrypted'))
                ->mapWithKeys(fn (array $column): array => [$column['name'] => [
                    'type' => strtolower($column['type_name']),
                    'boolean' => in_array($casts[$column['name']] ?? null, ['bool', 'boolean'], true)
                        || in_array(strtolower($column['type']), ['tinyint(1)', 'bool', 'boolean'], true),
                ]])
                ->all(),
            'relations' => $relations,
            'singular' => $singular,
            'plural' => $plural,
        ];
    }

    protected static function isVendorInternalRelation(Model $owner, Model $related): bool
    {
        if (! str_starts_with($owner::class, 'App\\')) {
            return false;
        }

        foreach (['Spatie\\', 'Laravel\\', 'Illuminate\\', 'Filament\\'] as $prefix) {
            if (str_starts_with($related::class, $prefix)) {
                return true;
            }
        }

        return false;
    }

    protected static function isInternalColumn(string $name): bool
    {
        $lower = strtolower($name);

        if (in_array($lower, self::IGNORED_COLUMNS, true)) {
            return true;
        }

        foreach (['_token', '_secret', '_hash', '_uuid', '_guid', 'password'] as $suffix) {
            if (str_ends_with($lower, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
