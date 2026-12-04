<x-filament-panels::page>
    @php
        $visibleTabs = $this->visibleDashboardTabs();
        $activeTabId = $this->resolveActiveTabId();
        $activeTabMeta = $this->activeDashboardTab();
        $tabSurface = $this->dashboardTabSurface();
        $hasExplicitTabs = $this->hasExplicitTabs();
        $showDateFilter = (bool) ($activeTabMeta['show_date_filter'] ?? false);
        $activePeriodKey = $showDateFilter ? $this->resolveActivePeriod() : '';
        $globalPeriods = \CarlJanzell\FilamentInsights\Pages\InsightsPage::GLOBAL_PERIODS;
        $widgets = $this->getDashboardMounts();
        $canManage = \CarlJanzell\FilamentInsights\FilamentInsightsPlugin::get()->isManageable();
        $lazyWidgets = \CarlJanzell\FilamentInsights\FilamentInsightsPlugin::get()->isLazyWidgets();
        $arrangeable = $canManage && ! $this->previewing;
        $showTabsBar = count($visibleTabs) > 1 || $arrangeable;
        $spans = \CarlJanzell\FilamentInsights\Pages\InsightsPage::SPANS;
        $spanOrder = array_keys($spans);

        // Precompute initial widget counts per section for server-rendered manager badges.
        $sectionCounts = [];
        $activeSectionKey = null;
        foreach ($widgets as $item) {
            if (($item['type'] ?? null) === 'section') {
                $activeSectionKey = $item['key'];
                $sectionCounts[$activeSectionKey] = 0;
            } elseif ($activeSectionKey !== null) {
                $sectionCounts[$activeSectionKey]++;
            }
        }
    @endphp

    @if ($showTabsBar)
        <div class="fi-insights-tabs-header">
            <div
                class="fi-insights-tabs-bar"
                data-surface="{{ $tabSurface }}"
                role="tablist"
                aria-label="Dashboard tabs"
            >
                <div class="fi-insights-tabs-list">
                    @foreach ($visibleTabs as $tab)
                        @php
                            $isTabActive = $tab['id'] === $activeTabId;
                        @endphp
                        <div
                            class="fi-insights-tab-pill {{ $isTabActive ? 'is-active' : '' }}"
                            wire:key="tab-pill-{{ $tab['id'] }}"
                        >
                            <button
                                type="button"
                                role="tab"
                                class="fi-insights-tab-btn"
                                aria-selected="{{ $isTabActive ? 'true' : 'false' }}"
                                wire:click="selectTab({{ \Illuminate\Support\Js::from($tab['id']) }})"
                            >
                                @if (filled($tab['icon'] ?? null))
                                    <x-filament::icon :icon="$tab['icon']" class="fi-insights-tab-icon" />
                                @endif
                                <span class="fi-insights-tab-label">{{ $tab['label'] }}</span>
                                @if ($arrangeable)
                                    <span class="fi-insights-tab-count" title="{{ $tab['widget_count'] }} {{ $tab['widget_count'] === 1 ? 'widget' : 'widgets' }}">
                                        {{ $tab['widget_count'] }}
                                    </span>
                                @endif
                            </button>

                            @if ($arrangeable && $isTabActive)
                                <div class="fi-insights-tab-actions" aria-label="Tab actions">
                                    <button
                                        type="button"
                                        class="fi-insights-tab-action-btn"
                                        title="Edit tab"
                                        aria-label="Edit {{ $tab['label'] }} tab"
                                        wire:click="mountAction('editTab', {{ \Illuminate\Support\Js::from(['tab_id' => $tab['id']]) }})"
                                    >
                                        <x-filament::icon icon="heroicon-o-pencil-square" style="width: 0.85rem; height: 0.85rem" />
                                    </button>

                                    @if (($tab['widget_count'] ?? 0) > 0)
                                        <button
                                            type="button"
                                            class="fi-insights-tab-action-btn"
                                            title="Save tab as reusable template"
                                            aria-label="Save {{ $tab['label'] }} tab as template"
                                            wire:click="mountAction('saveTabAsTemplate', {{ \Illuminate\Support\Js::from(['tab_id' => $tab['id']]) }})"
                                        >
                                            <x-filament::icon icon="heroicon-o-bookmark-square" style="width: 0.85rem; height: 0.85rem" />
                                        </button>
                                    @endif

                                    <button
                                        type="button"
                                        class="fi-insights-tab-action-btn"
                                        title="Duplicate tab"
                                        aria-label="Duplicate {{ $tab['label'] }} tab"
                                        wire:click="duplicateTab({{ \Illuminate\Support\Js::from($tab['id']) }})"
                                    >
                                        <x-filament::icon icon="heroicon-o-document-duplicate" style="width: 0.85rem; height: 0.85rem" />
                                    </button>

                                    @if (count($visibleTabs) > 1)
                                        <button
                                            type="button"
                                            class="fi-insights-tab-action-btn fi-insights-tool-danger"
                                            title="Delete tab"
                                            aria-label="Delete {{ $tab['label'] }} tab"
                                            wire:click="mountAction('deleteTab', {{ \Illuminate\Support\Js::from(['tab_id' => $tab['id']]) }})"
                                        >
                                            <x-filament::icon icon="heroicon-o-trash" style="width: 0.85rem; height: 0.85rem" />
                                        </button>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if ($arrangeable)
                    <button
                        type="button"
                        class="fi-insights-tab-add"
                        wire:click="mountAction('addTab')"
                        title="Create a new tab (blank or from a template)"
                    >
                        <x-filament::icon icon="heroicon-o-plus" style="width: 0.9rem; height: 0.9rem" />
                        <span>New tab</span>
                    </button>
                @endif
            </div>

            @if (filled($activeTabMeta['description'] ?? null))
                <p class="fi-insights-tab-subtitle">{{ $activeTabMeta['description'] }}</p>
            @endif
        </div>
    @endif

    @if ($showDateFilter)
        <div class="fi-insights-period-bar" role="group" aria-label="Date range filter">
            <span class="fi-insights-period-label">
                <x-filament::icon icon="heroicon-o-calendar-days" style="width: 0.9rem; height: 0.9rem" />
                <span>Period</span>
            </span>
            <div class="fi-insights-period-pills">
                @foreach ($globalPeriods as $periodVal => $periodLabel)
                    <button
                        type="button"
                        class="fi-insights-period-btn {{ $activePeriodKey === (string) $periodVal ? 'is-active' : '' }}"
                        wire:click="selectPeriod({{ \Illuminate\Support\Js::from((string) $periodVal) }})"
                    >
                        {{ $periodLabel }}
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    <div
        class="fi-insights-skeleton-board"
        wire:loading.block
        wire:target="selectTab,selectPeriod"
        aria-live="polite"
        aria-busy="true"
    >
        <div class="fi-insights-grid-shell">
            <div class="fi-insights-grid">
                @for ($s = 0; $s < 4; $s++)
                    <div class="fi-insights-card" style="--fi-insights-span: 3">
                        <div class="fi-insights-card-body">
                            @include('filament-insights::components.skeleton', ['variant' => 'stat'])
                        </div>
                    </div>
                @endfor
                <div class="fi-insights-card" style="--fi-insights-span: 6">
                    <div class="fi-insights-card-body">
                        @include('filament-insights::components.skeleton', ['variant' => 'chart', 'chart' => 'bar'])
                    </div>
                </div>
                <div class="fi-insights-card" style="--fi-insights-span: 6">
                    <div class="fi-insights-card-body">
                        @include('filament-insights::components.skeleton', ['variant' => 'chart', 'chart' => 'doughnut'])
                    </div>
                </div>
                <div class="fi-insights-card" style="--fi-insights-span: 12">
                    <div class="fi-insights-card-body">
                        @include('filament-insights::components.skeleton', ['variant' => 'table'])
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div
        class="fi-insights-tab-panel"
        wire:key="insights-tab-{{ $activeTabId }}"
        wire:loading.remove
        wire:target="selectTab,selectPeriod"
        role="tabpanel"
        aria-label="{{ $activeTabMeta['label'] }}"
    >
    @if (blank($widgets))
        <x-filament::section>
            <div style="padding: 2.5rem 1rem; text-align: center">
                <x-filament::icon
                    icon="heroicon-o-presentation-chart-line"
                    style="width: 2.75rem; height: 2.75rem; margin: 0 auto 0.85rem; opacity: 0.55"
                />
                <p style="font-weight: 600; font-size: 1.05rem">
                    {{ (count($visibleTabs) > 1 || $hasExplicitTabs)
                        ? 'No widgets in "'.$activeTabMeta['label'].'" yet'
                        : 'No widgets yet' }}
                </p>
                <p style="margin-top: 0.35rem; font-size: 0.875rem; opacity: 0.72; max-width: 28rem; margin-inline: auto">
                    {{ $arrangeable
                        ? 'Build your dashboard with sections, KPI counters, charts, summary tables, or custom widgets.'
                        : 'Nothing has been added to this dashboard yet.' }}
                </p>
                @if ($arrangeable)
                    <div style="margin-top: 1.25rem; display: inline-flex; flex-wrap: wrap; justify-content: center; gap: 0.6rem">
                        <x-filament::button
                            icon="heroicon-o-rectangle-stack"
                            wire:click="mountAction('useTemplate')"
                        >
                            Use a template
                        </x-filament::button>
                        <x-filament::button
                            icon="heroicon-o-plus"
                            color="gray"
                            wire:click="mountAction('addWidget')"
                        >
                            Add your first widget
                        </x-filament::button>
                        <x-filament::button
                            icon="heroicon-o-rectangle-group"
                            color="gray"
                            wire:click="mountAction('addSection')"
                        >
                            Add section
                        </x-filament::button>
                    </div>
                @endif
            </div>
        </x-filament::section>
    @else
        @php
            // Attribute bags, not @if inside the tags: Livewire 3 injects a morph marker at every
            // @if, and one inside a tag's attribute list closes that tag early.
            // Keep x-sortable mounted on the single flat grid for managers so toggling Preview
            // and dragging across sections never remounts charts or breaks Livewire morphing.
            $gridArrangement = new \Illuminate\View\ComponentAttributeBag($canManage ? [
                'role' => 'list',
                'x-sortable' => '',
                'x-on:start.stop' => 'onDragStart($event)',
                'x-on:keydown' => 'nudge($event)',
            ] : []);
        @endphp

        {{--
            Single flat CSS grid with container queries: responds to the actual dashboard pane width
            (even when Filament's sidebar is open), never relies on host Tailwind compilation, and
            keeps every Livewire widget inside one parent container so dragging widgets into, out of,
            and between sections always stays in sync with Livewire morphing and Preview mode.
        --}}
        <div class="fi-insights-wrap">
            <div
                class="fi-insights-grid fi-insights-pending"
                x-ref="grid"
                wire:ignore.self
                data-anime-src="{{ \Filament\Support\Facades\FilamentAsset::getScriptSrc('anime', \CarlJanzell\FilamentInsights\InsightsServiceProvider::PACKAGE) }}"
                data-motion-src="{{ \Filament\Support\Facades\FilamentAsset::getScriptSrc('motion', \CarlJanzell\FilamentInsights\InsightsServiceProvider::PACKAGE) }}"
                x-data="{
                    collapsed: {},
                    counts: @js($sectionCounts),
                    init() {
                        const grid = this.$refs.grid
                        const started = performance.now()

                        this.seedCollapsed()
                        this.syncSections()

                        grid._destroyed = false
                        grid._gridObserver = new MutationObserver(() => {
                            if (grid._draggingSection) return
                            this.seedCollapsed()
                            this.syncSections()
                        })
                        grid._gridObserver.observe(grid, { childList: true })

                        window.filamentInsightsMotion ??= matchMedia('(prefers-reduced-motion: reduce)').matches
                            ? Promise.resolve(null)
                            : Promise.all([import(grid.dataset.animeSrc), import(grid.dataset.motionSrc)])
                                .then(([anime, motion]) => motion.default(anime), () => null)

                        // Too late for an entrance once the CSS fallback may already have shown the widgets.
                        window.filamentInsightsMotion.then((motion) => {
                            if (grid._destroyed) return
                            if (motion) {
                                grid._motionCleanup = motion.watch(grid, performance.now() - started < 1200)
                            } else {
                                grid.classList.remove('fi-insights-pending')
                            }
                        })

                        if (! grid.hasAttribute('x-sortable')) return

                        this.$nextTick(() => {
                            if (grid._destroyed || ! grid.sortable) return
                            const filamentOnEnd = grid.sortable.option('onEnd')

                            Object.entries({
                                delay: 350,
                                delayOnTouchOnly: true,
                                touchStartThreshold: 8,
                                filter: 'input, textarea, select, [contenteditable], .fi-insights-toolbar-actions, .fi-insights-toolbar-actions *, .fi-insights-section-toggle, .fi-insights-section-toggle *',
                                preventOnFilter: false,
                                animation: matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 250,
                                onMove: (evt) => {
                                    if (evt.dragged?.dataset?.widgetType !== 'section') return true

                                    const related = evt.related
                                    if (! related) return false

                                    const draggedIsAfter = Boolean(
                                        related.compareDocumentPosition(evt.dragged) & Node.DOCUMENT_POSITION_FOLLOWING
                                    )

                                    if (draggedIsAfter) {
                                        // Dragging UP: only snap strictly BEFORE another section header (never between a section and its children).
                                        return related.dataset.widgetType === 'section' ? -1 : false
                                    }

                                    // Dragging DOWN: ignore own children, and only snap AFTER an empty section or the last child of another section.
                                    const ownChildren = grid._sectionSnapshot?.map?.get(evt.dragged) ?? []
                                    if (ownChildren.includes(related)) return false

                                    let next = related.nextElementSibling
                                    while (next && next.hasAttribute('data-section-end')) {
                                        next = next.nextElementSibling
                                    }
                                    const isEndOfSection = ! next || next.dataset.widgetType === 'section'

                                    return isEndOfSection ? 1 : false
                                },
                                // Run after Filament's own onEnd (SortableJS dispatches the DOM 'end' event BEFORE options.onEnd).
                                onEnd: (evt) => {
                                    if (evt.item?.dataset?.widgetType !== 'section') {
                                        filamentOnEnd?.call(grid.sortable, evt)
                                    }

                                    this.onDragEnd(evt)
                                },
                            }).forEach(([option, value]) => grid.sortable.option(option, value))
                        })
                    },
                    destroy() {
                        const grid = this.$refs.grid
                        if (! grid) return
                        grid._destroyed = true
                        grid._gridObserver?.disconnect()
                        grid._gridObserver = null
                        if (typeof grid._motionCleanup === 'function') {
                            grid._motionCleanup()
                            grid._motionCleanup = null
                        }
                    },
                    seedCollapsed() {
                        ;[...this.$refs.grid.children].forEach((el) => {
                            if (el.dataset.widgetType !== 'section') return
                            const key = el.dataset.sectionKey
                            if (key && ! (key in this.collapsed)) {
                                this.collapsed[key] = el.dataset.defaultCollapsed === 'true'
                            }
                        })
                    },
                    toggleSection(key) {
                        this.collapsed[key] = ! this.collapsed[key]
                        this.syncSections()
                    },
                    syncSections() {
                        let current = null
                        let hidden = false
                        const nextCounts = {}
                        const lastElBySection = new Map()
                        const endMarkers = new Map()

                        ;[...this.$refs.grid.children].forEach((el) => {
                            if (el.hasAttribute('data-section-end')) {
                                endMarkers.set(el.dataset.sectionEnd, el)
                                return
                            }

                            if (el.dataset.widgetType === 'section') {
                                current = el.dataset.sectionKey
                                nextCounts[current] = 0
                                lastElBySection.set(current, el)
                                hidden = Boolean(this.collapsed[current])
                                el.classList.remove('fi-insights-section-hidden')
                                return
                            }

                            if (current !== null) {
                                nextCounts[current] = (nextCounts[current] ?? 0) + 1
                                lastElBySection.set(current, el)
                            }

                            el.classList.toggle('fi-insights-section-hidden', hidden)
                        })

                        endMarkers.forEach((endEl, secKey) => {
                            const lastEl = lastElBySection.get(secKey)
                            if (! lastEl) return
                            if (lastEl.nextElementSibling !== endEl) {
                                lastEl.after(endEl)
                            }
                            const isCollapsed = Boolean(this.collapsed[secKey])
                            const hasBottomLine = endEl.dataset.divider === 'bottom' || endEl.dataset.divider === 'both'
                            endEl.classList.toggle('fi-insights-section-hidden', isCollapsed && ! hasBottomLine)
                        })

                        this.counts = nextCounts
                    },
                    onDragStart(event) {
                        const grid = this.$refs.grid
                        const item = event.item
                        // Keep raw DOM nodes off reactive Alpine state so Proxy wrapping never breaks DOM moves.
                        grid._sectionSnapshot = null
                        grid._draggingSection = false

                        if (item?.dataset?.widgetType !== 'section') return

                        grid._draggingSection = true

                        const leading = []
                        const map = new Map()
                        let current = null

                        ;[...grid.children].forEach((el) => {
                            if (el.hasAttribute('data-section-end')) return
                            if (el.dataset.widgetType === 'section') {
                                current = el
                                map.set(el, [])
                            } else if (current === null) {
                                leading.push(el)
                            } else {
                                map.get(current).push(el)
                            }
                        })

                        grid._sectionSnapshot = { leading, map }
                        ;(map.get(item) ?? []).forEach((el) => el.classList.add('fi-insights-section-dragged-own'))
                        grid.classList.add('is-dragging-section')
                    },
                    onDragEnd(event) {
                        const grid = this.$refs.grid
                        const item = event.item
                        const snapshot = grid._sectionSnapshot
                        grid._sectionSnapshot = null
                        grid._draggingSection = false
                        grid.classList.remove('is-dragging-section')
                        ;(snapshot?.map?.get(item) ?? []).forEach((el) => el.classList.remove('fi-insights-section-dragged-own'))

                        if (item?.dataset?.widgetType === 'section' && snapshot) {
                            const order = [...snapshot.leading]

                            ;[...grid.children].forEach((el) => {
                                if (el.dataset.widgetType === 'section') {
                                    order.push(el, ...(snapshot.map.get(el) ?? []))
                                }
                            })

                            // Reapply exact section + children grouping in DOM order without touching already-ordered leading nodes.
                            order.forEach((el, index) => {
                                if (grid.children[index] !== el) {
                                    grid.insertBefore(el, grid.children[index] ?? null)
                                }
                            })

                            this.syncSections()
                            this.save()

                            return
                        }

                        if (event.oldIndex !== event.newIndex) {
                            this.syncSections()
                            this.save()
                        }
                    },
                    nudge(event) {
                        const grid = this.$refs.grid
                        const step = { ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1 }[event.key]
                        const item = event.target

                        if (! event.altKey || ! step || item.parentElement !== grid || ! item.hasAttribute('x-sortable-handle')) return
                        event.preventDefault()

                        let to = step < 0 ? item.previousElementSibling : item.nextElementSibling
                        while (to && to.hasAttribute('data-section-end')) {
                            to = step < 0 ? to.previousElementSibling : to.nextElementSibling
                        }
                        if (! to) return

                        if (! grid?.sortable) return
                        grid.sortable.captureAnimationState()
                        to[step < 0 ? 'before' : 'after'](item)
                        grid.sortable.animateAll()
                        item.focus()
                        this.syncSections()
                        window.filamentInsightsMotion.then((motion) => motion?.land(item))
                        this.save()
                    },
                    save() {
                        const keys = (this.$refs.grid?.sortable?.toArray?.() ?? []).filter(Boolean)
                        if (keys.length > 0) {
                            this.$wire.reorderWidgets(keys)
                        }
                    },
                }"
                {{ $gridArrangement }}
            >
                @php
                    $seenSectionSlugs = [];
                    $openSection = null;
                    $needsSectionFooter = static fn (?array $sec): bool => $sec !== null
                        && (in_array($sec['divider'] ?? null, ['bottom', 'both'], true)
                            || in_array($sec['vpadding'] ?? null, ['spacious', 'xl'], true));
                @endphp
                @foreach ($widgets as $widget)
                    @if (($widget['type'] ?? null) === 'section')
                        @if ($needsSectionFooter($openSection))
                            <div
                                class="fi-insights-section-end"
                                wire:key="section-end-{{ $openSection['key'] }}"
                                data-section-end="{{ $openSection['key'] }}"
                                @if (filled($openSection['color'] ?? null)) data-accent="{{ $openSection['color'] }}" @endif
                                @if (filled($openSection['align'] ?? null)) data-align="{{ $openSection['align'] }}" @endif
                                @if (filled($openSection['divider'] ?? null)) data-divider="{{ $openSection['divider'] }}" @endif
                                @if (filled($openSection['divider_weight'] ?? null)) data-divider-weight="{{ $openSection['divider_weight'] }}" @endif
                                @if (filled($openSection['divider_opacity'] ?? null)) data-divider-opacity="{{ $openSection['divider_opacity'] }}" @endif
                                @if (filled($openSection['vpadding'] ?? null)) data-vpadding="{{ $openSection['vpadding'] }}" @endif
                                aria-hidden="true"
                            ></div>
                        @endif
                        @php
                            $openSection = $widget;
                            $sectionKey = $widget['key'];
                            $itemCount = $sectionCounts[$sectionKey] ?? 0;
                            $sectionSlug = \Illuminate\Support\Str::slug((string) ($widget['label'] ?? ''));
                            $sectionHtmlId = null;
                            if ($sectionSlug !== '') {
                                $seenSectionSlugs[$sectionSlug] = ($seenSectionSlugs[$sectionSlug] ?? 0) + 1;
                                $sectionHtmlId = $seenSectionSlugs[$sectionSlug] === 1
                                    ? 'section-'.$sectionSlug
                                    : 'section-'.$sectionSlug.'-'.$seenSectionSlugs[$sectionSlug];
                            }

                            $sectionAttrs = new \Illuminate\View\ComponentAttributeBag(array_filter([
                                'id' => $sectionHtmlId,
                                'data-widget-type' => 'section',
                                'data-section-key' => $sectionKey,
                                'data-default-collapsed' => ($widget['collapsed'] ?? false) ? 'true' : 'false',
                                'data-accent' => $widget['color'] ?? null,
                                'data-align' => $widget['align'] ?? null,
                                'data-vpadding' => $widget['vpadding'] ?? null,
                                'data-divider' => $widget['divider'] ?? null,
                                'data-divider-weight' => $widget['divider_weight'] ?? null,
                                'data-divider-opacity' => $widget['divider_opacity'] ?? null,
                                ...($arrangeable ? [
                                    'role' => 'listitem',
                                    'tabindex' => '0',
                                    'aria-description' => 'Drag to move section, or hold Alt (Option) and press the arrow keys.',
                                    'x-sortable-item' => $sectionKey,
                                    'x-sortable-handle' => '',
                                ] : []),
                            ], fn (mixed $v): bool => $v !== null));
                        @endphp
                        <div
                            class="fi-insights-section"
                            wire:key="{{ $sectionKey }}"
                            {{ $sectionAttrs }}
                        >
                            <div class="fi-insights-section-inner">
                                <div class="fi-insights-section-main">
                                    @if (filled($widget['icon'] ?? null))
                                        <span class="fi-insights-section-icon" aria-hidden="true">
                                            <x-filament::icon :icon="$widget['icon']" style="width: 1.2rem; height: 1.2rem" />
                                        </span>
                                    @endif

                                    <div class="fi-insights-section-copy">
                                        <div class="fi-insights-section-title-row">
                                            <h2 class="fi-insights-section-title">{{ $widget['label'] }}</h2>

                                            @if ($arrangeable)
                                                <span
                                                    class="fi-insights-section-count"
                                                    x-text="(counts[{{ \Illuminate\Support\Js::from($sectionKey) }}] ?? {{ $itemCount }}) + ((counts[{{ \Illuminate\Support\Js::from($sectionKey) }}] ?? {{ $itemCount }}) === 1 ? ' widget' : ' widgets')"
                                                >
                                                    {{ $itemCount }} {{ $itemCount === 1 ? 'widget' : 'widgets' }}
                                                </span>
                                            @endif
                                        </div>

                                        @if (filled($widget['description'] ?? null))
                                            <p class="fi-insights-section-desc">{{ $widget['description'] }}</p>
                                        @endif
                                    </div>
                                </div>

                                <div class="fi-insights-section-controls">
                                    @if ($widget['collapsible'] ?? false)
                                        <button
                                            type="button"
                                            class="fi-insights-tool-btn fi-insights-section-toggle"
                                            x-on:click.stop="toggleSection({{ \Illuminate\Support\Js::from($sectionKey) }})"
                                            x-bind:aria-expanded="(! collapsed[{{ \Illuminate\Support\Js::from($sectionKey) }}]).toString()"
                                            x-bind:title="collapsed[{{ \Illuminate\Support\Js::from($sectionKey) }}] ? 'Expand section' : 'Collapse section'"
                                            aria-label="Toggle {{ $widget['label'] ?: 'section' }}"
                                        >
                                            <span
                                                class="fi-insights-chevron"
                                                x-bind:class="{ 'is-collapsed': collapsed[{{ \Illuminate\Support\Js::from($sectionKey) }}] }"
                                            >
                                                <x-filament::icon icon="heroicon-o-chevron-down" style="width: 1.05rem; height: 1.05rem" />
                                            </span>
                                        </button>
                                    @endif

                                    @if ($arrangeable)
                                        <div class="fi-insights-section-toolbar" aria-label="Section actions">
                                            <span
                                                class="fi-insights-grip"
                                                title="Drag to move section (or focus and press Alt + Arrow keys)"
                                                aria-hidden="true"
                                            >
                                                <x-filament::icon icon="heroicon-o-bars-2" style="width: 0.9rem; height: 0.9rem; flex-shrink: 0" />
                                            </span>

                                            <div class="fi-insights-toolbar-actions">
                                                <button
                                                    type="button"
                                                    class="fi-insights-tool-btn"
                                                    title="Add widget inside {{ $widget['label'] ?: 'section' }}"
                                                    aria-label="Add widget to {{ $widget['label'] ?: 'section' }}"
                                                    wire:click="mountAction('addWidget', {{ \Illuminate\Support\Js::from(['section_key' => $sectionKey]) }})"
                                                >
                                                    <x-filament::icon icon="heroicon-o-plus" style="width: 0.9rem; height: 0.9rem" />
                                                </button>

                                                <button
                                                    type="button"
                                                    class="fi-insights-tool-btn"
                                                    title="Edit section"
                                                    aria-label="Edit {{ $widget['label'] ?: 'section' }}"
                                                    wire:click="mountAction('editWidget', {{ \Illuminate\Support\Js::from(['key' => $sectionKey]) }})"
                                                >
                                                    <x-filament::icon icon="heroicon-o-pencil-square" style="width: 0.9rem; height: 0.9rem" />
                                                </button>

                                                <button
                                                    type="button"
                                                    class="fi-insights-tool-btn"
                                                    title="Duplicate section"
                                                    aria-label="Duplicate {{ $widget['label'] ?: 'section' }}"
                                                    wire:click="duplicateWidget({{ \Illuminate\Support\Js::from($sectionKey) }})"
                                                >
                                                    <x-filament::icon icon="heroicon-o-document-duplicate" style="width: 0.9rem; height: 0.9rem" />
                                                </button>

                                                <button
                                                    type="button"
                                                    class="fi-insights-tool-btn fi-insights-tool-danger"
                                                    title="Remove section"
                                                    aria-label="Remove {{ $widget['label'] ?: 'section' }}"
                                                    wire:click="mountAction('deleteWidget', {{ \Illuminate\Support\Js::from(['key' => $sectionKey]) }})"
                                                >
                                                    <x-filament::icon icon="heroicon-o-trash" style="width: 0.9rem; height: 0.9rem" />
                                                </button>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            @if ($arrangeable)
                                <div
                                    class="fi-insights-section-empty-hint"
                                    x-show="(counts[{{ \Illuminate\Support\Js::from($sectionKey) }}] ?? {{ $itemCount }}) === 0"
                                    @if ($itemCount > 0) style="display: none" @endif
                                >
                                    No widgets in this section yet — drag a widget below this heading or click <strong>+</strong> to add one.
                                </div>
                            @endif
                        </div>
                    @else
                        @php
                            $currentSpanIndex = array_search($widget['span'], $spanOrder, true);
                            $nextSpan = $spanOrder[$currentSpanIndex === false ? 0 : ($currentSpanIndex + 1) % count($spanOrder)];
                            $spanLabel = $spans[$widget['span']] ?? '½';
                            $nextSpanLabel = $spans[$nextSpan] ?? '½';

                            $cardAttrs = new \Illuminate\View\ComponentAttributeBag(array_filter([
                                'data-widget-type' => $widget['type'] ?? 'widget',
                                'data-span' => (string) $widget['span'],
                                'data-accent' => $widget['color'] ?? null,
                                'data-surface' => $widget['surface'] ?? null,
                                'data-padding' => $widget['padding'] ?? null,
                                'data-vpadding' => $widget['vpadding'] ?? null,
                                'data-height' => $widget['height'] ?? null,
                                'data-border' => $widget['border'] ?? null,
                                'data-radius' => $widget['radius'] ?? null,
                                'data-align' => $widget['align'] ?? null,
                                'data-valign' => $widget['valign'] ?? null,
                                ...($arrangeable ? [
                                    'role' => 'listitem',
                                    'tabindex' => '0',
                                    'aria-description' => 'Drag to rearrange or move between sections, or hold Alt (Option) and press the arrow keys.',
                                    'x-sortable-item' => $widget['key'],
                                    'x-sortable-handle' => '',
                                ] : []),
                            ], fn (mixed $v): bool => $v !== null));
                        @endphp
                        <div
                            class="fi-insights-card"
                            wire:key="{{ $widget['key'] }}"
                            style="--fi-insights-span: {{ $widget['span'] }}"
                            {{ $cardAttrs }}
                        >
                            @if ($arrangeable)
                                <div class="fi-insights-toolbar" aria-label="Widget actions">
                                    <div class="fi-insights-toolbar-meta">
                                        <span
                                            class="fi-insights-grip"
                                            title="Drag to move (or focus card and press Alt + Arrow keys)"
                                            aria-hidden="true"
                                        >
                                            <x-filament::icon icon="heroicon-o-bars-2" style="width: 0.9rem; height: 0.9rem; flex-shrink: 0" />
                                        </span>

                                        @if (filled($widget['source_label'] ?? null))
                                            <span class="fi-insights-source-pill" title="Data source: {{ $widget['source_label'] }}">
                                                {{ $widget['source_label'] }}
                                            </span>
                                        @endif
                                    </div>

                                    <div class="fi-insights-toolbar-actions">
                                        <button
                                            type="button"
                                            class="fi-insights-tool-btn fi-insights-span-btn"
                                            title="Width: {{ $spanLabel }} — click to change to {{ $nextSpanLabel }}"
                                            wire:click="resizeWidget({{ \Illuminate\Support\Js::from($widget['key']) }}, {{ $nextSpan }})"
                                        >
                                            {{ $spanLabel }}
                                        </button>

                                        <button
                                            type="button"
                                            class="fi-insights-tool-btn"
                                            title="Edit widget"
                                            aria-label="Edit {{ $widget['label'] ?: 'widget' }}"
                                            wire:click="mountAction('editWidget', {{ \Illuminate\Support\Js::from(['key' => $widget['key']]) }})"
                                        >
                                            <x-filament::icon icon="heroicon-o-pencil-square" style="width: 0.9rem; height: 0.9rem" />
                                        </button>

                                        <button
                                            type="button"
                                            class="fi-insights-tool-btn"
                                            title="Duplicate widget"
                                            aria-label="Duplicate {{ $widget['label'] ?: 'widget' }}"
                                            wire:click="duplicateWidget({{ \Illuminate\Support\Js::from($widget['key']) }})"
                                        >
                                            <x-filament::icon icon="heroicon-o-document-duplicate" style="width: 0.9rem; height: 0.9rem" />
                                        </button>

                                        <button
                                            type="button"
                                            class="fi-insights-tool-btn fi-insights-tool-danger"
                                            title="Remove widget"
                                            aria-label="Remove {{ $widget['label'] ?: 'widget' }}"
                                            wire:click="mountAction('deleteWidget', {{ \Illuminate\Support\Js::from(['key' => $widget['key']]) }})"
                                        >
                                            <x-filament::icon icon="heroicon-o-trash" style="width: 0.9rem; height: 0.9rem" />
                                        </button>
                                    </div>
                                </div>
                            @endif

                            <div class="fi-insights-card-body">
                                @php
                                    $widgetType = $widget['type'] ?? null;
                                    $periodSegment = in_array($widgetType, ['stat', 'chart', 'table'], true)
                                        ? ($activePeriodKey !== '' ? $activePeriodKey : 'default')
                                        : 'static';
                                    $hasLiveHeroMetrics = $widgetType === 'hero'
                                        && collect($widget['props']['config']['metrics'] ?? [])->contains(
                                            fn (mixed $m): bool => is_array($m) && ($m['source'] ?? 'model') === 'model'
                                        );
                                    $shouldLazyMount = $lazyWidgets && (
                                        in_array($widgetType, ['stat', 'chart', 'table'], true)
                                        || $hasLiveHeroMetrics
                                    );
                                    $mountProps = $shouldLazyMount
                                        ? [...$widget['props'], 'lazy' => true]
                                        : $widget['props'];
                                @endphp
                                @livewire($widget['class'], $mountProps, key($activeTabId.'-'.$periodSegment.'-'.$widget['key']))
                            </div>
                        </div>
                    @endif
                @endforeach
                @if ($needsSectionFooter($openSection))
                    <div
                        class="fi-insights-section-end"
                        wire:key="section-end-{{ $openSection['key'] }}"
                        data-section-end="{{ $openSection['key'] }}"
                        @if (filled($openSection['color'] ?? null)) data-accent="{{ $openSection['color'] }}" @endif
                        @if (filled($openSection['align'] ?? null)) data-align="{{ $openSection['align'] }}" @endif
                        @if (filled($openSection['divider'] ?? null)) data-divider="{{ $openSection['divider'] }}" @endif
                        @if (filled($openSection['divider_weight'] ?? null)) data-divider-weight="{{ $openSection['divider_weight'] }}" @endif
                        @if (filled($openSection['divider_opacity'] ?? null)) data-divider-opacity="{{ $openSection['divider_opacity'] }}" @endif
                        @if (filled($openSection['vpadding'] ?? null)) data-vpadding="{{ $openSection['vpadding'] }}" @endif
                        aria-hidden="true"
                    ></div>
                @endif
            </div>
        </div>
    @endif
    </div>

    <style>
        /* Top Dashboard Tabs Bar (Virtual Sub-Pages) */
        .fi-insights-tabs-header {
            margin-bottom: 1.15rem;
            font-family: inherit;
        }
        .fi-insights-tabs-header button {
            font-family: inherit;
        }
        .fi-insights-tabs-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.3rem;
            border-radius: 0.85rem;
            background: color-mix(in srgb, currentColor 5%, transparent);
            border: 1px solid color-mix(in srgb, currentColor 10%, transparent);
            overflow-x: auto;
            scrollbar-width: thin;
        }
        .dark .fi-insights-tabs-bar {
            background: rgb(255 255 255 / 0.04);
            border-color: rgb(255 255 255 / 0.10);
        }
        .fi-insights-tabs-bar[data-surface="solid"] {
            background: #ffffff;
            border-color: rgb(0 0 0 / 0.09);
            box-shadow: 0 1px 2px rgb(0 0 0 / 0.05);
        }
        .dark .fi-insights-tabs-bar[data-surface="solid"] {
            background: var(--gray-900, #18181b);
            border-color: rgb(255 255 255 / 0.12);
            box-shadow: none;
        }
        .fi-insights-tabs-bar[data-surface="translucent"] {
            background: rgb(255 255 255 / 0.68);
            border-color: color-mix(in srgb, currentColor 11%, transparent);
            backdrop-filter: blur(12px) saturate(130%);
            -webkit-backdrop-filter: blur(12px) saturate(130%);
        }
        .dark .fi-insights-tabs-bar[data-surface="translucent"] {
            background: color-mix(in srgb, var(--gray-900, #18181b) 62%, transparent);
            border-color: rgb(255 255 255 / 0.10);
        }
        .fi-insights-tabs-bar[data-surface="transparent"] {
            background: transparent;
            border-color: transparent;
            box-shadow: none;
            padding-inline: 0;
        }
        .dark .fi-insights-tabs-bar[data-surface="transparent"] {
            background: transparent;
            border-color: transparent;
        }
        .fi-insights-tabs-list {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            min-width: 0;
            flex-shrink: 0;
        }
        .fi-insights-tab-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.15rem;
            border-radius: 0.625rem;
            border: 1px solid transparent;
            transition: background-color 140ms ease, border-color 140ms ease, box-shadow 140ms ease;
        }
        .fi-insights-tab-pill:not(.is-active):hover {
            background: color-mix(in srgb, currentColor 6%, transparent);
        }
        .fi-insights-tab-pill.is-active {
            background: #ffffff;
            border-color: rgb(0 0 0 / 0.08);
            box-shadow: 0 1px 3px rgb(0 0 0 / 0.08), 0 1px 2px rgb(0 0 0 / 0.04);
        }
        .dark .fi-insights-tab-pill.is-active {
            background: rgb(255 255 255 / 0.10);
            border-color: rgb(255 255 255 / 0.16);
            box-shadow: 0 2px 6px rgb(0 0 0 / 0.35);
        }
        .fi-insights-tab-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.42rem;
            padding: 0.45rem 0.78rem;
            border: 0;
            border-radius: 0.55rem;
            background: transparent;
            color: inherit;
            font-size: 0.84rem;
            font-weight: 600;
            line-height: 1.2;
            white-space: nowrap;
            cursor: pointer;
            opacity: 0.72;
            transition: opacity 120ms ease;
        }
        .fi-insights-tab-pill.is-active .fi-insights-tab-btn,
        .fi-insights-tab-btn:hover,
        .fi-insights-tab-btn:focus-visible {
            opacity: 1;
            outline: none;
        }
        .fi-insights-tab-btn:focus-visible {
            box-shadow: 0 0 0 2px var(--primary-500, #229A6D);
        }
        .fi-insights-tab-icon {
            width: 0.98rem;
            height: 0.98rem;
            flex-shrink: 0;
            opacity: 0.85;
        }
        .fi-insights-tab-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.25rem;
            height: 1.15rem;
            padding: 0 0.35rem;
            border-radius: 9999px;
            font-size: 0.68rem;
            font-weight: 700;
            background: color-mix(in srgb, currentColor 9%, transparent);
            opacity: 0.78;
        }
        .fi-insights-tab-actions {
            display: inline-flex;
            align-items: center;
            gap: 0.1rem;
            padding-right: 0.32rem;
            margin-left: -0.2rem;
        }
        .fi-insights-tab-action-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 1.45rem;
            height: 1.45rem;
            border: 0;
            border-radius: 0.375rem;
            background: transparent;
            color: inherit;
            cursor: pointer;
            opacity: 0.6;
            transition: background-color 120ms ease, color 120ms ease, opacity 120ms ease;
        }
        .fi-insights-tab-action-btn:hover,
        .fi-insights-tab-action-btn:focus-visible {
            opacity: 1;
            background: color-mix(in srgb, currentColor 11%, transparent);
            outline: none;
        }
        .fi-insights-tab-add {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.42rem 0.75rem;
            border-radius: 0.625rem;
            border: 1px dashed color-mix(in srgb, currentColor 24%, transparent);
            background: transparent;
            color: inherit;
            font-size: 0.8rem;
            font-weight: 600;
            white-space: nowrap;
            cursor: pointer;
            opacity: 0.78;
            flex-shrink: 0;
            transition: opacity 120ms ease, background-color 120ms ease, border-color 120ms ease;
        }
        .fi-insights-tab-add:hover,
        .fi-insights-tab-add:focus-visible {
            opacity: 1;
            background: color-mix(in srgb, currentColor 7%, transparent);
            border-style: solid;
            border-color: color-mix(in srgb, currentColor 28%, transparent);
            outline: none;
        }
        .fi-insights-tab-subtitle {
            margin: 0.45rem 0.25rem 0;
            font-size: 0.84rem;
            line-height: 1.4;
            opacity: 0.72;
        }
        .fi-insights-period-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem 0.75rem;
            margin-bottom: 1rem;
            font-family: inherit;
        }
        .fi-insights-period-bar button {
            font-family: inherit;
        }
        .fi-insights-period-label {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            font-size: 0.76rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            opacity: 0.65;
        }
        .fi-insights-period-pills {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.25rem;
            padding: 0.2rem;
            border-radius: 0.65rem;
            background: color-mix(in srgb, currentColor 5%, transparent);
            border: 1px solid color-mix(in srgb, currentColor 10%, transparent);
        }
        .dark .fi-insights-period-pills {
            background: rgb(255 255 255 / 0.04);
            border-color: rgb(255 255 255 / 0.10);
        }
        .fi-insights-period-btn {
            padding: 0.28rem 0.62rem;
            border: 0;
            border-radius: 0.48rem;
            background: transparent;
            color: inherit;
            font-size: 0.78rem;
            font-weight: 600;
            cursor: pointer;
            opacity: 0.72;
            transition: background-color 120ms ease, opacity 120ms ease, box-shadow 120ms ease;
        }
        .fi-insights-period-btn:hover,
        .fi-insights-period-btn:focus-visible {
            opacity: 1;
            outline: none;
        }
        .fi-insights-period-btn.is-active {
            opacity: 1;
            background: #ffffff;
            box-shadow: 0 1px 2px rgb(0 0 0 / 0.08);
        }
        .dark .fi-insights-period-btn.is-active {
            background: rgb(255 255 255 / 0.12);
            box-shadow: 0 1px 4px rgb(0 0 0 / 0.35);
        }
        .fi-insights-tab-panel {
            width: 100%;
            min-width: 0;
        }

        .fi-insights-wrap {
            container-type: inline-size;
            container-name: fi-insights;
            width: 100%;
            min-width: 0;
            font-family: inherit;
        }
        .fi-insights-wrap button,
        .fi-insights-wrap input,
        .fi-insights-wrap select,
        .fi-insights-wrap textarea {
            font-family: inherit;
        }
        .fi-insights-section[id] {
            scroll-margin-top: 5.5rem;
        }
        .fi-insights-grid {
            --fi-insights-grid-gap: 1.25rem;
            display: grid;
            gap: var(--fi-insights-grid-gap);
            grid-template-columns: minmax(0, 1fr);
            align-items: stretch;
        }
        .fi-insights-section-hidden,
        .fi-insights-section-dragged-own {
            display: none !important;
        }
        .fi-insights-grid.is-dragging-section > .fi-insights-card {
            opacity: 0.4;
            transition: opacity 150ms ease;
        }
        .fi-insights-grid.is-dragging-section > .fi-insights-section {
            padding: 0.5rem 0.75rem;
            border-radius: 0.75rem;
            border: 1px dashed color-mix(in srgb, currentColor 22%, transparent);
            background: color-mix(in srgb, currentColor 4%, transparent);
        }
        .fi-insights-card {
            position: relative;
            display: flex;
            flex-direction: column;
            min-width: 0;
            max-width: 100%;
        }
        .fi-insights-card-body {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            min-width: 0;
            max-width: 100%;
            width: 100%;
            border-radius: 0.75rem;
        }
        /* Keep Chart.js canvases and Livewire roots constrained & equal-height across side-by-side cards. */
        .fi-insights-card-body > *,
        .fi-insights-card-body .fi-wi-widget,
        .fi-insights-card-body .fi-wi-chart,
        .fi-insights-card-body .fi-section {
            min-width: 0;
            max-width: 100%;
            height: 100%;
        }
        .fi-insights-card-body .fi-wi-chart-canvas-ctn,
        .fi-insights-card-body .fi-section:not(.fi-section-not-contained) .fi-section-content {
            min-width: 0;
            max-width: 100%;
            overflow: hidden;
        }
        /* Never let host themes paint card borders/backgrounds onto StatsOverviewWidget's invisible not-contained section wrapper. */
        .fi-insights-card .fi-insights-card-body .fi-section.fi-section-not-contained,
        .dark .fi-insights-card .fi-insights-card-body .fi-section.fi-section-not-contained {
            background: transparent !important;
            background-color: transparent !important;
            border: 0 !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            --tw-ring-shadow: 0 0 #0000 !important;
        }
        .fi-insights-card-body .fi-section-not-contained > .fi-section-content-ctn,
        .fi-insights-card-body .fi-section-not-contained > .fi-section-content-ctn > .fi-section-content,
        .fi-insights-card-body .fi-section-not-contained .fi-sc,
        .fi-insights-card-body .fi-section-not-contained .fi-grid,
        .fi-insights-card-body .fi-section-not-contained .fi-grid-col {
            height: 100%;
        }
        .fi-insights-card-body .fi-section-not-contained > .fi-section-content-ctn > .fi-section-content {
            padding: 0 !important;
            overflow: visible !important;
        }
        .fi-insights-card-body canvas {
            max-width: 100% !important;
        }
        .fi-insights-grid > [x-sortable-handle] { cursor: grab; }
        .fi-insights-grid > [x-sortable-handle]:active { cursor: grabbing; }
        .fi-insights-grid > [x-sortable-handle]:focus-visible { outline: 2px solid; outline-offset: 2px; }

        /* Motion: motion.js animates these variables and removes them when done. Unset, `translate`
           and `scale` fall back to none, so a resting widget has no transform or stacking context. */
        .fi-insights-grid > * {
            border-radius: 0.75rem;
            translate: 0 var(--fi-rise);
            scale: var(--fi-scale);
            box-shadow:
                0 calc(var(--fi-lift, 0) * 18px) calc(var(--fi-lift, 0) * 40px) calc(var(--fi-lift, 0) * -12px) rgb(0 0 0 / calc(var(--fi-lift, 0) * 0.3)),
                0 0 0 2px color-mix(in srgb, currentColor calc(var(--fi-ring, 0) * 40%), transparent);
        }

        /* Semantic accent custom properties shared by cards and sections. */
        [data-accent="primary"] { --fi-insights-accent: var(--primary-500, #229A6D); }
        [data-accent="info"] { --fi-insights-accent: #0284c7; }
        [data-accent="success"] { --fi-insights-accent: #10b981; }
        [data-accent="warning"] { --fi-insights-accent: #f59e0b; }
        [data-accent="danger"] { --fi-insights-accent: #ef4444; }
        [data-accent="gray"] { --fi-insights-accent: #64748b; }

        /* Subtle semantic accent strip clipped cleanly inside the card when an accent color is chosen (unless overridden by Borderless or Accent Left). */
        .fi-insights-card[data-accent]:not([data-surface="transparent"]):not([data-border="none"]):not([data-border="accent_left"]) .fi-insights-card-body .fi-section:not(.fi-section-not-contained),
        .fi-insights-card[data-accent]:not([data-surface="transparent"]):not([data-border="none"]):not([data-border="accent_left"]) .fi-insights-card-body .fi-wi-stats-overview-stat {
            position: relative;
            overflow: hidden;
        }
        .fi-insights-card[data-accent]:not([data-surface="transparent"]):not([data-border="none"]):not([data-border="accent_left"]) .fi-insights-card-body .fi-section:not(.fi-section-not-contained)::before,
        .fi-insights-card[data-accent]:not([data-surface="transparent"]):not([data-border="none"]):not([data-border="accent_left"]) .fi-insights-card-body .fi-wi-stats-overview-stat::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--fi-insights-accent);
            pointer-events: none;
            z-index: 1;
        }

        /* Optional card background opacity & transparent surfaces (text and charts remain 100% crisp). */
        .fi-insights-card[data-surface="translucent"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained),
        .fi-insights-card[data-surface="translucent"] .fi-insights-card-body .fi-wi-stats-overview-stat,
        .fi-insights-card[data-surface="translucent"] .fi-insights-card-body .fi-ta-ctn {
            background-color: rgb(255 255 255 / 0.68) !important;
            backdrop-filter: blur(12px) saturate(130%);
            -webkit-backdrop-filter: blur(12px) saturate(130%);
        }
        .dark .fi-insights-card[data-surface="translucent"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained),
        .dark .fi-insights-card[data-surface="translucent"] .fi-insights-card-body .fi-wi-stats-overview-stat,
        .dark .fi-insights-card[data-surface="translucent"] .fi-insights-card-body .fi-ta-ctn {
            background-color: color-mix(in srgb, var(--gray-900, #18181b) 62%, transparent) !important;
            border-color: rgb(255 255 255 / 0.10) !important;
        }

        .fi-insights-card[data-surface="frosted"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained),
        .fi-insights-card[data-surface="frosted"] .fi-insights-card-body .fi-wi-stats-overview-stat,
        .fi-insights-card[data-surface="frosted"] .fi-insights-card-body .fi-ta-ctn {
            background-color: rgb(255 255 255 / 0.36) !important;
            border-color: color-mix(in srgb, currentColor 11%, transparent) !important;
            box-shadow: none !important;
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        .dark .fi-insights-card[data-surface="frosted"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained),
        .dark .fi-insights-card[data-surface="frosted"] .fi-insights-card-body .fi-wi-stats-overview-stat,
        .dark .fi-insights-card[data-surface="frosted"] .fi-insights-card-body .fi-ta-ctn {
            background-color: rgb(255 255 255 / 0.04) !important;
            border-color: rgb(255 255 255 / 0.08) !important;
            box-shadow: none !important;
        }

        .fi-insights-card[data-surface="transparent"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained),
        .fi-insights-card[data-surface="transparent"] .fi-insights-card-body .fi-wi-stats-overview-stat,
        .fi-insights-card[data-surface="transparent"] .fi-insights-card-body .fi-ta-ctn {
            background-color: transparent !important;
            border-color: transparent !important;
            box-shadow: none !important;
            --tw-ring-shadow: 0 0 #0000 !important;
        }
        .fi-insights-card .fi-insights-card-body .fi-section-header {
            border-bottom: 0 !important;
        }
        .fi-insights-card .fi-insights-card-body .fi-section-content-ctn {
            border-top: 0 !important;
        }

        /* Optional widget-container padding presets (None / Compact / Standard / Spacious).
           Applies strictly to the outer widget shell (never alters inner data cards, rows, or cell padding,
           and never targets StatsOverviewWidget's invisible .fi-section-not-contained wrapper). */
        .fi-insights-card[data-padding="none"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained) .fi-section-header {
            padding: 0 0 0.75rem 0 !important;
        }
        .fi-insights-card[data-padding="none"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained) .fi-section-content {
            padding: 0 !important;
        }
        .fi-insights-card[data-padding="none"] .fi-insights-card-body .fi-wi-stats-overview-stat {
            padding: 0.75rem 0.9rem !important;
        }
        .fi-insights-card[data-padding="none"][data-surface="transparent"] .fi-insights-card-body .fi-wi-stats-overview-stat {
            padding: 0 !important;
        }
        .fi-insights-card[data-padding="none"] .fi-insights-card-body .fi-insights-hero-shell,
        .fi-insights-card[data-padding="none"] .fi-insights-card-body .fi-insights-hero--header,
        .fi-insights-card[data-padding="none"] .fi-insights-card-body .fi-insights-note-shell,
        .fi-insights-card[data-padding="none"] .fi-insights-card-body .fi-insights-note--subheader,
        .fi-insights-card[data-padding="none"] .fi-insights-card-body .fi-insights-note--callout,
        .fi-insights-card[data-padding="none"] .fi-insights-card-body .fi-insights-note--footer {
            padding: 0 !important;
        }

        .fi-insights-card[data-padding="compact"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained) .fi-section-header {
            padding: 0.75rem 1rem 0.5rem !important;
        }
        .fi-insights-card[data-padding="compact"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained) .fi-section-content {
            padding: 0.5rem 1rem 0.85rem !important;
        }
        .fi-insights-card[data-padding="compact"] .fi-insights-card-body .fi-wi-insights-table .fi-section-content {
            padding: 0 !important;
        }
        .fi-insights-card[data-padding="compact"] .fi-insights-card-body .fi-wi-stats-overview-stat {
            padding: 0.95rem 1.1rem !important;
        }
        .fi-insights-card[data-padding="compact"] .fi-insights-card-body .fi-insights-hero-shell {
            padding: 0.9rem 1.05rem !important;
        }
        .fi-insights-card[data-padding="compact"] .fi-insights-card-body .fi-insights-hero--header {
            padding: 0.35rem 0.15rem !important;
        }
        .fi-insights-card[data-padding="compact"] .fi-insights-card-body .fi-insights-note-shell {
            padding: 0.7rem 0.9rem !important;
        }

        .fi-insights-card[data-padding="spacious"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained) .fi-section-header {
            padding: 1.75rem 2rem 0.85rem !important;
        }
        .fi-insights-card[data-padding="spacious"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained) .fi-section-content {
            padding: 0.85rem 2rem 1.85rem !important;
        }
        .fi-insights-card[data-padding="spacious"] .fi-insights-card-body .fi-wi-insights-table .fi-section-content {
            padding: 0 1.25rem 1.25rem !important;
        }
        .fi-insights-card[data-padding="spacious"] .fi-insights-card-body .fi-wi-stats-overview-stat {
            padding: 1.85rem 2rem !important;
        }
        .fi-insights-card[data-padding="spacious"] .fi-insights-card-body .fi-insights-hero-shell {
            padding: 2.35rem 2.5rem !important;
        }
        .fi-insights-card[data-padding="spacious"] .fi-insights-card-body .fi-insights-hero--header {
            padding: 1.25rem 0.5rem !important;
        }
        .fi-insights-card[data-padding="spacious"] .fi-insights-card-body .fi-insights-note-shell {
            padding: 1.6rem 1.85rem !important;
        }

        /* Optional horizontal divider lines above the section header and below the section's children. */
        .fi-insights-section[data-divider-weight="medium"],
        .fi-insights-section-end[data-divider-weight="medium"] {
            --fi-section-line-size: 2px;
        }
        .fi-insights-section[data-divider-weight="bold"],
        .fi-insights-section-end[data-divider-weight="bold"] {
            --fi-section-line-size: 3px;
        }
        .fi-insights-section[data-divider-weight="heavy"],
        .fi-insights-section-end[data-divider-weight="heavy"] {
            --fi-section-line-size: 4px;
        }
        .fi-insights-section[data-divider-opacity="subtle"],
        .fi-insights-section-end[data-divider-opacity="subtle"] {
            --fi-section-line-alpha: 15%;
            --fi-section-line-dark-alpha: 15%;
        }
        .fi-insights-section[data-divider-opacity="medium"],
        .fi-insights-section-end[data-divider-opacity="medium"] {
            --fi-section-line-alpha: 50%;
            --fi-section-line-dark-alpha: 50%;
        }
        .fi-insights-section[data-divider-opacity="strong"],
        .fi-insights-section-end[data-divider-opacity="strong"] {
            --fi-section-line-alpha: 75%;
            --fi-section-line-dark-alpha: 75%;
        }
        .fi-insights-section[data-divider-opacity="full"],
        .fi-insights-section-end[data-divider-opacity="full"] {
            --fi-section-line-alpha: 100%;
            --fi-section-line-dark-alpha: 100%;
        }

        .fi-insights-section[data-divider="top"],
        .fi-insights-section[data-divider="both"] {
            position: relative;
            padding-top: 1.5rem;
        }
        .fi-insights-section[data-divider="top"]::before,
        .fi-insights-section[data-divider="both"]::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: var(--fi-section-line-size, 1px);
            background: color-mix(in srgb, var(--fi-insights-accent, currentColor) var(--fi-section-line-alpha, 30%), transparent);
            pointer-events: none;
        }
        .dark .fi-insights-section[data-divider="top"]::before,
        .dark .fi-insights-section[data-divider="both"]::before {
            background: color-mix(in srgb, var(--fi-insights-accent, #ffffff) var(--fi-section-line-dark-alpha, 26%), transparent);
        }
        .fi-insights-section-end {
            position: relative;
            grid-column: 1 / -1 !important;
            min-width: 0;
            height: auto;
            margin: calc(var(--fi-insights-grid-gap, 1.25rem) * -1) 0 0;
            padding: 0;
            border-radius: 0 !important;
            box-shadow: none !important;
            pointer-events: none;
        }
        .fi-insights-grid.is-dragging-section > .fi-insights-section-end {
            display: none !important;
        }
        .fi-insights-section-end[data-divider="bottom"],
        .fi-insights-section-end[data-divider="both"] {
            padding-top: 1.5rem;
        }
        .fi-insights-section-end[data-divider="bottom"]::after,
        .fi-insights-section-end[data-divider="both"]::after {
            content: '';
            display: block;
            width: 100%;
            height: var(--fi-section-line-size, 1px);
            background: color-mix(in srgb, var(--fi-insights-accent, currentColor) var(--fi-section-line-alpha, 30%), transparent);
        }
        .dark .fi-insights-section-end[data-divider="bottom"]::after,
        .dark .fi-insights-section-end[data-divider="both"]::after {
            background: color-mix(in srgb, var(--fi-insights-accent, #ffffff) var(--fi-section-line-dark-alpha, 26%), transparent);
        }

        /* Optional vertical-only padding presets (top & bottom only — never alters horizontal width). */
        .fi-insights-card[data-vpadding="none"] {
            padding-block: 0;
        }
        .fi-insights-card[data-vpadding="compact"] {
            padding-block: 0.45rem;
        }
        .fi-insights-card[data-vpadding="spacious"] {
            padding-block: 1.35rem;
        }
        .fi-insights-card[data-vpadding="xl"] {
            padding-block: 2.35rem;
        }
        .fi-insights-section[data-vpadding="none"] {
            padding-top: 0;
            padding-bottom: 0;
        }
        .fi-insights-section[data-vpadding="none"][data-divider="top"],
        .fi-insights-section[data-vpadding="none"][data-divider="both"] {
            padding-top: 0.75rem;
        }
        .fi-insights-section-end[data-vpadding="none"][data-divider="bottom"],
        .fi-insights-section-end[data-vpadding="none"][data-divider="both"] {
            padding-top: 0.75rem;
        }
        .fi-insights-section[data-vpadding="none"]:not(:first-child) {
            margin-top: 0;
        }
        .fi-insights-section[data-vpadding="compact"] {
            padding-top: 0.25rem;
            padding-bottom: 0.2rem;
        }
        .fi-insights-section[data-vpadding="compact"][data-divider="top"],
        .fi-insights-section[data-vpadding="compact"][data-divider="both"] {
            padding-top: 1rem;
        }
        .fi-insights-section-end[data-vpadding="compact"][data-divider="bottom"],
        .fi-insights-section-end[data-vpadding="compact"][data-divider="both"] {
            padding-top: 1rem;
        }
        .fi-insights-section[data-vpadding="compact"]:not(:first-child) {
            margin-top: 0.5rem;
        }
        .fi-insights-section[data-vpadding="spacious"] {
            padding-top: 2rem;
        }
        .fi-insights-section[data-vpadding="spacious"]:not(:first-child) {
            margin-top: 1.5rem;
        }
        .fi-insights-section-end[data-vpadding="spacious"] {
            padding-top: 2rem;
        }
        .fi-insights-section[data-vpadding="xl"] {
            padding-top: 3rem;
        }
        .fi-insights-section[data-vpadding="xl"]:not(:first-child) {
            margin-top: 2rem;
        }
        .fi-insights-section-end[data-vpadding="xl"] {
            padding-top: 3rem;
        }

        /* Optional card border / chrome presets (Borderless / Accent Left / Accent Top). */
        .fi-insights-card[data-border="none"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained),
        .fi-insights-card[data-border="none"] .fi-insights-card-body .fi-wi-stats-overview-stat,
        .fi-insights-card[data-border="none"] .fi-insights-card-body .fi-ta-ctn {
            border-color: transparent !important;
            box-shadow: none !important;
            --tw-ring-shadow: 0 0 #0000 !important;
        }
        .fi-insights-card[data-border="accent_left"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained),
        .fi-insights-card[data-border="accent_left"] .fi-insights-card-body .fi-wi-stats-overview-stat,
        .fi-insights-card[data-border="accent_top"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained),
        .fi-insights-card[data-border="accent_top"] .fi-insights-card-body .fi-wi-stats-overview-stat {
            position: relative;
            overflow: hidden;
        }
        .fi-insights-card[data-border="accent_left"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained)::before,
        .fi-insights-card[data-border="accent_left"] .fi-insights-card-body .fi-wi-stats-overview-stat::before {
            content: '';
            position: absolute;
            top: 0;
            bottom: 0;
            left: 0;
            width: 4px;
            background: var(--fi-insights-accent, var(--primary-500, #229A6D));
            pointer-events: none;
            z-index: 1;
        }
        .fi-insights-card[data-border="accent_top"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained)::before,
        .fi-insights-card[data-border="accent_top"] .fi-insights-card-body .fi-wi-stats-overview-stat::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--fi-insights-accent, var(--primary-500, #229A6D));
            pointer-events: none;
            z-index: 1;
        }

        /* Optional corner radius presets (Sharp / Extra Soft). */
        .fi-insights-card[data-radius="sharp"] .fi-insights-card-body,
        .fi-insights-card[data-radius="sharp"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained),
        .fi-insights-card[data-radius="sharp"] .fi-insights-card-body .fi-wi-stats-overview-stat,
        .fi-insights-card[data-radius="sharp"] .fi-insights-card-body .fi-insights-hero-shell,
        .fi-insights-card[data-radius="sharp"] .fi-insights-card-body .fi-insights-note-shell {
            border-radius: 0.25rem !important;
        }
        .fi-insights-card[data-radius="soft"] .fi-insights-card-body,
        .fi-insights-card[data-radius="soft"] .fi-insights-card-body .fi-section:not(.fi-section-not-contained),
        .fi-insights-card[data-radius="soft"] .fi-insights-card-body .fi-wi-stats-overview-stat,
        .fi-insights-card[data-radius="soft"] .fi-insights-card-body .fi-insights-hero-shell,
        .fi-insights-card[data-radius="soft"] .fi-insights-card-body .fi-insights-note-shell {
            border-radius: 1.35rem !important;
        }

        /* Optional table height presets (Compact scrollable / Tall). */
        .fi-insights-card[data-height="compact"] .fi-insights-table-scroll {
            max-height: 240px;
            overflow-y: auto;
        }
        .fi-insights-card[data-height="tall"] .fi-insights-table-scroll {
            min-height: 380px;
            max-height: 540px;
        }

        /* Flex height propagation so equal-height cards support clean vertical alignment. */
        .fi-insights-card-body .fi-section {
            display: flex;
            flex-direction: column;
        }
        .fi-insights-card-body .fi-section-content-ctn {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
        }
        .fi-insights-card-body .fi-wi-stats-overview-stats-ctn {
            height: 100%;
        }
        .fi-insights-card-body .fi-wi-stats-overview-stat {
            height: 100%;
            display: flex;
            flex-direction: column;
        }

        /* Optional horizontal alignment (Left / Center / Right) for sections and all widgets. */
        .fi-insights-section[data-align="center"] .fi-insights-section-main {
            justify-content: center;
            text-align: center;
        }
        .fi-insights-section[data-align="center"] .fi-insights-section-title-row {
            justify-content: center;
        }
        .fi-insights-section[data-align="right"] .fi-insights-section-main {
            justify-content: flex-end;
            text-align: right;
        }
        .fi-insights-section[data-align="right"] .fi-insights-section-title-row {
            justify-content: flex-end;
        }

        .fi-insights-card[data-align="center"] .fi-insights-hero-copy,
        .fi-insights-card[data-align="center"] .fi-insights-note-shell,
        .fi-insights-card[data-align="center"] .fi-wi-stats-overview-stat,
        .fi-insights-card[data-align="center"] .fi-section-header-text-ctn,
        .fi-insights-card[data-align="center"] .fi-insights-chart-footer,
        .fi-insights-card[data-align="center"] .fi-insights-bd-card {
            text-align: center;
        }
        .fi-insights-card[data-align="center"] .fi-insights-hero-desc,
        .fi-insights-card[data-align="center"] .fi-insights-note-sub-body {
            margin-inline: auto;
        }
        .fi-insights-card[data-align="center"] .fi-insights-hero-metrics,
        .fi-insights-card[data-align="center"] .fi-insights-note-callout-row,
        .fi-insights-card[data-align="center"] .fi-insights-note-footer-row,
        .fi-insights-card[data-align="center"] .fi-wi-stats-overview-stat-label-ctn,
        .fi-insights-card[data-align="center"] .fi-wi-stats-overview-stat-description,
        .fi-insights-card[data-align="center"] .fi-section-header-content,
        .fi-insights-card[data-align="center"] .fi-insights-chart-legend,
        .fi-insights-card[data-align="center"] .fi-insights-bd-footer,
        .fi-insights-card[data-align="center"] .fi-insights-bd-card-head,
        .fi-insights-card[data-align="center"] .fi-insights-table-toolbar {
            justify-content: center;
        }

        .fi-insights-card[data-align="right"] .fi-insights-hero-copy,
        .fi-insights-card[data-align="right"] .fi-insights-note-shell,
        .fi-insights-card[data-align="right"] .fi-wi-stats-overview-stat,
        .fi-insights-card[data-align="right"] .fi-section-header-text-ctn,
        .fi-insights-card[data-align="right"] .fi-insights-chart-footer,
        .fi-insights-card[data-align="right"] .fi-insights-bd-card {
            text-align: right;
        }
        .fi-insights-card[data-align="right"] .fi-insights-hero-desc,
        .fi-insights-card[data-align="right"] .fi-insights-note-sub-body {
            margin-left: auto;
            margin-right: 0;
        }
        .fi-insights-card[data-align="right"] .fi-insights-hero-metrics,
        .fi-insights-card[data-align="right"] .fi-insights-note-callout-row,
        .fi-insights-card[data-align="right"] .fi-insights-note-footer-row,
        .fi-insights-card[data-align="right"] .fi-wi-stats-overview-stat-label-ctn,
        .fi-insights-card[data-align="right"] .fi-wi-stats-overview-stat-description,
        .fi-insights-card[data-align="right"] .fi-section-header-content,
        .fi-insights-card[data-align="right"] .fi-insights-chart-legend,
        .fi-insights-card[data-align="right"] .fi-insights-bd-footer,
        .fi-insights-card[data-align="right"] .fi-insights-bd-card-head,
        .fi-insights-card[data-align="right"] .fi-insights-table-toolbar {
            justify-content: flex-end;
        }

        /* Optional vertical alignment (Top / Middle / Bottom) inside equal-height rows. */
        .fi-insights-card[data-valign="center"] .fi-wi-stats-overview-stat,
        .fi-insights-card[data-valign="center"] .fi-insights-hero-shell,
        .fi-insights-card[data-valign="center"] .fi-insights-note-shell,
        .fi-insights-card[data-valign="center"] .fi-section-content-ctn {
            justify-content: center;
        }
        .fi-insights-card[data-valign="center"][data-surface="transparent"] .fi-section {
            justify-content: center;
        }
        .fi-insights-card[data-valign="center"][data-surface="transparent"] .fi-section-content-ctn {
            flex: 0 1 auto;
        }

        .fi-insights-card[data-valign="bottom"] .fi-wi-stats-overview-stat,
        .fi-insights-card[data-valign="bottom"] .fi-insights-hero-shell,
        .fi-insights-card[data-valign="bottom"] .fi-insights-note-shell,
        .fi-insights-card[data-valign="bottom"] .fi-section-content-ctn {
            justify-content: flex-end;
        }
        .fi-insights-card[data-valign="bottom"][data-surface="transparent"] .fi-section {
            justify-content: flex-end;
        }
        .fi-insights-card[data-valign="bottom"][data-surface="transparent"] .fi-section-content-ctn {
            flex: 0 1 auto;
        }
        .fi-insights-card[data-surface="transparent"] .fi-insights-card-body .fi-insights-bd-card {
            background: rgb(255 255 255 / 0.85);
            border-color: color-mix(in srgb, currentColor 12%, transparent);
        }
        .dark .fi-insights-card[data-surface="transparent"] .fi-insights-card-body .fi-insights-bd-card {
            background: rgb(255 255 255 / 0.045);
            border-color: rgb(255 255 255 / 0.10);
        }
        .fi-insights-card[data-surface="translucent"] .fi-insights-table thead th,
        .dark .fi-insights-card[data-surface="translucent"] .fi-insights-table thead th,
        .fi-insights-card[data-surface="frosted"] .fi-insights-table thead th,
        .dark .fi-insights-card[data-surface="frosted"] .fi-insights-table thead th,
        .fi-insights-card[data-surface="transparent"] .fi-insights-table thead th,
        .dark .fi-insights-card[data-surface="transparent"] .fi-insights-table thead th {
            background: transparent !important;
        }

        /* Borderless, background-free full-width Section Header */
        .fi-insights-section {
            grid-column: 1 / -1 !important;
            min-width: 0;
            padding: 0.25rem 0 0.35rem;
            border: 0;
            background: transparent;
            box-shadow: none;
        }
        .fi-insights-section:not(:first-child) {
            margin-top: 1.15rem;
        }
        .fi-insights-section-inner {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.75rem;
            flex-wrap: wrap;
        }
        .fi-insights-section-main {
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            min-width: 0;
            flex: 1 1 14rem;
        }
        .fi-insights-section-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 2.35rem;
            height: 2.35rem;
            flex-shrink: 0;
            border-radius: 0.6rem;
            color: var(--fi-insights-accent, currentColor);
            background: color-mix(in srgb, var(--fi-insights-accent, currentColor) 14%, transparent);
            border: 1px solid color-mix(in srgb, var(--fi-insights-accent, currentColor) 25%, transparent);
        }
        .fi-insights-section-copy {
            min-width: 0;
            flex: 1 1 auto;
        }
        .fi-insights-section-title-row {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            flex-wrap: wrap;
        }
        .fi-insights-section-title {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 700;
            line-height: 1.25;
            letter-spacing: -0.02em;
        }
        .fi-insights-section-desc {
            margin: 0.25rem 0 0;
            font-size: 0.9rem;
            line-height: 1.45;
            opacity: 0.72;
        }
        .fi-insights-section-count {
            display: inline-flex;
            align-items: center;
            padding: 0.12rem 0.55rem;
            border-radius: 9999px;
            font-size: 0.72rem;
            font-weight: 600;
            background: color-mix(in srgb, var(--fi-insights-accent, currentColor) 12%, transparent);
            border: 1px solid color-mix(in srgb, var(--fi-insights-accent, currentColor) 22%, transparent);
            opacity: 0.85;
        }
        .fi-insights-section-empty-hint {
            margin-top: 0.75rem;
            padding: 1rem 1.15rem;
            border-radius: 0.75rem;
            border: 1.5px dashed color-mix(in srgb, var(--fi-insights-accent, currentColor) 22%, transparent);
            font-size: 0.84rem;
            opacity: 0.68;
            text-align: center;
        }
        .fi-insights-section-controls {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            flex-shrink: 0;
        }
        .fi-insights-section-toolbar {
            display: inline-flex;
            align-items: center;
            gap: 0.15rem;
            padding: 0.2rem 0.3rem;
            border-radius: 0.5rem;
            border: 1px solid color-mix(in srgb, currentColor 14%, transparent);
            background: color-mix(in srgb, currentColor 4%, transparent);
            opacity: 0.65;
            transition: opacity 150ms ease, border-color 150ms ease;
        }
        .dark .fi-insights-section-toolbar {
            background: rgb(255 255 255 / 0.04);
            border-color: rgb(255 255 255 / 0.11);
        }
        .fi-insights-section:hover .fi-insights-section-toolbar,
        .fi-insights-section:focus-within .fi-insights-section-toolbar {
            opacity: 1;
        }
        .fi-insights-chevron {
            display: inline-flex;
            transition: transform 180ms ease;
        }
        .fi-insights-chevron.is-collapsed {
            transform: rotate(-90deg);
        }

        /* Docked manager bar above each card (never overlaps titles, metrics, or tables) */
        .fi-insights-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.45rem;
            margin-bottom: 0.4rem;
            padding: 0.24rem 0.45rem;
            border-radius: 0.6rem;
            border: 1px solid color-mix(in srgb, currentColor 11%, transparent);
            background: color-mix(in srgb, currentColor 3.5%, transparent);
            opacity: 0.72;
            transition: opacity 150ms ease, border-color 150ms ease, background-color 150ms ease;
        }
        .dark .fi-insights-toolbar {
            background: rgb(255 255 255 / 0.04);
            border-color: rgb(255 255 255 / 0.10);
        }
        .fi-insights-card:hover .fi-insights-toolbar,
        .fi-insights-card:focus-within .fi-insights-toolbar,
        .fi-insights-toolbar:hover {
            opacity: 1;
            border-color: color-mix(in srgb, currentColor 20%, transparent);
        }
        .dark .fi-insights-card:hover .fi-insights-toolbar,
        .dark .fi-insights-card:focus-within .fi-insights-toolbar,
        .dark .fi-insights-toolbar:hover {
            background: rgb(255 255 255 / 0.065);
            border-color: rgb(255 255 255 / 0.18);
        }
        .fi-insights-toolbar-meta {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            min-width: 0;
        }
        @media (hover: none) {
            .fi-insights-toolbar,
            .fi-insights-section-toolbar { opacity: 0.94; }
        }
        .fi-insights-grip {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.2rem;
            opacity: 0.65;
            cursor: grab;
        }
        .fi-insights-grip:active { cursor: grabbing; }
        .fi-insights-source-pill {
            display: inline-flex;
            align-items: center;
            max-width: 9rem;
            padding: 0.1rem 0.45rem;
            margin-right: 0.15rem;
            border-radius: 9999px;
            font-size: 0.68rem;
            font-weight: 600;
            letter-spacing: 0.01em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            background: color-mix(in srgb, currentColor 8%, transparent);
            border: 1px solid color-mix(in srgb, currentColor 14%, transparent);
            opacity: 0.8;
        }
        .fi-insights-toolbar-actions {
            display: inline-flex;
            align-items: center;
            gap: 0.15rem;
            flex-shrink: 0;
        }
        .fi-insights-tool-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.65rem;
            height: 1.65rem;
            padding: 0 0.28rem;
            border: 0;
            border-radius: 0.375rem;
            background: transparent;
            color: inherit;
            cursor: pointer;
            opacity: 0.82;
            transition: background-color 120ms ease, color 120ms ease, opacity 120ms ease;
        }
        .fi-insights-tool-btn:hover,
        .fi-insights-tool-btn:focus-visible {
            opacity: 1;
            background: color-mix(in srgb, currentColor 12%, transparent);
            outline: none;
        }
        .fi-insights-span-btn {
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.01em;
            padding: 0 0.4rem;
        }
        .fi-insights-tool-danger:hover,
        .fi-insights-tool-danger:focus-visible {
            color: #ef4444;
            background: rgb(239 68 68 / 0.15);
        }

        /* While dragging, the widget's own spot is a soft outlined slot rather than a faded copy. */
        .fi-insights-grid > .fi-sortable-ghost { opacity: 1; outline: 2px dashed color-mix(in srgb, currentColor 30%, transparent); outline-offset: 2px; }
        .fi-insights-grid > .fi-sortable-ghost > * { opacity: 0.2; }
        /* Touch drags a copy of the widget; SortableJS fades it to 0.8 inline, which muddies the lift. */
        .fi-insights-grid > .sortable-fallback { opacity: 1 !important; }

        /* Hidden until motion.js plays the entrance; shown regardless after 1.5s or with reduced motion. */
        .fi-insights-pending > * { opacity: 0; animation: fi-insights-reveal 1ms 1.5s forwards; }
        @keyframes fi-insights-reveal { to { opacity: 1; } }
        @media (prefers-reduced-motion: reduce) {
            .fi-insights-pending > * { opacity: 1; animation: none; }
        }

        /* Container-aware responsive grid: adapts to the actual dashboard pane width (accounting for sidebar). */
        @container fi-insights (min-width: 560px) and (max-width: 819px) {
            .fi-insights-grid { grid-template-columns: repeat(6, minmax(0, 1fr)); }
            .fi-insights-card[data-span="3"],
            .fi-insights-card[data-span="4"] { grid-column: span 3 / span 3; }
            .fi-insights-card[data-span="6"],
            .fi-insights-card[data-span="8"],
            .fi-insights-card[data-span="12"] { grid-column: 1 / -1; }
        }

        @container fi-insights (min-width: 820px) and (max-width: 959px) {
            .fi-insights-grid { --fi-insights-grid-gap: 1.5rem; grid-template-columns: repeat(12, minmax(0, 1fr)); }
            .fi-insights-card { grid-column: span var(--fi-insights-span) / span var(--fi-insights-span); }
            /* Keep ¼ cards comfortable (3-across) until the pane is wide enough for 4-across. */
            .fi-insights-card[data-span="3"] { grid-column: span 4 / span 4; }
            .fi-insights-card[data-span="12"] { grid-column: 1 / -1; }
        }

        @container fi-insights (min-width: 960px) {
            .fi-insights-grid { --fi-insights-grid-gap: 1.5rem; grid-template-columns: repeat(12, minmax(0, 1fr)); }
            .fi-insights-card { grid-column: span var(--fi-insights-span) / span var(--fi-insights-span); }
            .fi-insights-card[data-span="12"] { grid-column: 1 / -1; }
        }

        /* Graceful fallback for older browsers without CSS Container Queries. */
        @supports not (container-type: inline-size) {
            @media (min-width: 1024px) {
                .fi-insights-grid { --fi-insights-grid-gap: 1.5rem; grid-template-columns: repeat(12, minmax(0, 1fr)); }
                .fi-insights-card { grid-column: span var(--fi-insights-span) / span var(--fi-insights-span); }
            }
        }

        /* 3×3 Square Visual Tile Picker for Chart Style inside Builder Modals */
        .fi-insights-square-tiles {
            display: grid !important;
            grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
            gap: 0.65rem !important;
            margin-top: 0 !important;
            width: 100%;
            font-family: inherit;
        }
        .fi-insights-square-tiles .fi-fo-toggle-buttons-btn-ctn {
            padding-top: 0 !important;
            margin: 0 !important;
            width: 100%;
            display: flex;
        }
        .fi-insights-square-tiles .fi-btn {
            width: 100% !important;
            min-height: 5.15rem;
            padding: 0.85rem 0.5rem !important;
            flex-direction: column !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 0.45rem !important;
            border-radius: 0.75rem !important;
            text-align: center;
            font-size: 0.8rem !important;
            font-weight: 600 !important;
            line-height: 1.2 !important;
            white-space: normal !important;
            transition: transform 130ms ease, box-shadow 150ms ease, border-color 150ms ease, background-color 150ms ease;
        }
        .fi-insights-square-tiles .fi-btn .fi-btn-label,
        .fi-insights-tile-copy {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.18rem;
            white-space: normal !important;
            width: 100%;
        }
        .fi-insights-template-tiles,
        .fi-insights-type-tiles {
            grid-template-columns: 1fr !important;
            gap: 0.5rem !important;
        }
        .fi-insights-template-tiles .fi-btn,
        .fi-insights-type-tiles .fi-btn {
            flex-direction: row !important;
            align-items: center !important;
            justify-content: flex-start !important;
            text-align: left !important;
            min-height: 0;
            padding: 0.75rem 0.95rem !important;
            gap: 0.8rem !important;
        }
        .fi-insights-template-tiles .fi-btn .fi-btn-label,
        .fi-insights-template-tiles .fi-insights-tile-copy,
        .fi-insights-type-tiles .fi-btn .fi-btn-label,
        .fi-insights-type-tiles .fi-insights-tile-copy {
            align-items: flex-start !important;
            text-align: left !important;
        }
        @media (max-width: 520px) {
            .fi-insights-square-tiles:not(.fi-insights-template-tiles):not(.fi-insights-type-tiles) {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            }
        }
        .fi-insights-tile-title {
            display: block;
            font-size: 0.82rem;
            font-weight: 650;
            line-height: 1.25;
        }
        .fi-insights-tile-desc {
            display: block;
            font-size: 0.71rem;
            font-weight: 400;
            line-height: 1.35;
            opacity: 0.72;
        }
        .fi-insights-square-tiles .fi-fo-toggle-buttons-input:checked + .fi-btn .fi-insights-tile-desc,
        .fi-insights-square-tiles .fi-btn[aria-pressed="true"] .fi-insights-tile-desc {
            opacity: 0.88;
        }
        .fi-insights-square-tiles .fi-btn .fi-icon,
        .fi-insights-square-tiles .fi-btn svg {
            width: 1.35rem !important;
            height: 1.35rem !important;
            margin: 0 !important;
            flex-shrink: 0;
        }
        .fi-insights-square-tiles .fi-btn:hover {
            transform: translateY(-1px);
        }
        .fi-insights-square-tiles .fi-fo-toggle-buttons-input:checked + .fi-btn,
        .fi-insights-square-tiles .fi-btn[aria-pressed="true"] {
            box-shadow: 0 6px 16px -4px rgb(0 0 0 / 0.22);
        }
        .dark .fi-insights-square-tiles .fi-btn {
            border-color: rgb(255 255 255 / 0.12);
        }
        .dark .fi-insights-square-tiles .fi-fo-toggle-buttons-input:checked + .fi-btn,
        .dark .fi-insights-square-tiles .fi-btn[aria-pressed="true"] {
            box-shadow: 0 6px 18px -4px rgb(0 0 0 / 0.55);
        }

        /* Skeletal Loading Shimmer (per-widget lazy placeholders + tab/period switch board) */
        .fi-insights-skeleton-board {
            display: none;
            width: 100%;
        }
        .fi-insights-skeleton {
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
        }
        .fi-insights-skeleton-card {
            width: 100%;
            height: 100%;
            padding: 1.25rem;
            border-radius: 0.75rem;
            border: 1px solid color-mix(in srgb, currentColor 10%, transparent);
            background: rgb(255 255 255 / 0.72);
            box-shadow: 0 1px 2px rgb(0 0 0 / 0.04);
        }
        .dark .fi-insights-skeleton-card {
            border-color: rgb(255 255 255 / 0.08);
            background: rgb(255 255 255 / 0.03);
            box-shadow: none;
        }
        .fi-insights-card[data-surface="transparent"] .fi-insights-skeleton-card {
            background: transparent !important;
            border-color: transparent !important;
            box-shadow: none !important;
            padding-inline: 0.25rem;
        }
        .fi-insights-card[data-padding="none"] .fi-insights-skeleton--stat .fi-insights-skeleton-card {
            padding: 0.85rem 1rem;
        }
        .fi-insights-card[data-radius="sharp"] .fi-insights-skeleton-card {
            border-radius: 0.25rem;
        }
        .fi-insights-card[data-radius="soft"] .fi-insights-skeleton-card {
            border-radius: 1.35rem;
        }
        .fi-insights-skel-stack {
            display: flex;
            flex-direction: column;
        }
        .fi-insights-skel-row {
            display: flex;
            align-items: center;
        }
        .fi-insights-skel-between {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }
        .fi-insights-skel-bar,
        .fi-insights-skel-donut {
            display: block;
            border-radius: 0.35rem;
            background: linear-gradient(
                100deg,
                color-mix(in srgb, currentColor 8%, transparent) 20%,
                color-mix(in srgb, currentColor 15%, transparent) 42%,
                color-mix(in srgb, currentColor 8%, transparent) 64%
            );
            background-size: 240% 100%;
            animation: fi-insights-shimmer 1.45s ease-in-out infinite;
        }
        .dark .fi-insights-skel-bar,
        .dark .fi-insights-skel-donut {
            background: linear-gradient(
                100deg,
                rgb(255 255 255 / 0.06) 20%,
                rgb(255 255 255 / 0.13) 42%,
                rgb(255 255 255 / 0.06) 64%
            );
            background-size: 240% 100%;
        }
        .fi-insights-skel-chart-area {
            height: 12.75rem;
        }
        .fi-insights-skeleton--compact .fi-insights-skel-chart-area {
            height: 9.5rem;
        }
        .fi-insights-skeleton--tall .fi-insights-skel-chart-area {
            height: 17.5rem;
        }
        .fi-insights-skel-bars {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            align-items: end;
            gap: 0.65rem;
            padding: 0.5rem 0.25rem 0;
        }
        .fi-insights-skel-col {
            width: 100%;
            border-radius: 0.35rem 0.35rem 0.15rem 0.15rem;
        }
        .fi-insights-skel-donut-wrap {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 1rem;
            padding: 0.5rem 0;
        }
        .fi-insights-skel-donut {
            width: 10.5rem;
            height: 10.5rem;
            border-radius: 9999px;
            -webkit-mask: radial-gradient(farthest-side, transparent 58%, #000 59%);
            mask: radial-gradient(farthest-side, transparent 58%, #000 59%);
        }
        .fi-insights-skel-mini-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.65rem;
        }
        .fi-insights-skel-mini-card {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            padding: 0.85rem;
            border-radius: 0.65rem;
            border: 1px solid color-mix(in srgb, currentColor 9%, transparent);
            background: color-mix(in srgb, currentColor 2.5%, transparent);
        }
        .fi-insights-skel-table {
            display: flex;
            flex-direction: column;
            gap: 0.1rem;
        }
        .fi-insights-skel-tr {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.65rem 0.15rem;
            border-top: 1px solid color-mix(in srgb, currentColor 8%, transparent);
        }
        .fi-insights-skel-tr--head {
            border-top: 0;
            padding-top: 0.25rem;
            padding-bottom: 0.5rem;
            opacity: 0.72;
        }
        @keyframes fi-insights-shimmer {
            0% { background-position: 120% 0; }
            100% { background-position: -120% 0; }
        }
        @media (prefers-reduced-motion: reduce) {
            .fi-insights-skel-bar,
            .fi-insights-skel-donut {
                animation: none;
            }
        }
    </style>
</x-filament-panels::page>
