<x-filament-widgets::widget class="fi-wi-insights-hero">
    <div
        class="fi-section fi-insights-hero-shell fi-insights-hero--{{ $variant }} fi-insights-hero--size-{{ $size }}"
        style="--fi-hero-accent: {{ $accentLight }}; --fi-hero-accent-dark: {{ $accentDark }};"
    >
        <div class="fi-insights-hero-grid {{ $variant === 'split' && $cards !== [] ? 'has-cards' : '' }}">
            <div class="fi-insights-hero-copy">
                @if ($eyebrow !== '')
                    <div class="fi-insights-hero-eyebrow">
                        <span class="fi-insights-hero-dot" aria-hidden="true"></span>
                        <span>{{ $eyebrow }}</span>
                    </div>
                @endif

                @if ((string) $headlineHtml !== '')
                    <h1 class="fi-insights-hero-title">{{ $headlineHtml }}</h1>
                @endif

                @if ($description !== '')
                    <p class="fi-insights-hero-desc">{{ $description }}</p>
                @endif

                @if ($metrics !== [])
                    <div class="fi-insights-hero-metrics" role="list">
                        @foreach ($metrics as $metric)
                            <div class="fi-insights-hero-metric" role="listitem">
                                <span class="fi-insights-hero-metric-val">{{ $metric['value'] }}</span>
                                <span class="fi-insights-hero-metric-lbl">{{ $metric['label'] }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            @if ($variant === 'split' && $cards !== [])
                <div class="fi-insights-hero-cards" role="list">
                    @foreach ($cards as $card)
                        @if ($card['url'] !== null)
                            <a
                                href="{{ $card['url'] }}"
                                class="fi-insights-hero-card is-link"
                                role="listitem"
                            >
                                <span class="fi-insights-hero-card-icon" aria-hidden="true">
                                    <x-filament::icon :icon="$card['icon']" style="width: 1.15rem; height: 1.15rem" />
                                </span>
                                <span class="fi-insights-hero-card-body">
                                    <span class="fi-insights-hero-card-title">{{ $card['title'] }}</span>
                                    @if ($card['subtitle'] !== '')
                                        <span class="fi-insights-hero-card-sub">{{ $card['subtitle'] }}</span>
                                    @endif
                                </span>
                            </a>
                        @else
                            <div class="fi-insights-hero-card" role="listitem">
                                <span class="fi-insights-hero-card-icon" aria-hidden="true">
                                    <x-filament::icon :icon="$card['icon']" style="width: 1.15rem; height: 1.15rem" />
                                </span>
                                <span class="fi-insights-hero-card-body">
                                    <span class="fi-insights-hero-card-title">{{ $card['title'] }}</span>
                                    @if ($card['subtitle'] !== '')
                                        <span class="fi-insights-hero-card-sub">{{ $card['subtitle'] }}</span>
                                    @endif
                                </span>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <style>
        .fi-wi-insights-hero,
        .fi-wi-insights-hero * {
            font-family: inherit;
        }
        .fi-insights-hero-shell {
            container-type: inline-size;
            container-name: fi-insights-hero;
            padding: 1.65rem 1.75rem;
            border-radius: 1rem;
            --fi-hero-tone: var(--fi-hero-accent);
        }
        .dark .fi-insights-hero-shell {
            --fi-hero-tone: var(--fi-hero-accent-dark);
        }
        .fi-insights-hero--header {
            padding: 0.75rem 0.25rem;
        }
        .fi-insights-hero-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 1.5rem;
            align-items: center;
        }
        @container fi-insights-hero (min-width: 740px) {
            .fi-insights-hero-grid.has-cards {
                grid-template-columns: minmax(0, 1.35fr) minmax(17rem, 0.95fr);
                gap: 2rem;
            }
        }
        .fi-insights-hero-copy {
            min-width: 0;
        }
        .fi-insights-hero-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.24rem 0.7rem;
            margin-bottom: 0.85rem;
            border-radius: 9999px;
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--fi-hero-tone);
            background: color-mix(in srgb, var(--fi-hero-tone) 11%, transparent);
            border: 1px solid color-mix(in srgb, var(--fi-hero-tone) 24%, transparent);
        }
        .fi-insights-hero-dot {
            width: 0.45rem;
            height: 0.45rem;
            border-radius: 9999px;
            background: var(--fi-hero-tone);
            flex-shrink: 0;
        }
        .fi-insights-hero-title {
            margin: 0;
            font-size: clamp(1.65rem, 3.1cqi, 2.5rem);
            font-weight: 800;
            line-height: 1.12;
            letter-spacing: -0.03em;
        }
        .fi-insights-hero--header .fi-insights-hero-title {
            font-size: clamp(1.5rem, 2.4cqi, 2.05rem);
            color: var(--fi-hero-tone);
        }

        /* Responsive horizontal-scaling text size presets (Compact / Default / Large / Display). */
        .fi-insights-hero--size-sm .fi-insights-hero-title {
            font-size: clamp(1.25rem, 2.2cqi, 1.75rem);
        }
        .fi-insights-hero--size-sm.fi-insights-hero--header .fi-insights-hero-title {
            font-size: clamp(1.15rem, 1.9cqi, 1.55rem);
        }
        .fi-insights-hero--size-sm .fi-insights-hero-desc {
            font-size: 0.85rem;
        }
        .fi-insights-hero--size-sm .fi-insights-hero-metric-val {
            font-size: 1.15rem;
        }

        .fi-insights-hero--size-lg .fi-insights-hero-title {
            font-size: clamp(2.1rem, 4.4cqi, 3.35rem);
            line-height: 1.08;
        }
        .fi-insights-hero--size-lg.fi-insights-hero--header .fi-insights-hero-title {
            font-size: clamp(1.85rem, 3.5cqi, 2.75rem);
        }
        .fi-insights-hero--size-lg .fi-insights-hero-desc {
            font-size: 1.06rem;
        }
        .fi-insights-hero--size-lg .fi-insights-hero-eyebrow {
            font-size: 0.76rem;
        }
        .fi-insights-hero--size-lg .fi-insights-hero-metric-val {
            font-size: 1.75rem;
        }
        .fi-insights-hero--size-lg .fi-insights-hero-metric-lbl {
            font-size: 0.82rem;
        }

        .fi-insights-hero--size-xl .fi-insights-hero-title {
            font-size: clamp(2.55rem, 5.8cqi, 4.35rem);
            line-height: 1.05;
            letter-spacing: -0.035em;
        }
        .fi-insights-hero--size-xl.fi-insights-hero--header .fi-insights-hero-title {
            font-size: clamp(2.2rem, 4.6cqi, 3.45rem);
        }
        .fi-insights-hero--size-xl .fi-insights-hero-desc {
            font-size: 1.16rem;
        }
        .fi-insights-hero--size-xl .fi-insights-hero-eyebrow {
            font-size: 0.82rem;
        }
        .fi-insights-hero--size-xl .fi-insights-hero-metric-val {
            font-size: 2.1rem;
        }
        .fi-insights-hero--size-xl .fi-insights-hero-metric-lbl {
            font-size: 0.86rem;
        }
        .fi-insights-hero-accent {
            color: var(--fi-hero-tone);
        }
        .fi-insights-hero-desc {
            margin: 0.75rem 0 0;
            max-width: 44rem;
            font-size: 0.95rem;
            line-height: 1.55;
            opacity: 0.76;
        }
        .fi-insights-hero-metrics {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem 0;
            margin-top: 1.45rem;
        }
        .fi-insights-hero-metric {
            display: flex;
            flex-direction: column;
            min-width: 0;
            padding-right: 1.45rem;
            margin-right: 1.45rem;
            border-right: 1px solid color-mix(in srgb, currentColor 14%, transparent);
        }
        .fi-insights-hero-metric:last-child {
            padding-right: 0;
            margin-right: 0;
            border-right: 0;
        }
        .fi-insights-hero-metric-val {
            font-size: 1.4rem;
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: -0.025em;
            font-variant-numeric: tabular-nums;
            color: var(--fi-hero-tone);
        }
        .fi-insights-hero-metric-lbl {
            margin-top: 0.25rem;
            font-size: 0.76rem;
            font-weight: 500;
            opacity: 0.68;
        }
        .fi-insights-hero-cards {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            min-width: 0;
        }
        .fi-insights-hero-card {
            display: flex;
            align-items: center;
            gap: 0.9rem;
            padding: 0.9rem 1.05rem;
            border-radius: 0.85rem;
            border: 1px solid color-mix(in srgb, currentColor 12%, transparent);
            background: rgb(255 255 255 / 0.84);
            color: inherit;
            text-decoration: none;
            transition: transform 140ms ease, border-color 140ms ease, box-shadow 140ms ease;
        }
        .dark .fi-insights-hero-card {
            background: rgb(255 255 255 / 0.045);
            border-color: rgb(255 255 255 / 0.10);
        }
        .fi-insights-hero-card.is-link:hover {
            transform: translateY(-1px);
            border-color: color-mix(in srgb, var(--fi-hero-tone) 40%, transparent);
            box-shadow: 0 8px 20px -12px rgb(0 0 0 / 0.22);
        }
        .fi-insights-hero-card-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 2.35rem;
            height: 2.35rem;
            border-radius: 0.65rem;
            color: var(--fi-hero-tone);
            background: color-mix(in srgb, var(--fi-hero-tone) 12%, transparent);
            flex-shrink: 0;
        }
        .fi-insights-hero-card-body {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }
        .fi-insights-hero-card-title {
            font-size: 0.88rem;
            font-weight: 700;
            line-height: 1.3;
            color: var(--fi-hero-tone);
        }
        .fi-insights-hero-card-sub {
            margin-top: 0.12rem;
            font-size: 0.78rem;
            line-height: 1.35;
            opacity: 0.72;
        }
    </style>
</x-filament-widgets::widget>
