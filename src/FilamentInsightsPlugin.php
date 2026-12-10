<?php

namespace CarlJanzell\FilamentInsights;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Concerns\EvaluatesClosures;
use Filament\Widgets\Widget;

class FilamentInsightsPlugin implements Plugin
{
    use EvaluatesClosures;

    /**
     * Hand-written widgets an admin may place on a dashboard as-is.
     *
     * @var array<int, class-string<Widget>>
     */
    protected array $widgets = [];

    /**
     * Pre-made section or page blueprints offered in the Templates gallery.
     *
     * @var array<int, array<string, mixed>>
     */
    protected array $templates = [];

    protected bool|Closure $canManage = true;

    protected ?string $currency = null;

    protected ?bool $lazyWidgets = null;

    /**
     * Eloquent model classes or wildcard patterns excluded from StandaloneInsightsPage auto-discovery.
     *
     * @var array<int, string>
     */
    protected array $excludedModels = [];

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(app(static::class)->getId());

        return $plugin;
    }

    public function getId(): string
    {
        return 'insights';
    }

    public function register(Panel $panel): void {}

    public function boot(Panel $panel): void {}

    /**
     * @param  array<int, class-string<Widget>>  $widgets
     */
    public function widgets(array $widgets): static
    {
        $this->widgets = $widgets;

        return $this;
    }

    /**
     * @return array<int, class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return $this->widgets;
    }

    /**
     * Register reusable pre-made dashboard/section templates.
     *
     * @param  array<int, array<string, mixed>>  $templates
     */
    public function templates(array $templates): static
    {
        $this->templates = $templates;

        return $this;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getTemplates(): array
    {
        return $this->templates;
    }

    /**
     * Who may edit dashboards. Everyone who can open the page can view it.
     */
    public function canManage(bool|Closure $condition): static
    {
        $this->canManage = $condition;

        return $this;
    }

    /**
     * ISO 4217 code (e.g. "PHP") that lets admins show an amount as money.
     */
    public function currency(?string $code): static
    {
        $this->currency = $code;

        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    /**
     * Whether dashboard data widgets lazy-load with skeletal placeholders on initial render.
     * Defaults to enabled in browser requests and synchronous during unit tests.
     */
    public function lazyWidgets(bool $lazy = true): static
    {
        $this->lazyWidgets = $lazy;

        return $this;
    }

    public function isLazyWidgets(): bool
    {
        return $this->lazyWidgets ?? ! app()->runningUnitTests();
    }

    /**
     * Unlist specific Eloquent model classes or wildcard patterns (e.g. "App\Models\Kafka*", "*Staging")
     * from StandaloneInsightsPage auto-discovery and widget queries.
     *
     * @param  array<int, string>  $models
     */
    public function excludeModels(array $models): static
    {
        $this->excludedModels = array_values(array_filter(
            array_map(static fn (mixed $v): string => ltrim(trim((string) $v), '\\'), $models),
            static fn (string $v): bool => $v !== '',
        ));

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getExcludedModels(): array
    {
        return $this->excludedModels;
    }

    public function isManageable(): bool
    {
        return (bool) $this->evaluate($this->canManage);
    }
}
