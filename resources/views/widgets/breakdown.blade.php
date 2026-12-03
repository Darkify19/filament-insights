<x-filament-widgets::widget class="fi-wi-insights-breakdown">
    <x-filament::section
        :heading="$heading"
        :description="$description"
    >
        @if ($items === [])
            <div class="fi-insights-bd-empty">
                No matching records
            </div>
        @elseif ($style === 'cards')
            <div class="fi-insights-bd-wrap">
                <div class="fi-insights-bd-cards" role="list">
                    @foreach ($items as $item)
                        <div class="fi-insights-bd-card" role="listitem">
                            <div class="fi-insights-bd-card-head">
                                <span class="fi-insights-bd-card-title" title="{{ $item['label'] }}">
                                    {{ $item['label'] }}
                                </span>
                                <span
                                    class="fi-insights-bd-dot"
                                    style="background-color: {{ $item['color'] }}"
                                    aria-hidden="true"
                                ></span>
                            </div>

                            <div class="fi-insights-bd-card-value">
                                {{ $item['formatted'] }}
                            </div>

                            @if ($item['share'] !== null)
                                <div class="fi-insights-bd-card-sub">
                                    {{ number_format($item['share'], 1) }}% of {{ $unitNoun }}
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if ($totalFormatted !== null || filled($insightCaption))
                    <div class="fi-insights-bd-footer">
                        @if (filled($insightCaption))
                            <span>{{ $insightCaption }}</span>
                        @endif
                        @if ($totalFormatted !== null)
                            <span class="fi-insights-bd-total">
                                Total: <strong>{{ $totalFormatted }}</strong> across {{ $itemCount }} {{ $itemCount === 1 ? 'group' : 'groups' }}
                            </span>
                        @endif
                    </div>
                @endif
            </div>
        @else
            <div class="fi-insights-bd-wrap">
                <div class="fi-insights-bd-dist" role="list">
                    @foreach ($items as $item)
                        <div class="fi-insights-bd-dist-item" role="listitem">
                            <div class="fi-insights-bd-dist-row">
                                <span class="fi-insights-bd-dist-label" title="{{ $item['label'] }}">
                                    {{ $item['label'] }}
                                </span>
                                <span class="fi-insights-bd-dist-val">
                                    <strong>{{ $item['formatted'] }}</strong>
                                    @if ($item['share'] !== null)
                                        <span class="fi-insights-bd-dist-share">· {{ number_format($item['share'], 1) }}%</span>
                                    @endif
                                </span>
                            </div>

                            <div class="fi-insights-bd-track" aria-hidden="true">
                                <div
                                    class="fi-insights-bd-fill"
                                    style="width: {{ $item['barWidth'] }}%; background-color: {{ $accent }};"
                                ></div>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($totalFormatted !== null || filled($insightCaption))
                    <div class="fi-insights-bd-footer">
                        @if (filled($insightCaption))
                            <span>{{ $insightCaption }}</span>
                        @endif
                        @if ($totalFormatted !== null)
                            <span class="fi-insights-bd-total">
                                Total: <strong>{{ $totalFormatted }}</strong>
                            </span>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </x-filament::section>

    <style>
        .fi-wi-insights-breakdown,
        .fi-wi-insights-breakdown * {
            font-family: inherit;
        }
        .fi-insights-bd-empty {
            padding: 2.25rem 1rem;
            text-align: center;
            font-size: 0.875rem;
            opacity: 0.65;
        }
        .fi-insights-bd-wrap {
            container-type: inline-size;
            container-name: fi-insights-bd;
            width: 100%;
            min-width: 0;
        }

        /* Editorial Distribution Progress List */
        .fi-insights-bd-dist {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 1.05rem 1.75rem;
        }
        @container fi-insights-bd (min-width: 520px) {
            .fi-insights-bd-dist {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        .fi-insights-bd-dist-item {
            min-width: 0;
        }
        .fi-insights-bd-dist-row {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 0.45rem;
        }
        .fi-insights-bd-dist-label {
            font-size: 0.875rem;
            font-weight: 600;
            line-height: 1.3;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            min-width: 0;
        }
        .fi-insights-bd-dist-val {
            font-size: 0.82rem;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .fi-insights-bd-dist-share {
            opacity: 0.62;
            font-weight: 500;
        }
        .fi-insights-bd-track {
            width: 100%;
            height: 0.5rem;
            border-radius: 9999px;
            background: color-mix(in srgb, currentColor 10%, transparent);
            overflow: hidden;
        }
        .fi-insights-bd-fill {
            height: 100%;
            min-width: 4px;
            border-radius: 9999px;
            transition: width 320ms cubic-bezier(0.22, 1, 0.36, 1);
        }

        /* Editorial Mini Metric Cards Grid */
        .fi-insights-bd-cards {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 0.85rem;
        }
        @container fi-insights-bd (min-width: 400px) {
            .fi-insights-bd-cards {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @container fi-insights-bd (min-width: 680px) {
            .fi-insights-bd-cards {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }
        @container fi-insights-bd (min-width: 960px) {
            .fi-insights-bd-cards {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }
        .fi-insights-bd-card {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-width: 0;
            padding: 0.95rem 1.05rem;
            border-radius: 0.75rem;
            border: 1px solid color-mix(in srgb, currentColor 11%, transparent);
            background: color-mix(in srgb, currentColor 2.5%, transparent);
            transition: border-color 150ms ease, background-color 150ms ease, transform 150ms ease;
        }
        .fi-insights-bd-card:hover {
            border-color: color-mix(in srgb, currentColor 22%, transparent);
            background: color-mix(in srgb, currentColor 4.5%, transparent);
        }
        .dark .fi-insights-bd-card {
            background: rgb(255 255 255 / 0.035);
            border-color: rgb(255 255 255 / 0.09);
        }
        .dark .fi-insights-bd-card:hover {
            background: rgb(255 255 255 / 0.06);
            border-color: rgb(255 255 255 / 0.18);
        }
        .dark .fi-insights-bd-track {
            background: rgb(255 255 255 / 0.10);
        }
        .fi-insights-bd-card-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.5rem;
            margin-bottom: 0.75rem;
        }
        .fi-insights-bd-card-title {
            font-size: 0.82rem;
            font-weight: 600;
            line-height: 1.35;
            opacity: 0.82;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .fi-insights-bd-dot {
            width: 0.55rem;
            height: 0.55rem;
            border-radius: 9999px;
            flex-shrink: 0;
            margin-top: 0.25rem;
        }
        .fi-insights-bd-card-value {
            font-size: 1.55rem;
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: -0.025em;
            font-variant-numeric: tabular-nums;
        }
        .fi-insights-bd-card-sub {
            margin-top: 0.3rem;
            font-size: 0.74rem;
            opacity: 0.62;
            font-variant-numeric: tabular-nums;
        }

        /* Shared Editorial Footer */
        .fi-insights-bd-footer {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.4rem 1rem;
            margin-top: 1rem;
            padding-top: 0.75rem;
            border-top: 1px solid color-mix(in srgb, currentColor 10%, transparent);
            font-size: 0.78rem;
            opacity: 0.74;
        }
        .fi-insights-bd-total {
            font-variant-numeric: tabular-nums;
            margin-left: auto;
        }
    </style>
</x-filament-widgets::widget>
