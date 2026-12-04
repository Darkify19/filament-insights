@props([
    'variant' => 'stat',
    'chart' => 'bar',
    'height' => null,
    'heroVariant' => 'banner',
])

@php
    $isRoundChart = $variant === 'chart' && in_array($chart, ['doughnut', 'pie'], true);
    $isHorizontalChart = $variant === 'chart' && $chart === 'horizontal_bar';
    $isDistribution = $variant === 'breakdown' && $chart === 'distribution';
    $heightClass = in_array($height, ['compact', 'tall'], true) ? 'fi-insights-skeleton--'.$height : '';
@endphp

<div
    class="fi-insights-skeleton fi-insights-skeleton--{{ $variant }} {{ $heightClass }}"
    role="status"
    aria-label="Loading widget"
    aria-busy="true"
>
    <div class="fi-insights-skeleton-card">
        @if ($variant === 'stat')
            <div class="fi-insights-skel-stack" style="gap: 0.65rem">
                <span class="fi-insights-skel-bar" style="width: 54%; height: 0.78rem"></span>
                <span class="fi-insights-skel-bar" style="width: 34%; height: 1.95rem; border-radius: 0.45rem"></span>
                <span class="fi-insights-skel-bar" style="width: 62%; height: 0.72rem"></span>
            </div>
        @elseif ($variant === 'hero')
            <div class="fi-insights-skel-stack" style="gap: 0.75rem">
                <span class="fi-insights-skel-bar" style="width: 7.5rem; height: 1.25rem; border-radius: 9999px"></span>
                <span class="fi-insights-skel-bar" style="width: 58%; height: 2rem; border-radius: 0.5rem"></span>
                <span class="fi-insights-skel-bar" style="width: 78%; height: 0.85rem"></span>
                @if ($heroVariant !== 'header')
                    <div class="fi-insights-skel-row" style="gap: 0.75rem; margin-top: 0.4rem">
                        <span class="fi-insights-skel-bar" style="width: 8.5rem; height: 3.1rem; border-radius: 0.75rem"></span>
                        <span class="fi-insights-skel-bar" style="width: 8.5rem; height: 3.1rem; border-radius: 0.75rem"></span>
                        <span class="fi-insights-skel-bar" style="width: 8.5rem; height: 3.1rem; border-radius: 0.75rem"></span>
                    </div>
                @endif
            </div>
        @elseif ($variant === 'table')
            <div class="fi-insights-skel-stack" style="gap: 0.9rem">
                <div class="fi-insights-skel-between">
                    <div class="fi-insights-skel-stack" style="gap: 0.4rem; flex: 1">
                        <span class="fi-insights-skel-bar" style="width: 34%; height: 0.95rem"></span>
                        <span class="fi-insights-skel-bar" style="width: 22%; height: 0.72rem"></span>
                    </div>
                    <span class="fi-insights-skel-bar" style="width: 11rem; height: 2rem; border-radius: 0.55rem"></span>
                </div>

                <div class="fi-insights-skel-table">
                    <div class="fi-insights-skel-tr fi-insights-skel-tr--head">
                        <span class="fi-insights-skel-bar" style="width: 28%; height: 0.65rem"></span>
                        <span class="fi-insights-skel-bar" style="width: 20%; height: 0.65rem"></span>
                        <span class="fi-insights-skel-bar" style="width: 18%; height: 0.65rem"></span>
                        <span class="fi-insights-skel-bar" style="width: 14%; height: 0.65rem"></span>
                    </div>
                    @foreach ([74, 62, 82, 56, 68] as $w)
                        <div class="fi-insights-skel-tr">
                            <span class="fi-insights-skel-bar" style="width: {{ round($w * 0.42) }}%; height: 0.78rem"></span>
                            <span class="fi-insights-skel-bar" style="width: {{ round($w * 0.28) }}%; height: 0.78rem"></span>
                            <span class="fi-insights-skel-bar" style="width: {{ round($w * 0.22) }}%; height: 0.78rem"></span>
                            <span class="fi-insights-skel-bar" style="width: 12%; height: 0.78rem"></span>
                        </div>
                    @endforeach
                </div>
            </div>
        @elseif ($variant === 'breakdown')
            <div class="fi-insights-skel-stack" style="gap: 0.95rem">
                <div class="fi-insights-skel-stack" style="gap: 0.38rem">
                    <span class="fi-insights-skel-bar" style="width: 44%; height: 0.95rem"></span>
                    <span class="fi-insights-skel-bar" style="width: 24%; height: 0.72rem"></span>
                </div>

                @if ($isDistribution)
                    <div class="fi-insights-skel-stack" style="gap: 0.85rem">
                        @foreach ([88, 66, 52, 38, 24] as $pct)
                            <div class="fi-insights-skel-stack" style="gap: 0.38rem">
                                <div class="fi-insights-skel-between">
                                    <span class="fi-insights-skel-bar" style="width: {{ min($pct, 52) }}%; height: 0.72rem"></span>
                                    <span class="fi-insights-skel-bar" style="width: 16%; height: 0.72rem"></span>
                                </div>
                                <span class="fi-insights-skel-bar" style="width: {{ $pct }}%; height: 0.5rem; border-radius: 9999px"></span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="fi-insights-skel-mini-grid">
                        @for ($i = 0; $i < 4; $i++)
                            <div class="fi-insights-skel-mini-card">
                                <span class="fi-insights-skel-bar" style="width: 68%; height: 0.72rem"></span>
                                <span class="fi-insights-skel-bar" style="width: 38%; height: 1.45rem; border-radius: 0.4rem"></span>
                                <span class="fi-insights-skel-bar" style="width: 48%; height: 0.65rem"></span>
                            </div>
                        @endfor
                    </div>
                @endif
            </div>
        @else
            <div class="fi-insights-skel-stack" style="gap: 0.95rem">
                <div class="fi-insights-skel-stack" style="gap: 0.38rem">
                    <span class="fi-insights-skel-bar" style="width: 46%; height: 0.95rem"></span>
                    <span class="fi-insights-skel-bar" style="width: 24%; height: 0.72rem"></span>
                </div>

                @if ($isRoundChart)
                    <div class="fi-insights-skel-donut-wrap">
                        <span class="fi-insights-skel-donut" aria-hidden="true"></span>
                        <div class="fi-insights-skel-row" style="justify-content: center; gap: 0.75rem; flex-wrap: wrap">
                            <span class="fi-insights-skel-bar" style="width: 4.75rem; height: 0.72rem"></span>
                            <span class="fi-insights-skel-bar" style="width: 5.5rem; height: 0.72rem"></span>
                            <span class="fi-insights-skel-bar" style="width: 4.25rem; height: 0.72rem"></span>
                        </div>
                    </div>
                @elseif ($isHorizontalChart)
                    <div class="fi-insights-skel-stack fi-insights-skel-chart-area" style="gap: 0.75rem; justify-content: center">
                        @foreach ([92, 74, 58, 44, 30] as $pct)
                            <div class="fi-insights-skel-row" style="gap: 0.65rem; align-items: center">
                                <span class="fi-insights-skel-bar" style="width: 24%; height: 0.75rem; flex-shrink: 0"></span>
                                <span class="fi-insights-skel-bar" style="width: {{ round($pct * 0.72) }}%; height: 1.05rem; border-radius: 0.35rem"></span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="fi-insights-skel-bars fi-insights-skel-chart-area">
                        @foreach ([38, 66, 52, 86, 60, 74, 46] as $pct)
                            <span class="fi-insights-skel-bar fi-insights-skel-col" style="height: {{ $pct }}%"></span>
                        @endforeach
                    </div>
                @endif

                <span class="fi-insights-skel-bar" style="width: 54%; height: 0.72rem"></span>
            </div>
        @endif
    </div>
</div>
