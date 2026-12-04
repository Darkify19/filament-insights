<?php

namespace CarlJanzell\FilamentInsights\Widgets;

use CarlJanzell\FilamentInsights\Support\InsightQuery;
use Filament\Resources\Resource;
use Filament\Widgets\Widget;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Livewire\Attributes\Locked;

class InsightHero extends Widget
{
    public const VARIANTS = [
        'banner' => 'Hero Banner',
        'split' => 'Hero + Highlights',
        'header' => 'Compact Header',
    ];

    public const SIZES = [
        'sm' => 'Compact',
        'md' => 'Default',
        'lg' => 'Large',
        'xl' => 'Display',
    ];

    /** Semantic accent => [light hex, dark hex]. */
    protected const ACCENTS = [
        'primary' => ['var(--primary-600, #1F6E50)', 'var(--primary-400, #34D399)'],
        'info' => ['#0284c7', '#38bdf8'],
        'success' => ['#059669', '#34d399'],
        'warning' => ['#d97706', '#fbbf24'],
        'danger' => ['#e11d48', '#fb7185'],
        'gray' => ['#475569', '#94a3b8'],
    ];

    /** Locked: resource class names in inline metrics reach SQL. */
    #[Locked]
    public array $config = [];

    #[Locked]
    public string $resource = '';

    public function variant(): string
    {
        $variant = (string) ($this->config['variant'] ?? 'banner');

        return array_key_exists($variant, self::VARIANTS) ? $variant : 'banner';
    }

    public function size(): string
    {
        $size = (string) ($this->config['size'] ?? 'md');

        return array_key_exists($size, self::SIZES) ? $size : 'md';
    }

    // Overridden as a method rather than declaring `$view`: Filament 3 declares `$view` static, 4 and 5 don't.
    public function render(): View
    {
        return view('filament-insights::widgets.hero', $this->getViewData());
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $variant = $this->variant();
        $title = trim((string) ($this->config['label'] ?? ''));
        $highlight = trim((string) ($this->config['highlight'] ?? ''));
        $eyebrow = trim((string) ($this->config['eyebrow'] ?? ''));
        $description = trim((string) ($this->config['description'] ?? ''));

        $colorKey = is_string($this->config['color'] ?? null) && isset(self::ACCENTS[$this->config['color']])
            ? $this->config['color']
            : 'primary';
        [$accentLight, $accentDark] = self::ACCENTS[$colorKey];

        $metrics = [];
        if ($variant !== 'header' && is_array($this->config['metrics'] ?? null)) {
            foreach (array_slice($this->config['metrics'], 0, 4) as $metric) {
                if (! is_array($metric)) {
                    continue;
                }

                $metricLabel = trim((string) ($metric['label'] ?? ''));
                $source = (string) ($metric['source'] ?? 'custom');
                $displayValue = null;

                if ($source === 'model') {
                    $target = is_string($metric['resource'] ?? null) ? $metric['resource'] : '';
                    if ($target !== '' && class_exists($target) && (is_subclass_of($target, Model::class) || is_subclass_of($target, Resource::class))) {
                        $count = rescue(
                            fn (): float => (new InsightQuery($target))->value(['aggregate' => 'count']),
                            0.0,
                            report: false,
                        );
                        $displayValue = Number::format($count, maxPrecision: 0);
                    }
                } else {
                    $manual = trim((string) ($metric['value'] ?? ''));
                    $displayValue = $manual !== '' ? $manual : null;
                }

                if ($displayValue !== null && $metricLabel !== '') {
                    $metrics[] = [
                        'value' => $displayValue,
                        'label' => $metricLabel,
                    ];
                }
            }
        }

        $cards = [];
        if ($variant === 'split' && is_array($this->config['cards'] ?? null)) {
            foreach (array_slice($this->config['cards'], 0, 4) as $card) {
                if (! is_array($card)) {
                    continue;
                }

                $cardTitle = trim((string) ($card['title'] ?? ''));
                if ($cardTitle === '') {
                    continue;
                }

                $icon = is_string($card['icon'] ?? null) && array_key_exists($card['icon'], InsightStat::ICONS)
                    ? $card['icon']
                    : 'heroicon-m-sparkles';

                $cards[] = [
                    'icon' => $icon,
                    'title' => $cardTitle,
                    'subtitle' => trim((string) ($card['subtitle'] ?? '')),
                    'url' => static::sanitizeUrl(is_string($card['url'] ?? null) ? $card['url'] : null),
                ];
            }
        }

        return [
            'variant' => $variant,
            'size' => $this->size(),
            'eyebrow' => $eyebrow,
            'headlineHtml' => $this->formatHeadline($title, $highlight),
            'description' => $description,
            'accentLight' => $accentLight,
            'accentDark' => $accentDark,
            'metrics' => $metrics,
            'cards' => $cards,
        ];
    }

    /**
     * Escapes the headline safely before optionally wrapping a matching highlight phrase in an accent span.
     */
    protected function formatHeadline(string $title, string $highlight): HtmlString
    {
        $escapedTitle = e($title);

        if ($highlight === '') {
            return new HtmlString($escapedTitle);
        }

        $escapedHighlight = e($highlight);
        $pattern = '/'.preg_quote($escapedHighlight, '/').'/i';

        $replaced = preg_replace(
            $pattern,
            '<span class="fi-insights-hero-accent">$0</span>',
            $escapedTitle,
            1,
        );

        return new HtmlString(is_string($replaced) ? $replaced : $escapedTitle);
    }

    /**
     * Allows only safe relative paths, in-page anchors, or http(s) URLs.
     */
    public static function sanitizeUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, '#')) {
            return $url;
        }

        // Allow app-relative paths, but explicitly reject protocol-relative URLs (`//evil.com` or `/\evil.com`).
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\')) {
            return $url;
        }

        if (preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        $cfg = is_array($params['config'] ?? null) ? $params['config'] : $this->config;

        return view('filament-insights::components.skeleton', [
            'variant' => 'hero',
            'heroVariant' => is_string($cfg['variant'] ?? null) ? $cfg['variant'] : 'banner',
        ]);
    }
}
