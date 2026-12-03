@php
    use Filament\Support\Facades\FilamentAsset;
@endphp

<x-filament-widgets::widget class="fi-wi-chart fi-wi-insights-chart">
    <x-filament::section
        :heading="$heading"
        :description="$description"
    >
        @if ($isEmpty)
            <div class="fi-insights-chart-empty">
                No matching records
            </div>
        @else
            <div class="fi-insights-chart-stage {{ $style === 'doughnut' ? 'is-doughnut' : '' }}">
                <div
                    x-load
                    x-load-src="{{ FilamentAsset::getAlpineComponentSrc('chart', 'filament/widgets') }}"
                    wire:ignore
                    data-chart-type="{{ $type }}"
                    x-data="chart({
                        cachedData: @js($cachedData),
                        options: @js($options),
                        type: @js($type),
                    })"
                    class="fi-wi-chart-canvas-ctn fi-insights-chart-canvas-wrap"
                    style="height: {{ $maxHeight }}; max-height: {{ $maxHeight }}; position: relative;"
                >
                    <canvas
                        x-ref="canvas"
                        style="width: 100%; height: 100%;"
                    ></canvas>

                    <span aria-hidden="true" x-ref="backgroundColorElement" class="fi-wi-chart-bg-color"></span>
                    <span aria-hidden="true" x-ref="borderColorElement" class="fi-wi-chart-border-color"></span>
                    <span aria-hidden="true" x-ref="gridColorElement" class="fi-wi-chart-grid-color"></span>
                    <span aria-hidden="true" x-ref="textColorElement" class="fi-wi-chart-text-color"></span>
                    <span aria-hidden="true" x-ref="tooltipBackgroundColorElement" class="fi-wi-chart-tooltip-bg-color"></span>
                    <span aria-hidden="true" x-ref="tooltipTextColorElement" class="fi-wi-chart-tooltip-text-color"></span>
                    <span aria-hidden="true" x-ref="tooltipBorderColorElement" class="fi-wi-chart-tooltip-border-color"></span>
                </div>

                @if ($centerTotal !== null)
                    <div class="fi-insights-donut-center" aria-hidden="true">
                        <div class="fi-insights-donut-total">{{ $centerTotal }}</div>
                        <div class="fi-insights-donut-sub">{{ $centerSubtitle }}</div>
                    </div>
                @endif
            </div>

            @if ($legendItems !== [])
                <div class="fi-insights-chart-legend" role="list">
                    @foreach ($legendItems as $item)
                        <div class="fi-insights-legend-item" role="listitem" title="{{ $item['label'] }}: {{ $item['formatted'] }}{{ $item['share'] !== null ? ' ('.$item['share'].'%)' : '' }}">
                            <span class="fi-insights-legend-dot" style="background-color: {{ $item['color'] }}" aria-hidden="true"></span>
                            <span class="fi-insights-legend-label">{{ $item['label'] }}</span>
                            <span class="fi-insights-legend-meta">
                                {{ $item['formatted'] }}@if ($item['share'] !== null) · {{ number_format($item['share'], 1) }}%@endif
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif

            @if (filled($insightCaption))
                <div class="fi-insights-chart-footer">
                    {{ $insightCaption }}
                </div>
            @endif
        @endif
    </x-filament::section>

    <style>
        .fi-wi-insights-chart,
        .fi-wi-insights-chart * {
            font-family: inherit;
        }
        .fi-wi-insights-chart .fi-wi-chart-text-color {
            color: rgb(51 65 85 / 0.84) !important;
        }
        .dark .fi-wi-insights-chart .fi-wi-chart-text-color {
            color: rgb(226 232 240 / 0.88) !important;
        }
        .fi-wi-insights-chart .fi-wi-chart-grid-color {
            color: rgb(15 23 42 / 0.08) !important;
        }
        .dark .fi-wi-insights-chart .fi-wi-chart-grid-color {
            color: rgb(255 255 255 / 0.09) !important;
        }
        .fi-wi-insights-chart .fi-wi-chart-tooltip-bg-color {
            color: rgb(15 23 42 / 0.94) !important;
        }
        .dark .fi-wi-insights-chart .fi-wi-chart-tooltip-bg-color {
            color: rgb(20 26 23 / 0.96) !important;
        }
        .fi-wi-insights-chart .fi-wi-chart-tooltip-text-color {
            color: rgb(248 250 252) !important;
        }
        .fi-wi-insights-chart .fi-wi-chart-tooltip-border-color {
            color: rgb(255 255 255 / 0.14) !important;
        }
        .fi-insights-chart-empty {
            padding: 2.25rem 1rem;
            text-align: center;
            font-size: 0.875rem;
            opacity: 0.65;
        }
        .fi-insights-chart-stage {
            position: relative;
            width: 100%;
            min-width: 0;
        }
        .fi-insights-chart-canvas-wrap {
            width: 100%;
            min-width: 0;
        }
        .fi-insights-donut-center {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            text-align: center;
            pointer-events: none;
            max-width: 52%;
        }
        .fi-insights-donut-total {
            font-size: 1.65rem;
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: -0.025em;
            font-variant-numeric: tabular-nums;
        }
        .fi-insights-donut-sub {
            margin-top: 0.2rem;
            font-size: 0.72rem;
            font-weight: 600;
            opacity: 0.62;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .fi-insights-chart-legend {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 0.45rem 1rem;
            margin-top: 1rem;
            padding-top: 0.85rem;
            border-top: 1px solid color-mix(in srgb, currentColor 10%, transparent);
        }
        .fi-insights-legend-item {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            font-size: 0.78rem;
            line-height: 1.3;
            max-width: 15rem;
        }
        .fi-insights-legend-dot {
            width: 0.6rem;
            height: 0.6rem;
            border-radius: 9999px;
            flex-shrink: 0;
        }
        .fi-insights-legend-label {
            font-weight: 600;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .fi-insights-legend-meta {
            opacity: 0.65;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .fi-insights-chart-footer {
            margin-top: 0.85rem;
            padding-top: 0.7rem;
            border-top: 1px solid color-mix(in srgb, currentColor 10%, transparent);
            font-size: 0.78rem;
            opacity: 0.72;
        }
    </style>
</x-filament-widgets::widget>
