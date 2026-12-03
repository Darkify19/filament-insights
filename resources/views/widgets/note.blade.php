<x-filament-widgets::widget class="fi-wi-insights-note">
    <div
        class="fi-section fi-insights-note-shell fi-insights-note--{{ $style }}"
        style="--fi-note-accent: {{ $accentLight }}; --fi-note-accent-dark: {{ $accentDark }};"
    >
        @if ($style === 'footer')
            <div class="fi-insights-note-footer-row">
                @if ($icon !== null)
                    <span class="fi-insights-note-footer-icon" aria-hidden="true">
                        <x-filament::icon :icon="$icon" style="width: 0.95rem; height: 0.95rem" />
                    </span>
                @else
                    <span class="fi-insights-note-dot" aria-hidden="true"></span>
                @endif

                <div class="fi-insights-note-footer-copy">
                    @if ($title !== '' && $body !== '')
                        <strong>{{ $title }}</strong> — {!! nl2br(e($body)) !!}
                    @elseif ($body !== '')
                        {!! nl2br(e($body)) !!}
                    @elseif ($title !== '')
                        {{ $title }}
                    @endif
                </div>
            </div>
        @elseif ($style === 'subheader')
            <div class="fi-insights-note-sub-wrap">
                @if ($eyebrow !== '')
                    <div class="fi-insights-note-eyebrow">{{ $eyebrow }}</div>
                @endif

                @if ($title !== '')
                    <h3 class="fi-insights-note-sub-title">{{ $title }}</h3>
                @endif

                @if ($body !== '')
                    <p class="fi-insights-note-sub-body">{!! nl2br(e($body)) !!}</p>
                @endif
            </div>
        @else
            <div class="fi-insights-note-callout-row">
                @if ($icon !== null)
                    <span class="fi-insights-note-callout-icon" aria-hidden="true">
                        <x-filament::icon :icon="$icon" style="width: 1.15rem; height: 1.15rem" />
                    </span>
                @endif

                <div class="fi-insights-note-callout-copy">
                    @if ($eyebrow !== '')
                        <div class="fi-insights-note-eyebrow">{{ $eyebrow }}</div>
                    @endif

                    @if ($title !== '')
                        <h3 class="fi-insights-note-callout-title">{{ $title }}</h3>
                    @endif

                    @if ($body !== '')
                        <p class="fi-insights-note-callout-body">{!! nl2br(e($body)) !!}</p>
                    @endif
                </div>
            </div>
        @endif
    </div>

    <style>
        .fi-wi-insights-note,
        .fi-wi-insights-note * {
            font-family: inherit;
        }
        .fi-insights-note-shell {
            --fi-note-tone: var(--fi-note-accent);
        }
        .dark .fi-insights-note-shell {
            --fi-note-tone: var(--fi-note-accent-dark);
        }
        .fi-insights-note-eyebrow {
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--fi-note-tone);
            margin-bottom: 0.25rem;
        }

        /* Sub-header style */
        .fi-insights-note--subheader {
            padding: 0.45rem 0.25rem;
        }
        .fi-insights-note-sub-title {
            margin: 0;
            font-size: 1.2rem;
            font-weight: 700;
            line-height: 1.25;
            letter-spacing: -0.02em;
        }
        .fi-insights-note-sub-body {
            margin: 0.35rem 0 0;
            max-width: 48rem;
            font-size: 0.88rem;
            line-height: 1.5;
            opacity: 0.74;
        }

        /* Callout Box style */
        .fi-insights-note--callout {
            padding: 1.1rem 1.25rem;
            border-radius: 0.85rem;
            border-left: 3px solid var(--fi-note-tone) !important;
        }
        .fi-insights-note-callout-row {
            display: flex;
            align-items: flex-start;
            gap: 0.85rem;
        }
        .fi-insights-note-callout-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 2.15rem;
            height: 2.15rem;
            border-radius: 0.6rem;
            color: var(--fi-note-tone);
            background: color-mix(in srgb, var(--fi-note-tone) 12%, transparent);
            flex-shrink: 0;
        }
        .fi-insights-note-callout-copy {
            min-width: 0;
            flex: 1 1 auto;
        }
        .fi-insights-note-callout-title {
            margin: 0;
            font-size: 0.96rem;
            font-weight: 700;
            line-height: 1.3;
        }
        .fi-insights-note-callout-body {
            margin: 0.3rem 0 0;
            font-size: 0.86rem;
            line-height: 1.5;
            opacity: 0.78;
        }

        /* Footer / Footnote style */
        .fi-insights-note--footer {
            padding: 0.75rem 1.05rem;
            border-radius: 0.7rem;
            background: color-mix(in srgb, currentColor 4%, transparent) !important;
            border: 1px solid color-mix(in srgb, currentColor 10%, transparent) !important;
            box-shadow: none !important;
        }
        .dark .fi-insights-note--footer {
            background: rgb(255 255 255 / 0.035) !important;
            border-color: rgb(255 255 255 / 0.08) !important;
        }
        .fi-insights-note-footer-row {
            display: flex;
            align-items: flex-start;
            gap: 0.6rem;
            font-size: 0.8rem;
            line-height: 1.45;
            opacity: 0.76;
        }
        .fi-insights-note-dot {
            width: 0.4rem;
            height: 0.4rem;
            margin-top: 0.42rem;
            border-radius: 9999px;
            background: var(--fi-note-tone);
            flex-shrink: 0;
        }
        .fi-insights-note-footer-icon {
            display: inline-flex;
            margin-top: 0.1rem;
            color: var(--fi-note-tone);
            flex-shrink: 0;
        }
        .fi-insights-note-footer-copy {
            min-width: 0;
        }
    </style>
</x-filament-widgets::widget>
