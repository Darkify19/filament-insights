<?php

namespace CarlJanzell\FilamentInsights\Widgets;

use Filament\Widgets\Widget;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class InsightNote extends Widget
{
    public const STYLES = [
        'subheader' => 'Sub-header',
        'callout' => 'Callout Box',
        'footer' => 'Footer / Footnote',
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

    #[Locked]
    public array $config = [];

    #[Locked]
    public string $resource = '';

    public function noteStyle(): string
    {
        $style = (string) ($this->config['note_style'] ?? 'callout');

        return array_key_exists($style, self::STYLES) ? $style : 'callout';
    }

    // Overridden as a method rather than declaring `$view`: Filament 3 declares `$view` static, 4 and 5 don't.
    public function render(): View
    {
        return view('filament-insights::widgets.note', $this->getViewData());
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $style = $this->noteStyle();
        $colorKey = is_string($this->config['color'] ?? null) && isset(self::ACCENTS[$this->config['color']])
            ? $this->config['color']
            : 'primary';
        [$accentLight, $accentDark] = self::ACCENTS[$colorKey];

        $icon = is_string($this->config['icon'] ?? null) && array_key_exists($this->config['icon'], InsightStat::ICONS)
            ? $this->config['icon']
            : null;

        return [
            'style' => $style,
            'eyebrow' => trim((string) ($this->config['eyebrow'] ?? '')),
            'title' => trim((string) ($this->config['label'] ?? '')),
            'body' => trim((string) ($this->config['body'] ?? '')),
            'icon' => $icon,
            'accentLight' => $accentLight,
            'accentDark' => $accentDark,
        ];
    }
}
