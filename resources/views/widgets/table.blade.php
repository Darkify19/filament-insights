<x-filament-widgets::widget class="fi-wi-insights-table">
    <x-filament::section
        :heading="$heading"
        :description="$description"
    >
        @if (($mode ?? 'records') === 'summary')
            @if (blank($rows))
                <div class="fi-insights-table-empty">
                    No matching records
                </div>
            @else
                <div
                    class="fi-insights-table-scroll"
                    style="--fi-insights-table-accent: {{ $accent }}"
                    wire:loading.class="is-loading"
                    wire:target="search,clearSearch,sortBy"
                >
                    <table class="fi-insights-table">
                        <thead>
                            <tr>
                                @if ($showRank)
                                    <th scope="col" class="fi-insights-col-rank">#</th>
                                @endif
                                <th scope="col">{{ $groupHeader }}</th>
                                <th scope="col" class="is-right">{{ $valueHeader }}</th>
                                @if ($showShare)
                                    <th scope="col" class="fi-insights-col-share is-right">Share</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    @if ($showRank)
                                        <td class="fi-insights-col-rank">{{ $row['rank'] }}</td>
                                    @endif
                                    <td class="fi-insights-cell fi-insights-cell--text" title="{{ $row['label'] }}">{{ $row['label'] }}</td>
                                    <td class="fi-insights-cell fi-insights-cell--number is-right">{{ $row['formatted'] }}</td>
                                    @if ($showShare)
                                        <td class="fi-insights-col-share is-right">
                                            <div class="fi-insights-share-wrap">
                                                <span class="fi-insights-share-track" aria-hidden="true">
                                                    <span
                                                        class="fi-insights-share-fill"
                                                        style="width: {{ min(max((float) ($row['share'] ?? 0), 0), 100) }}%"
                                                    ></span>
                                                </span>
                                                <span class="fi-insights-share-pct">{{ number_format((float) ($row['share'] ?? 0), 1) }}%</span>
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                        @if ($showTotal)
                            <tfoot>
                                <tr>
                                    @if ($showRank)
                                        <td class="fi-insights-col-rank"></td>
                                    @endif
                                    <td>Total</td>
                                    <td class="fi-insights-cell fi-insights-cell--number is-right">{{ $totalFormatted }}</td>
                                    @if ($showShare)
                                        <td class="fi-insights-col-share fi-insights-total-pct is-right">100%</td>
                                    @endif
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            @endif
        @else
            @if ($searchable)
                <div class="fi-insights-table-toolbar">
                    <div class="fi-insights-table-search">
                        <x-filament::icon icon="heroicon-m-magnifying-glass" class="fi-insights-table-search-icon" />
                        <input
                            type="text"
                            wire:model.live.debounce.300ms="search"
                            placeholder="Search records..."
                            class="fi-insights-table-search-input"
                            aria-label="Search {{ $heading ?: 'table' }}"
                        />
                        @if (filled($search))
                            <button
                                type="button"
                                wire:click="clearSearch"
                                class="fi-insights-table-search-clear"
                                title="Clear search"
                                aria-label="Clear search"
                            >
                                <x-filament::icon icon="heroicon-m-x-mark" style="width: 0.9rem; height: 0.9rem" />
                            </button>
                        @endif
                    </div>
                </div>
            @endif

            @if (blank($rows))
                <div class="fi-insights-table-empty">
                    @if (filled($search))
                        No records matching "{{ $search }}"
                    @else
                        No matching records
                    @endif
                </div>
            @else
                <div
                    class="fi-insights-table-scroll"
                    style="--fi-insights-table-accent: {{ $accent }}"
                    wire:loading.class="is-loading"
                    wire:target="search,clearSearch,sortBy"
                >
                    <table class="fi-insights-table">
                        <thead>
                            <tr>
                                @foreach ($columns as $col)
                                    @php
                                        $isSorted = $sortColumn === $col['key'];
                                        $isRight = $col['align'] === 'right';
                                    @endphp
                                    <th scope="col" class="{{ $isRight ? 'is-right' : '' }}">
                                        <button
                                            type="button"
                                            wire:click="sortBy({{ \Illuminate\Support\Js::from($col['key']) }})"
                                            class="fi-insights-sort-btn {{ $isSorted ? 'is-active' : '' }} {{ $isRight ? 'is-right' : '' }}"
                                            title="Sort by {{ $col['label'] }}"
                                        >
                                            <span>{{ $col['label'] }}</span>
                                            <span class="fi-insights-sort-indicator" aria-hidden="true">
                                                @if ($isSorted)
                                                    {{ $sortDirection === 'asc' ? '↑' : '↓' }}
                                                @else
                                                    ↕
                                                @endif
                                            </span>
                                        </button>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    @foreach ($columns as $col)
                                        @php
                                            $cell = $row[$col['key']] ?? ['text' => '—', 'kind' => 'empty', 'bool' => null];
                                        @endphp
                                        <td
                                            class="fi-insights-cell fi-insights-cell--{{ $cell['kind'] }} {{ $col['align'] === 'right' ? 'is-right' : '' }}"
                                            @if ($cell['kind'] === 'text') title="{{ $cell['text'] }}" @endif
                                        >
                                            @if ($cell['kind'] === 'boolean')
                                                <span class="fi-insights-bool-pill {{ $cell['bool'] ? 'is-yes' : 'is-no' }}">
                                                    {{ $cell['text'] }}
                                                </span>
                                            @else
                                                {{ $cell['text'] }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </x-filament::section>

    <style>
        .fi-wi-insights-table,
        .fi-wi-insights-table * {
            font-family: inherit;
        }
        .fi-wi-insights-table .fi-section-content {
            padding: 0 !important;
        }
        .fi-insights-table-toolbar {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            padding: 0.6rem 1.1rem;
            border-bottom: 1px solid color-mix(in srgb, currentColor 10%, transparent);
        }
        .fi-insights-table-search {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
            max-width: 16rem;
        }
        .fi-insights-table-search-icon {
            position: absolute;
            left: 0.65rem;
            width: 0.95rem;
            height: 0.95rem;
            opacity: 0.5;
            pointer-events: none;
        }
        .fi-insights-table-search-input {
            width: 100%;
            padding: 0.38rem 1.85rem 0.38rem 2rem;
            font-size: 0.82rem;
            line-height: 1.3;
            border-radius: 0.5rem;
            border: 1px solid color-mix(in srgb, currentColor 18%, transparent);
            background: color-mix(in srgb, currentColor 3%, transparent);
            color: inherit;
            outline: none;
            transition: border-color 150ms ease, box-shadow 150ms ease;
        }
        .fi-insights-table-search-input:focus {
            border-color: var(--fi-insights-table-accent, #3b82f6);
            box-shadow: 0 0 0 2px color-mix(in srgb, var(--fi-insights-table-accent, #3b82f6) 22%, transparent);
        }
        .fi-insights-table-search-clear {
            position: absolute;
            right: 0.4rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.15rem;
            border: 0;
            border-radius: 0.3rem;
            background: transparent;
            color: inherit;
            opacity: 0.55;
            cursor: pointer;
        }
        .fi-insights-table-search-clear:hover {
            opacity: 1;
        }
        .fi-insights-table-empty {
            padding: 2rem 1.25rem;
            text-align: center;
            font-size: 0.875rem;
            opacity: 0.65;
        }
        .fi-insights-table-scroll {
            max-height: 360px;
            overflow-y: auto;
            overflow-x: auto;
            border: 0;
        }
        .fi-insights-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.84rem;
            line-height: 1.4;
        }
        .fi-insights-table thead th {
            position: sticky;
            top: 0;
            z-index: 1;
            padding: 0.55rem 1.1rem;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            text-align: left;
            background: var(--fi-insights-table-head-bg, Canvas);
            color: inherit;
            border-bottom: 1px solid color-mix(in srgb, currentColor 12%, transparent);
            white-space: nowrap;
        }
        .dark .fi-insights-table thead th {
            background: var(--fi-insights-table-head-bg, var(--gray-900, #18181b));
            border-bottom-color: rgb(255 255 255 / 0.10);
            color: inherit;
        }
        .fi-insights-table thead th.is-right,
        .fi-insights-table tbody td.is-right,
        .fi-insights-table tfoot td.is-right {
            text-align: right;
        }
        .fi-insights-sort-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0;
            border: 0;
            background: transparent;
            color: inherit;
            font: inherit;
            letter-spacing: inherit;
            text-transform: inherit;
            cursor: pointer;
        }
        .fi-insights-sort-btn.is-right {
            flex-direction: row-reverse;
        }
        .fi-insights-sort-indicator {
            font-size: 0.72rem;
            opacity: 0.35;
            transition: opacity 140ms ease;
        }
        .fi-insights-sort-btn:hover .fi-insights-sort-indicator,
        .fi-insights-sort-btn.is-active .fi-insights-sort-indicator {
            opacity: 0.95;
            color: var(--fi-insights-table-accent, currentColor);
        }
        .fi-insights-table tbody td {
            padding: 0.62rem 1.1rem;
            border-bottom: 1px solid color-mix(in srgb, currentColor 8%, transparent);
        }
        .fi-insights-table tbody tr:last-child td {
            border-bottom: 0;
        }
        .fi-insights-table tbody tr:hover td {
            background: color-mix(in srgb, currentColor 4%, transparent);
        }
        .fi-insights-table tfoot td {
            padding: 0.65rem 1.1rem;
            font-weight: 700;
            border-top: 1px solid color-mix(in srgb, currentColor 16%, transparent);
            background: color-mix(in srgb, currentColor 4%, transparent);
        }
        .fi-insights-col-rank {
            width: 2.25rem;
            opacity: 0.55;
            font-variant-numeric: tabular-nums;
            text-align: left;
        }
        .fi-insights-col-share {
            width: 8.5rem;
            white-space: nowrap;
        }
        .fi-insights-share-wrap {
            display: inline-flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0.5rem;
            width: 100%;
        }
        .fi-insights-share-track {
            flex: 1 1 3.5rem;
            height: 0.375rem;
            border-radius: 9999px;
            background: color-mix(in srgb, currentColor 12%, transparent);
            overflow: hidden;
        }
        .fi-insights-share-fill {
            display: block;
            height: 100%;
            border-radius: 9999px;
            background: var(--fi-insights-table-accent, #3b82f6);
        }
        .fi-insights-share-pct,
        .fi-insights-total-pct {
            min-width: 2.85rem;
            font-size: 0.78rem;
            opacity: 0.75;
            font-variant-numeric: tabular-nums;
            text-align: right;
        }
        .fi-insights-cell--text {
            max-width: 18rem;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .fi-insights-cell--number {
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .fi-insights-cell--date {
            white-space: nowrap;
            opacity: 0.85;
            font-variant-numeric: tabular-nums;
        }
        .fi-insights-cell--empty {
            opacity: 0.4;
        }
        .fi-insights-bool-pill {
            display: inline-flex;
            align-items: center;
            padding: 0.1rem 0.5rem;
            border-radius: 9999px;
            font-size: 0.72rem;
            font-weight: 600;
        }
        .fi-insights-bool-pill.is-yes {
            background: rgb(16 185 129 / 0.14);
            color: #059669;
        }
        .dark .fi-insights-bool-pill.is-yes {
            color: #34d399;
        }
        .fi-insights-bool-pill.is-no {
            background: color-mix(in srgb, currentColor 10%, transparent);
            opacity: 0.72;
        }
        .fi-insights-table-scroll {
            transition: opacity 150ms ease;
        }
        .fi-insights-table-scroll.is-loading {
            opacity: 0.45;
            pointer-events: none;
        }
    </style>
</x-filament-widgets::widget>
