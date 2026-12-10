<?php

namespace CarlJanzell\FilamentInsights\Pages;

use CarlJanzell\FilamentInsights\FilamentInsightsPlugin;
use CarlJanzell\FilamentInsights\Pages\Concerns\InteractsWithInsightsDashboard;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionClass;
use Symfony\Component\Finder\Finder;

/**
 * A standalone multi-source dashboard page registered directly on one or more Filament panels.
 *
 * By default, all concrete database-backed Eloquent Models under `app/Models` are
 * discovered automatically (skipping Pivot models). Override `$models`, `$excludedModels`,
 * `getModelPaths()`, or `getDataSources()` to customize what appears in the data source picker.
 */
abstract class StandaloneInsightsPage extends Page
{
    use InteractsWithInsightsDashboard;

    protected static ?string $breadcrumb = 'Insights';

    /**
     * Optional explicit list of Eloquent Model classes (or Filament Resource classes) to expose.
     * Leave empty to auto-discover every concrete Eloquent Model in `getModelPaths()`.
     *
     * @var list<class-string>
     */
    protected static array $models = [];

    /**
     * Optional Eloquent Model classes or wildcard patterns (e.g. "App\Models\Kafka*", "*Staging")
     * to exclude from auto-discovery. Merged with `config('filament-insights.excluded_models')`
     * and `FilamentInsightsPlugin::excludeModels(...)`.
     *
     * @var list<string>
     */
    protected static array $excludedModels = [];

    /** @var array<string, array<string, array<string, string>|string>> */
    protected static array $discoveredSourcesCache = [];

    /**
     * Directories scanned recursively for Eloquent Models when `$models` is empty.
     *
     * @return list<string>
     */
    public static function getModelPaths(): array
    {
        return [app_path('Models')];
    }

    /**
     * Merged list of excluded model class names and wildcard patterns from:
     * 1. `config/filament-insights.php` (`excluded_models`)
     * 2. `FilamentInsightsPlugin::make()->excludeModels(...)`
     * 3. Page-level `static::$excludedModels`
     *
     * @return list<string>
     */
    public static function getExcludedModels(): array
    {
        $fromConfig = config('filament-insights.excluded_models', []);
        $fromPlugin = rescue(
            static fn (): array => FilamentInsightsPlugin::get()->getExcludedModels(),
            [],
            report: false,
        );

        $merged = [
            ...(is_array($fromConfig) ? $fromConfig : []),
            ...(is_array($fromPlugin) ? $fromPlugin : []),
            ...static::$excludedModels,
        ];

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): string => ltrim(trim((string) $v), '\\'), $merged),
            static fn (string $v): bool => $v !== '',
        )));
    }

    /**
     * Checks whether a discovered model class matches any exact class name or wildcard pattern.
     *
     * @param  list<string>  $excluded
     */
    protected static function isModelExcluded(string $class, array $excluded): bool
    {
        if ($excluded === []) {
            return false;
        }

        $normalized = ltrim($class, '\\');
        $basename = class_basename($normalized);

        foreach ($excluded as $pattern) {
            $pattern = ltrim($pattern, '\\');

            if ($pattern === $normalized || $pattern === $basename) {
                return true;
            }

            if (str_contains($pattern, '*') && (Str::is($pattern, $normalized) || Str::is($pattern, $basename))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Clears the in-memory discovered data source cache.
     */
    public static function flushDataSourceCache(): void
    {
        static::$discoveredSourcesCache = [];
    }

    /**
     * Automatically discovers concrete Eloquent Models from `getModelPaths()`,
     * grouped by subdirectory when models are organized into folders, or as a
     * clean alphabetically sorted list when flat.
     *
     * @return array<string, array<string, string>|string>
     */
    public static function getDataSources(): array
    {
        $paths = array_values(array_filter(static::getModelPaths(), fn (string $path): bool => is_dir($path)));
        $excluded = static::getExcludedModels();
        $cacheKey = md5(static::class.'|'.implode(',', static::$models).'|'.implode(',', $paths).'|'.implode(',', $excluded));

        if (isset(static::$discoveredSourcesCache[$cacheKey])) {
            return static::$discoveredSourcesCache[$cacheKey];
        }

        $candidates = static::$models !== []
            ? array_map(fn (string $class): array => ['class' => $class, 'group' => 'General'], static::$models)
            : static::discoverModelClasses($paths);

        $tableCache = [];
        $entries = [];

        foreach ($candidates as $candidate) {
            $class = $candidate['class'];
            $group = $candidate['group'];

            if (! is_string($class) || static::isModelExcluded($class, $excluded) || ! class_exists($class)) {
                continue;
            }

            if (! is_subclass_of($class, Model::class) || is_subclass_of($class, Pivot::class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract()) {
                continue;
            }

            $instance = rescue(fn (): Model => new $class, null, report: false);
            if ($instance === null) {
                continue;
            }

            $connectionName = (string) ($instance->getConnectionName() ?? '');
            $tableName = $instance->getTable();
            $tableKey = "{$connectionName}:{$tableName}";

            if (! array_key_exists($tableKey, $tableCache)) {
                $tableCache[$tableKey] = rescue(
                    fn (): bool => Schema::connection($instance->getConnectionName())->hasTable($tableName),
                    false,
                    report: false,
                );
            }

            if (! $tableCache[$tableKey]) {
                continue;
            }

            $entries[$class] = [
                'class' => $class,
                'group' => $group,
                'label' => static::labelForModel($class),
            ];
        }

        if ($entries === []) {
            return static::$discoveredSourcesCache[$cacheKey] = [];
        }

        $grouped = [];
        foreach ($entries as $entry) {
            $grouped[$entry['group']][] = $entry;
        }

        uksort($grouped, function (string $a, string $b): int {
            if ($a === 'General' && $b !== 'General') {
                return 1;
            }
            if ($b === 'General' && $a !== 'General') {
                return -1;
            }

            return strcasecmp($a, $b);
        });

        $options = [];
        foreach ($grouped as $groupName => $items) {
            usort($items, fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));

            foreach ($items as $item) {
                $options[$groupName][$item['class']] = $item['label'];
            }
        }

        if (count($options) === 1 && isset($options['General'])) {
            return static::$discoveredSourcesCache[$cacheKey] = $options['General'];
        }

        return static::$discoveredSourcesCache[$cacheKey] = $options;
    }

    /**
     * Human-readable display label for a discovered Eloquent Model.
     *
     * @param  class-string<Model>  $modelClass
     */
    protected static function labelForModel(string $modelClass): string
    {
        if (method_exists($modelClass, 'insightsLabel')) {
            $custom = trim((string) $modelClass::insightsLabel());
            if ($custom !== '') {
                return $custom;
            }
        }

        return Str::plural(Str::headline(class_basename($modelClass)));
    }

    /**
     * Scans model directories for PHP classes and records any subdirectory as a group name.
     *
     * @param  list<string>  $paths
     * @return list<array{class: string, group: string}>
     */
    protected static function discoverModelClasses(array $paths): array
    {
        $found = [];

        foreach ($paths as $root) {
            $finder = (new Finder)->files()->in($root)->name('*.php');

            foreach ($finder as $file) {
                $contents = $file->getContents();

                if (! preg_match('/^\s*namespace\s+([^;]+);/m', $contents, $nsMatch)) {
                    continue;
                }

                if (! preg_match('/^\s*(?:final\s+|readonly\s+)*class\s+([A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)/m', $contents, $classMatch)) {
                    continue;
                }

                $class = trim($nsMatch[1]).'\\'.trim($classMatch[1]);
                $relativeDir = $file->getRelativePath();
                $group = $relativeDir !== ''
                    ? Str::headline(str_replace(['/', '\\'], ' / ', $relativeDir))
                    : 'General';

                $found[] = [
                    'class' => $class,
                    'group' => $group,
                ];
            }
        }

        return $found;
    }

    public function getTitle(): string
    {
        return static::$title ?? 'Insights';
    }
}
