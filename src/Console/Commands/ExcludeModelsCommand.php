<?php

namespace CarlJanzell\FilamentInsights\Console\Commands;

use CarlJanzell\FilamentInsights\Pages\StandaloneInsightsPage;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Facades\File;
use ReflectionClass;
use Symfony\Component\Finder\Finder;

class ExcludeModelsCommand extends Command
{
    protected $signature = 'insights:exclude-models
                            {models?* : Model class names or wildcard patterns to exclude (e.g. "App\Models\Kafka*" or "*Staging")}
                            {--path= : Directory to scan for Eloquent models (defaults to app/Models)}
                            {--replace : Replace existing excluded_models instead of merging}';

    protected $description = 'Create or update config/filament-insights.php with Eloquent models to exclude from Insights auto-discovery';

    public function handle(): int
    {
        $configPath = config_path('filament-insights.php');
        $existingConfig = File::exists($configPath) ? require $configPath : [];
        $existingExcluded = is_array($existingConfig['excluded_models'] ?? null)
            ? array_values(array_filter($existingConfig['excluded_models'], static fn (mixed $v): bool => is_string($v) && trim($v) !== ''))
            : [];

        $argModels = array_values(array_filter(
            array_map(static fn (mixed $v): string => ltrim(trim((string) $v), '\\'), (array) $this->argument('models')),
            static fn (string $v): bool => $v !== '',
        ));

        if ($argModels !== []) {
            $selected = $this->option('replace')
                ? array_values(array_unique($argModels))
                : array_values(array_unique([...$existingExcluded, ...$argModels]));
        } else {
            $scanPath = is_string($this->option('path')) && trim($this->option('path')) !== ''
                ? trim($this->option('path'))
                : app_path('Models');

            $discovered = $this->discoverModelClasses($scanPath);

            if ($discovered === []) {
                $this->components->warn("No Eloquent models found in [{$scanPath}].");

                if (! File::exists($configPath)) {
                    $this->writeConfigFile($configPath, $existingExcluded);
                    $this->components->info("Created [{$configPath}].");
                }

                return self::SUCCESS;
            }

            $options = [];
            foreach ($discovered as $class) {
                $options[$class] = $class;
            }

            // Preserve any wildcard patterns that were already in config/filament-insights.php.
            $existingPatterns = array_values(array_filter(
                $existingExcluded,
                static fn (string $entry): bool => ! array_key_exists($entry, $options),
            ));
            $preselected = array_values(array_intersect($existingExcluded, array_keys($options)));

            if (function_exists('Laravel\Prompts\multiselect')) {
                $picked = \Laravel\Prompts\multiselect(
                    label: 'Select models to exclude from Filament Insights:',
                    options: $options,
                    default: $preselected,
                    scroll: 15,
                    hint: 'Space to toggle, Enter to save to config/filament-insights.php',
                );
            } else {
                $picked = (array) $this->choice(
                    'Select models to exclude (comma-separated)',
                    array_values($options),
                    multiple: true,
                );
            }

            $selected = array_values(array_unique([
                ...$existingPatterns,
                ...array_map(static fn (mixed $v): string => ltrim(trim((string) $v), '\\'), $picked),
            ]));
        }

        $this->writeConfigFile($configPath, $selected);
        StandaloneInsightsPage::flushDataSourceCache();

        $count = count($selected);
        $this->components->info("Updated [{$configPath}] with {$count} excluded model ".($count === 1 ? 'entry' : 'entries').'.');

        foreach ($selected as $entry) {
            $this->line("  - {$entry}");
        }

        return self::SUCCESS;
    }

    /**
     * @return list<class-string<Model>>
     */
    protected function discoverModelClasses(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $classes = [];

        foreach ((new Finder)->files()->in($directory)->name('*.php') as $file) {
            $contents = $file->getContents();

            if (! preg_match('/^\s*namespace\s+([^;]+);/m', $contents, $nsMatch)) {
                continue;
            }

            if (! preg_match('/^\s*(?:final\s+|readonly\s+)*class\s+([A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)/m', $contents, $classMatch)) {
                continue;
            }

            $class = trim($nsMatch[1]).'\\'.trim($classMatch[1]);

            if (! class_exists($class) || ! is_subclass_of($class, Model::class) || is_subclass_of($class, Pivot::class)) {
                continue;
            }

            if ((new ReflectionClass($class))->isAbstract()) {
                continue;
            }

            $classes[] = $class;
        }

        sort($classes, SORT_NATURAL | SORT_FLAG_CASE);

        return $classes;
    }

    /**
     * @param  list<string>  $excludedModels
     */
    protected function writeConfigFile(string $configPath, array $excludedModels): void
    {
        File::ensureDirectoryExists(dirname($configPath));

        $lines = array_map(static function (string $entry): string {
            if (! str_contains($entry, '*') && class_exists($entry)) {
                return '        \\'.ltrim($entry, '\\').'::class,';
            }

            return '        '.var_export($entry, true).',';
        }, $excludedModels);

        $entriesBlock = $lines !== []
            ? "\n".implode("\n", $lines)."\n    "
            : "\n        // \\App\\Models\\KafkaLivePersonnel::class,\n        // 'App\\\\Models\\\\Kafka*',\n    ";

        $php = <<<PHP
<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Excluded Models
    |--------------------------------------------------------------------------
    |
    | Eloquent model classes or wildcard patterns (e.g. "App\\Models\\Kafka*",
    | "*Staging", "*Setting") that should be unlisted from StandaloneInsightsPage
    | auto-discovery and blocked from dashboard widget queries.
    |
    | Tip: Run `php artisan insights:exclude-models` to interactively pick
    | models to exclude and update this file automatically.
    |
    */
    'excluded_models' => [{$entriesBlock}],
];

PHP;

        File::put($configPath, $php);
    }
}
