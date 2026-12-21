@props(['livewire', 'table'])

@php
    $view = $livewire->view;
    $viewLabels = $livewire->viewLabels;
    $currentViewLabel = $viewLabels[$view] ?? $viewLabels['all'];
    $defaultViewKey = $livewire->defaultViewKey;
    $activeFilters = $livewire->activeFilters;
    $filterDefinitions = collect($table->filters)
        ->map(fn ($filter) => [
            'label' => $filter->label,
            'icon' => $filter->icon,
            'isDate' => $filter->isDate(),
            'isNumber' => $filter->isNumber(),
            'isText' => $filter->isText(),
            'isSearchable' => $filter->isSearchable(),
            'operators' => $filter->operators(),
            // A filter that searches its options on the server only needs the labels of the chosen values here.
            'options' => $filter->isSearchable()
                ? $filter->labelsFor($table->query(), $activeFilters[$filter->key]['values'] ?? [])
                : $table->filterOptions($filter->key),
        ])
        ->all();
    $appliedFilters = array_filter(
        $activeFilters,
        fn (array $filter, string $key): bool => $filter['values'] !== [] || $table->filters[$key]->isValueless($filter['operator']),
        ARRAY_FILTER_USE_BOTH,
    );
    $datePresets = ErsanSerkan\DataTable\Filter::datePresets();
    $visibleColumns = $livewire->visibleColumns;
    $currentSort = $livewire->currentSort;
    $currentDirection = $livewire->currentDirection;
    $activeToggles = $livewire->toggles;
    // The floating panels and their rows are drawn like the list of a Flux select.
    $floatingPanel = 'fixed z-40 overflow-y-auto rounded-lg border border-zinc-200 bg-white p-[.3125rem] shadow-xs dark:border-zinc-600 dark:bg-zinc-700';
    $optionRow = 'flex w-full cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-start text-sm font-medium text-zinc-800 outline-none hover:bg-zinc-100 focus-visible:bg-zinc-100 dark:text-white dark:hover:bg-zinc-600 dark:focus-visible:bg-zinc-600';
    $emptyRow = 'px-2 py-1.5 text-sm font-medium text-zinc-500 dark:text-zinc-300';
    $panelDivider = '-mx-[.3125rem] my-[.3125rem] border-t border-zinc-200 dark:border-zinc-600';
@endphp

{{-- Views, search, filters, sort and columns, save --}}
<div
    x-data="dataTableFilterBar"
    class="mb-2 rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900"
    x-on:scroll.window.capture="place()"
    x-on:resize.window="place()"
    x-on:click="if (! $event.target.closest('[data-filter-panel], [data-filter-trigger]')) close()"
    x-on:click.outside="close()"
    x-on:keydown.escape="close()"
>
{{-- Views as tabs, for a table that asks for them. A narrow screen keeps the menu below. --}}
@if ($table->hasViewTabs)
    <div
        class="hidden items-center gap-1 border-b border-zinc-200 px-1.5 sm:flex dark:border-zinc-700 [&_div:has(+ui-tabs-scroll-area)]:hidden"
        {{-- The counts load once the page is drawn, and again after an action emptied them. --}}
        @if ($table->hasViewCounts) x-effect="Object.keys($wire.viewCounts).length === 0 && $wire.loadViewCounts()" @endif
    >
        {{--
            Flux keeps the selected tab on the page and reads the server's choice only once, so a view the
            server picks (the "All" view after a delete) is selected here too, then scrolled into sight.
        --}}
        <div class="min-w-0 flex-1" x-effect="let view = $wire.view; $nextTick(() => { $el.querySelector('ui-tab-group')?.selectPanel('view-tab-' + view); $el.querySelector('[data-selected]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' }) })">
            {{-- Flux looks for a tab's group and panel whenever the tabs change, so each view gets an empty one. --}}
            <flux:tab.group>
            {{--
                A view is its name with its count beside it as a plain, fainter number. The selected one
                is a soft grey pill with darker text, instead of Flux's line under the tab.
            --}}
            <flux:tabs scrollable scrollable:fade scrollable:scrollbar="hide" aria-label="{{ __('Views') }}" wire:sort="reorderView" wire:sort:config="{ delay: 200, delayOnTouchOnly: true }" class="h-9! items-center gap-0.5! border-b-0!">
                @foreach ($viewLabels as $viewKey => $viewLabel)
                    <flux:tab
                        :name="'view-tab-'.$viewKey"
                        :selected="$view === (string) $viewKey"
                        :accent="false"
                        wire:click="selectView('{{ $viewKey }}')"
                        wire:key="view-tab-{{ $viewKey }}"
                        wire:sort:item="{{ $viewKey }}"
                        class="mb-0! h-7 gap-1.5! rounded-md border-b-0! px-2.5! text-[13px]! font-normal! text-zinc-500! hover:bg-zinc-100 hover:text-zinc-800! data-selected:bg-zinc-200/80 data-selected:font-medium! data-selected:text-zinc-900! dark:text-zinc-400! dark:hover:bg-white/5 dark:hover:text-white! dark:data-selected:bg-white/10 dark:data-selected:text-white!"
                    >
                        <span class="max-w-40 truncate">{{ $viewLabel }}</span>

                        @if ($defaultViewKey === (string) $viewKey)
                            <flux:icon name="star" variant="micro" class="size-3.5 text-amber-500" aria-label="{{ __('Default view') }}" />
                        @endif

                        @if ($table->hasViewCounts)
                            @if (isset($livewire->viewCounts[(string) $viewKey]))
                                <span class="min-w-6 text-start text-xs font-normal text-zinc-400 tabular-nums in-data-selected:text-zinc-600 dark:text-zinc-500 dark:in-data-selected:text-zinc-400">{{ $livewire->viewCounts[(string) $viewKey] }}</span>
                            @else
                                {{-- Holds the number's place until the counts arrive: a count is at least this wide, so nothing moves. --}}
                                <flux:skeleton animate="shimmer" class="h-3 w-6 rounded-sm" />
                            @endif
                        @endif
                    </flux:tab>
                @endforeach
            </flux:tabs>

            @foreach ($viewLabels as $viewKey => $viewLabel)
                <flux:tab.panel wire:key="view-panel-{{ $viewKey }}" :name="'view-tab-'.$viewKey" class="hidden! p-0!" />
            @endforeach
            </flux:tab.group>
        </div>

        <flux:dropdown align="end">
            <flux:button icon:variant="outline" size="sm" variant="ghost" class="!rounded-[10px]" icon="ellipsis-horizontal" aria-label="{{ __('View actions') }}" title="{{ __('View actions') }}" />

            <flux:menu class="min-w-[11rem]">
                @if ($livewire->isEditableView)
                    <flux:menu.item
                        icon="pencil"
                        icon:variant="outline"
                        data-name="{{ $currentViewLabel }}"
                        x-on:click="$wire.viewName = $el.dataset.name; $flux.modal('data-table-rename-view').show()"
                    >{{ __('Rename view') }}</flux:menu.item>
                @endif

                @if ($view !== 'all')
                    <flux:menu.item
                        icon="star"
                        icon:variant="outline"
                        wire:click="toggleDefaultView"
                    >{{ $livewire->isOwnDefaultView() ? __('Remove default') : __('Set as default') }}</flux:menu.item>
                @endif

                <flux:menu.item
                    icon="square-2-stack"
                    icon:variant="outline"
                    data-name="{{ __('Copy of :name', ['name' => $currentViewLabel]) }}"
                    x-on:click="$wire.viewName = $el.dataset.name; $flux.modal('data-table-save-view').show()"
                >{{ __('Duplicate view') }}</flux:menu.item>

                @if ($livewire->isEditableView)
                    <flux:menu.item
                        icon="trash"
                        icon:variant="outline"
                        variant="danger"
                        x-on:click="$flux.modal('data-table-delete-view').show()"
                    >{{ __('Delete view') }}</flux:menu.item>
                @endif
            </flux:menu>
        </flux:dropdown>

        <flux:button
            icon:variant="outline"
            size="sm"
            variant="ghost"
            class="!rounded-[10px]"
            icon="plus"
            x-on:click="$wire.viewName = ''; $flux.modal('data-table-save-view').show()"
            aria-label="{{ __('Save as new view') }}"
            title="{{ __('Save as new view') }}"
        />
    </div>
@endif

<div class="flex items-center gap-1 px-[3px] py-0.5">
    {{-- The records of each view are only counted once the menu is opened. --}}
    <div @class(['sm:hidden' => $table->hasViewTabs])>
    <flux:dropdown>
            <flux:button
                icon:variant="outline"
                size="sm"
                variant="ghost"
                class="!rounded-[10px]"
                icon:trailing="chevron-up-down"
                aria-label="{{ __('Views') }}"
                x-on:click="{{ $table->hasViewCounts ? '$wire.loadViewCounts()' : 'null' }}"
            >
                <span class="max-w-32 truncate">{{ $currentViewLabel }}</span>
            </flux:button>
        <flux:menu class="min-w-[14rem]">

        <flux:menu.radio.group wire:sort="reorderView" wire:sort:config="{ delay: 200, delayOnTouchOnly: true }">
            @foreach ($viewLabels as $viewKey => $viewLabel)
                @php($isCurrentView = $view === (string) $viewKey)

                <div wire:key="view-{{ $viewKey }}" class="flex items-center gap-1" wire:sort:item="{{ $viewKey }}">
                    <flux:menu.radio class="min-w-0 flex-1" wire:click="selectView('{{ $viewKey }}')" :checked="$isCurrentView">
                        {{ $viewLabel }}

                        @if ($defaultViewKey === (string) $viewKey)
                            <flux:icon name="star" variant="micro" class="ms-1 inline size-3.5 text-amber-500" aria-label="{{ __('Default view') }}" />
                        @endif

                        @if (isset($livewire->viewCounts[(string) $viewKey]))
                            <span class="ms-1.5 inline-flex h-[18px] min-w-[30px] items-center justify-center rounded-full bg-zinc-100 px-1.5 text-[11px] leading-none font-medium text-zinc-600 tabular-nums dark:bg-zinc-700 dark:text-zinc-300">{{ $livewire->viewCounts[(string) $viewKey] }}</span>
                        @elseif ($table->hasViewCounts)
                            <flux:skeleton animate="shimmer" class="ms-1.5 inline-block h-[18px] w-[30px] rounded-full align-middle" />
                        @endif
                    </flux:menu.radio>

                    {{-- Actions for the selected view live behind its three dots --}}
                    @if ($isCurrentView)
                        <ui-submenu data-flux-menu-submenu>
                            <flux:menu.item class="w-auto! px-1.5!" aria-label="{{ __('View actions') }}">
                                <flux:icon name="ellipsis-horizontal" class="size-4" />
                            </flux:menu.item>

                            <flux:menu class="min-w-[11rem]">
                                @if ($livewire->isEditableView)
                                    <flux:menu.item
                                        icon="pencil"
                                        icon:variant="outline"
                                        data-name="{{ $viewLabel }}"
                                        x-on:click="$wire.viewName = $el.dataset.name; $flux.modal('data-table-rename-view').show()"
                                    >{{ __('Rename view') }}</flux:menu.item>
                                @endif

                                @if ($view !== 'all')
                                    <flux:menu.item
                                        icon="star"
                                        icon:variant="outline"
                                        wire:click="toggleDefaultView"
                                    >{{ $livewire->isOwnDefaultView() ? __('Remove default') : __('Set as default') }}</flux:menu.item>
                                @endif

                                <flux:menu.item
                                    icon="square-2-stack"
                                    icon:variant="outline"
                                    data-name="{{ __('Copy of :name', ['name' => $viewLabel]) }}"
                                    x-on:click="$wire.viewName = $el.dataset.name; $flux.modal('data-table-save-view').show()"
                                >{{ __('Duplicate view') }}</flux:menu.item>

                                @if ($livewire->isEditableView)
                                    <flux:menu.item
                                        icon="trash"
                                        icon:variant="outline"
                                        variant="danger"
                                        class="text-red-600! dark:text-red-400! **:data-flux-menu-item-icon:text-red-600! dark:**:data-flux-menu-item-icon:text-red-400!"
                                        x-on:click="$flux.modal('data-table-delete-view').show()"
                                    >{{ __('Delete view') }}</flux:menu.item>
                                @endif
                            </flux:menu>
                        </ui-submenu>
                    @endif
                </div>
            @endforeach
        </flux:menu.radio.group>
    </flux:menu>
</flux:dropdown>
    </div>

    {{--
        The search box sits flush in the toolbar: a Flux input without its own border, shadow or background,
        and without a focus ring, whether that is the browser's outline or one the app gives its Flux fields.
    --}}
    <flux:input
        size="sm"
        icon="magnifying-glass"
        clearable
        :loading="false"
        wire:model.live.debounce.300ms="search"
        placeholder="{{ __($table->searchPlaceholder) }}"
        aria-label="{{ __($table->searchPlaceholder) }}"
        autocomplete="off"
        class="min-w-0 flex-1"
        class:input="!border-transparent !bg-transparent !shadow-none focus:!ring-0 focus:!ring-offset-0 focus:!outline-none"
    />

    <div class="flex items-center gap-0.5">
        {{--
            Reset and save come first so the filter and column buttons never move when they appear.
            A narrow screen only keeps the filter button, and has everything else in a menu after it.
        --}}
        @if ($livewire->isModified)
            <div class="contents max-sm:hidden">
            @if ($livewire->isEditableView)
                <flux:dropdown align="end">
                        <flux:button icon:variant="outline" size="sm" variant="ghost" class="!rounded-[10px]" icon:trailing="chevron-down">{{ __('Save') }}</flux:button>
                    <flux:menu class="min-w-[12rem]">

                    <flux:menu.item wire:click="updateView">{{ __('Update view') }}</flux:menu.item>
                    <flux:menu.item x-on:click="$wire.viewName = ''; $flux.modal('data-table-save-view').show()">
                        {{ __('Save as new view') }}
                    </flux:menu.item>
                </flux:menu>
            </flux:dropdown>
            @else
                <flux:button size="sm" variant="ghost" class="!rounded-[10px]" x-on:click="$wire.viewName = ''; $flux.modal('data-table-save-view').show()">
                    {{ __('Save') }}
                </flux:button>
            @endif

            <flux:button icon:variant="outline" size="sm" variant="ghost" class="!rounded-[10px]" icon="arrow-uturn-left" wire:click="resetView" aria-label="{{ __('Reset view') }}" title="{{ __('Reset view') }}" />
            </div>
        @endif

        @if ($table->filters !== [])
            <flux:button
                icon:variant="outline"
                size="sm"
                variant="ghost"
                icon="list-filter"
                class="!rounded-[10px]"
                data-filter-trigger
                data-filter-anchor="menu"
                x-on:click="toggle('menu')"
                aria-label="{{ __('Add filter') }}"
                title="{{ __('Add filter') }}"
            />
        @endif

        @if ($table->exportName !== null)
            @php($exportFormat = $table->exportFormat())
            @php($exportCount = $livewire->records->total())
            {{-- With a menu of formats the button names none; a single format is named, unless exportable(using:) gave it no name. --}}
            @php($exportLabel = match (true) {
                $table->hasExportFormatMenu() || $exportFormat->label === null => __('Export :count results', ['count' => $exportCount]),
                $exportFormat->isCsv() && $exportFormat->label === 'CSV' => __('Export :count results as CSV', ['count' => $exportCount]),
                default => __('Export :count results as :format', ['count' => $exportCount, 'format' => $exportFormat->label]),
            })

            @if ($table->hasExportFormatMenu())
                <flux:dropdown align="end" class="max-sm:hidden">
                    <flux:button
                        icon:variant="outline"
                        size="sm"
                        variant="ghost"
                        icon="arrow-down-tray"
                        class="!rounded-[10px]"
                        aria-label="{{ $exportLabel }}"
                        title="{{ $exportLabel }}"
                    />

                    <flux:menu class="min-w-[11rem]">
                        <flux:menu.heading>{{ $exportLabel }}</flux:menu.heading>

                        @foreach ($table->exportFormats as $format)
                            <flux:menu.item wire:key="export-{{ $format->key }}" wire:click="export({{ Js::from($format->key) }})">{{ $format->label }}</flux:menu.item>
                        @endforeach
                    </flux:menu>
                </flux:dropdown>
            @else
                <flux:button
                    icon:variant="outline"
                    size="sm"
                    variant="ghost"
                    icon="arrow-down-tray"
                    class="!rounded-[10px] max-sm:hidden"
                    wire:click="export"
                    aria-label="{{ $exportLabel }}"
                    title="{{ $exportLabel }}"
                />
            @endif
        @endif

        <flux:dropdown align="end">
                {{-- On a narrow screen the button takes no room and the menu presses it, so the panel still has something to hang on. --}}
                <flux:button icon:variant="outline" size="sm" variant="ghost" class="!rounded-[10px] max-sm:invisible max-sm:!w-0 max-sm:!p-0" icon="view-columns" x-ref="columnsButton" aria-label="{{ __('Sort and edit columns') }}" title="{{ __('Sort and edit columns') }}" />
            <flux:popover class="w-64 px-1.5 pt-3 pb-2 text-[13px]">

            @if ($table->sorts !== [])
                @php($activeSort = $table->sorts[$currentSort] ?? null)

                <div class="flex h-8 items-center gap-1.5 px-2">
                    <span class="flex-1">{{ __('Sort by') }}</span>

                    {{-- The direction has its own button; the menu only picks what to sort by. --}}
                    @if ($activeSort)
                        <flux:button
                            variant="ghost"
                            size="xs"
                            icon:variant="outline"
                            :icon="$currentDirection === 'asc' ? 'bars-arrow-up' : 'bars-arrow-down'"
                            wire:click="sort('{{ $currentSort }}', '{{ $currentDirection === 'asc' ? 'desc' : 'asc' }}')"
                            aria-label="{{ $activeSort->directionLabel($currentDirection) }}"
                            title="{{ $activeSort->directionLabel($currentDirection) }}"
                        />
                    @endif

                    <flux:dropdown align="end">
                        <button
                            type="button"
                            aria-haspopup="menu"
                            class="flex h-7 min-w-28 cursor-pointer items-center justify-between gap-2 rounded-lg border border-zinc-300 bg-white px-2 font-medium outline-sky-600 hover:bg-zinc-50 focus-visible:outline-2 dark:border-zinc-600 dark:bg-zinc-800 dark:hover:bg-zinc-700"
                        >
                            {{ $activeSort->label ?? '' }}
                            <flux:icon name="chevron-down" class="size-3.5 text-zinc-500" />
                        </button>

                        <flux:menu class="min-w-[11rem]">
                            @foreach ($table->sorts as $sortKey => $sort)
                                <flux:menu.item
                                    wire:key="sort-{{ $sortKey }}"
                                    wire:click="sort('{{ $sortKey }}', '{{ $currentDirection }}')"
                                    role="menuitemradio"
                                    aria-checked="{{ $currentSort === $sortKey ? 'true' : 'false' }}"
                                >
                                    {{ $sort->label }}

                                    @if ($currentSort === $sortKey)
                                        <x-slot:suffix>
                                            <flux:icon name="check" class="ms-auto size-4" />
                                        </x-slot:suffix>
                                    @endif
                                </flux:menu.item>
                            @endforeach
                        </flux:menu>
                    </flux:dropdown>
                </div>
            @endif

            @if ($table->groups !== [])
                @php($currentGroup = $livewire->currentGroup)

                <div class="flex h-8 items-center gap-1.5 px-2">
                    <span class="flex-1">{{ __('Group by') }}</span>

                    {{-- Like the sort's direction, folding every group has its own button. --}}
                    @if ($currentGroup !== '')
                        <flux:button
                            variant="ghost"
                            size="xs"
                            square
                            data-collapse="{{ __('Collapse all groups') }}"
                            data-expand="{{ __('Expand all groups') }}"
                            x-on:click="$store.dataTableGroups.toggleAll({{ Js::from($table->key) }})"
                            x-bind:aria-label="$store.dataTableGroups.allCollapsed({{ Js::from($table->key) }}) ? $el.dataset.expand : $el.dataset.collapse"
                            x-bind:title="$store.dataTableGroups.allCollapsed({{ Js::from($table->key) }}) ? $el.dataset.expand : $el.dataset.collapse"
                            x-bind:aria-expanded="! $store.dataTableGroups.allCollapsed({{ Js::from($table->key) }})"
                        >
                            <flux:icon name="chevrons-down-up" class="size-4" x-show="! $store.dataTableGroups.allCollapsed({{ Js::from($table->key) }})" />
                            <flux:icon name="chevrons-up-down" class="size-4" x-show="$store.dataTableGroups.allCollapsed({{ Js::from($table->key) }})" x-cloak />
                        </flux:button>
                    @endif

                    <flux:dropdown align="end">
                        <button
                            type="button"
                            aria-haspopup="menu"
                            class="flex h-7 min-w-28 cursor-pointer items-center justify-between gap-2 rounded-lg border border-zinc-300 bg-white px-2 font-medium outline-sky-600 hover:bg-zinc-50 focus-visible:outline-2 dark:border-zinc-600 dark:bg-zinc-800 dark:hover:bg-zinc-700"
                        >
                            {{ $table->groups[$currentGroup]->label ?? __('None') }}
                            <flux:icon name="chevron-down" class="size-3.5 text-zinc-500" />
                        </button>

                        <flux:menu class="min-w-[11rem]">
                            @foreach (['' => __('None'), ...array_map(fn ($group) => $group->label, $table->groups)] as $groupKey => $groupLabel)
                                <flux:menu.item
                                    wire:key="group-{{ $groupKey ?: 'none' }}"
                                    wire:click="setGroup('{{ $groupKey }}')"
                                    role="menuitemradio"
                                    aria-checked="{{ $currentGroup === (string) $groupKey ? 'true' : 'false' }}"
                                >
                                    {{ $groupLabel }}

                                    @if ($currentGroup === (string) $groupKey)
                                        <x-slot:suffix>
                                            <flux:icon name="check" class="ms-auto size-4" />
                                        </x-slot:suffix>
                                    @endif
                                </flux:menu.item>
                            @endforeach
                        </flux:menu>
                    </flux:dropdown>
                </div>
            @endif

            @if ($table->hasTrash)
                @php($currentTrash = $livewire->currentTrash)
                @php($trashLabels = ['hide' => __('Hide'), 'with' => __('Show'), 'only' => __('Only deleted')])

                <div class="flex h-8 items-center gap-1.5 px-2">
                    <span class="flex-1">{{ __('Deleted') }}</span>

                    <flux:dropdown align="end">
                        <button
                            type="button"
                            aria-haspopup="menu"
                            class="flex h-7 min-w-28 cursor-pointer items-center justify-between gap-2 rounded-lg border border-zinc-300 bg-white px-2 font-medium outline-sky-600 hover:bg-zinc-50 focus-visible:outline-2 dark:border-zinc-600 dark:bg-zinc-800 dark:hover:bg-zinc-700"
                        >
                            {{ $trashLabels[$currentTrash] }}
                            <flux:icon name="chevron-down" class="size-3.5 text-zinc-500" />
                        </button>

                        <flux:menu class="min-w-[11rem]">
                            @foreach ($trashLabels as $trashKey => $trashLabel)
                                <flux:menu.item
                                    wire:key="trash-{{ $trashKey }}"
                                    wire:click="setTrash('{{ $trashKey }}')"
                                    role="menuitemradio"
                                    aria-checked="{{ $currentTrash === $trashKey ? 'true' : 'false' }}"
                                >
                                    {{ $trashLabel }}

                                    @if ($currentTrash === $trashKey)
                                        <x-slot:suffix>
                                            <flux:icon name="check" class="ms-auto size-4" />
                                        </x-slot:suffix>
                                    @endif
                                </flux:menu.item>
                            @endforeach
                        </flux:menu>
                    </flux:dropdown>
                </div>
            @endif

            @if ($table->hasDensity)
                @php($currentDensity = $livewire->currentDensity)

                <div class="flex h-8 items-center gap-1.5 px-2">
                    <span class="flex-1">{{ __('Density') }}</span>

                    <div class="flex items-center gap-0.5" role="radiogroup" aria-label="{{ __('Density') }}">
                        @foreach (['compact' => ['bars-4', __('Compact')], 'default' => ['bars-3', __('Default')], 'comfortable' => ['bars-2', __('Comfortable')]] as $densityKey => [$densityIcon, $densityLabel])
                            <flux:button
                                wire:key="density-{{ $densityKey }}"
                                size="xs"
                                icon:variant="outline"
                                :variant="$currentDensity === $densityKey ? 'filled' : 'ghost'"
                                :icon="$densityIcon"
                                wire:click="setDensity('{{ $densityKey }}')"
                                role="radio"
                                aria-checked="{{ $currentDensity === $densityKey ? 'true' : 'false' }}"
                                aria-label="{{ $densityLabel }}"
                                title="{{ $densityLabel }}"
                            />
                        @endforeach
                    </div>
                </div>
            @endif

            @foreach ($table->toggles as $toggle)
                <div wire:key="toggle-{{ $toggle->key }}" class="flex h-8 items-center gap-2 px-2">
                    <span class="flex-1">{{ $toggle->label }}</span>
                    <flux:switch
                        wire:click="toggleSwitch('{{ $toggle->key }}')"
                        :checked="in_array($toggle->key, $activeToggles, true)"
                        aria-label="{{ $toggle->label }}"
                    />
                </div>
            @endforeach

            {{-- The line sets the columns apart from the settings above them, when there are any. --}}
            @if ($table->sorts !== [] || $table->groups !== [] || $table->hasTrash || $table->hasDensity || $table->toggles !== [])
                <div class="-mx-1.5 my-2 border-t border-zinc-200 dark:border-zinc-700"></div>
            @endif

            @php($allColumnsVisible = array_diff($livewire->orderedColumns, $visibleColumns) === [])

            <div class="flex items-center gap-2 px-2 py-1 text-xs text-zinc-500 dark:text-zinc-400">
                <span class="min-w-0 flex-1">{{ __('Columns') }}</span>
                <button
                    type="button"
                    wire:click="toggleAllColumns"
                    class="-me-0.5 cursor-pointer rounded p-0.5 outline-sky-600 hover:bg-zinc-200 focus-visible:outline-2 dark:hover:bg-zinc-600"
                    aria-label="{{ $allColumnsVisible ? __('Hide all columns') : __('Show all columns') }}"
                >
                    <flux:icon :name="$allColumnsVisible ? 'eye' : 'eye-slash'" class="size-4" />
                </button>
            </div>

            <div wire:sort="reorderColumn">
                @foreach ($livewire->orderedColumns as $column)
                    @php($isVisible = in_array($column, $visibleColumns, true))

                    <div
                        wire:key="column-{{ $column }}"
                        wire:sort:item="{{ $column }}"
                        @class([
                            'flex items-center gap-2 rounded-lg px-2 py-1 hover:bg-zinc-100 dark:hover:bg-zinc-700',
                            'text-zinc-400 dark:text-zinc-400' => ! $isVisible,
                        ])
                    >
                        <span wire:sort:handle class="cursor-grab text-zinc-400 active:cursor-grabbing">
                            <flux:icon name="grip-vertical" class="size-4" />
                        </span>
                        <span class="min-w-0 flex-1 select-none">
                            {{ $table->columns[$column]->label }}
                        </span>
                        <button
                            type="button"
                            wire:sort:ignore
                            wire:click="toggleColumn('{{ $column }}')"
                            class="-me-0.5 cursor-pointer rounded p-0.5 outline-sky-600 hover:bg-zinc-200 focus-visible:outline-2 dark:hover:bg-zinc-600"
                            aria-label="{{ $isVisible ? __('Hide :column', ['column' => $table->columns[$column]->label]) : __('Show :column', ['column' => $table->columns[$column]->label]) }}"
                        >
                            <flux:icon :name="$isVisible ? 'eye' : 'eye-slash'" class="size-4" />
                        </button>
                    </div>
                @endforeach
            </div>
        </flux:popover>
    </flux:dropdown>

        {{-- Actions for the table as a whole: the others in a menu, or as a button when there is only one, then the primary ones. --}}
        @php($headerMenuActions = array_filter($table->headerActions, fn ($action) => ! $action->isPrimary))
        @php($headerButtons = [...(count($headerMenuActions) === 1 ? $headerMenuActions : []), ...array_filter($table->headerActions, fn ($action) => $action->isPrimary)])

        <div class="contents max-sm:hidden">
        @if (count($headerMenuActions) > 1)
            <flux:dropdown align="end">
                <flux:button icon:variant="outline" size="sm" variant="ghost" class="!rounded-[10px]" icon="ellipsis-horizontal" aria-label="{{ __('More actions') }}" title="{{ __('More actions') }}" />

                <flux:menu class="min-w-[12rem]">
                    @foreach ($headerMenuActions as $action)
                        @if ($action->hasSeparatorBefore && ! $loop->first)
                            <flux:menu.separator />
                        @endif

                        <flux:menu.item
                            wire:key="header-{{ $action->key }}"
                            icon:variant="outline"
                            :icon="$action->icon"
                            :variant="$action->isDanger ? 'danger' : 'default'"
                            :href="$action->url"
                            data-scope="header"
                            data-key="{{ $action->key }}"
                            data-modal="{{ $action->modal }}"
                            data-confirm-title="{{ $action->confirmTitle }}"
                            data-confirm-message="{{ $action->confirmMessage }}"
                            x-on:click="runAction($el)"
                        >{{ $action->label }}</flux:menu.item>
                    @endforeach
                </flux:menu>
            </flux:dropdown>
        @endif

        @foreach ($headerButtons as $action)
            <flux:button
                wire:key="header-{{ $action->key }}"
                icon:variant="outline"
                size="sm"
                :variant="match (true) {
                    $action->isPrimary && $action->isDanger => 'danger',
                    $action->isPrimary => 'primary',
                    default => 'ghost',
                }"
                :icon="$action->icon"
                :href="$action->url"
                @class([
                    '!rounded-[10px]',
                    '!text-red-600 hover:!bg-red-600/10 dark:!text-red-400 dark:hover:!bg-red-400/15' => $action->isDanger && ! $action->isPrimary,
                ])
                data-scope="header"
                data-key="{{ $action->key }}"
                data-modal="{{ $action->modal }}"
                data-confirm-title="{{ $action->confirmTitle }}"
                data-confirm-message="{{ $action->confirmMessage }}"
                x-on:click="runAction($el)"
                title="{{ $action->label }}"
            >
                {{-- On a narrow screen only the icon is left, and the label moves to the tooltip. --}}
                <span @class(['max-sm:sr-only' => $action->icon !== null])>{{ $action->label }}</span>
            </flux:button>
        @endforeach
        </div>

        {{-- The narrow screen's menu: saving and resetting the view, the export, the columns and the table's actions. --}}
        <div class="sm:hidden">
            <flux:dropdown align="end">
                <flux:button icon:variant="outline" size="sm" variant="ghost" class="!rounded-[10px]" icon="ellipsis-horizontal" aria-label="{{ __('More actions') }}" title="{{ __('More actions') }}" />

                <flux:menu class="min-w-[13rem]">
                    @if ($livewire->isModified)
                        @if ($livewire->isEditableView)
                            <flux:menu.item icon="check" icon:variant="outline" wire:click="updateView">{{ __('Update view') }}</flux:menu.item>
                        @endif

                        <flux:menu.item icon="plus" icon:variant="outline" x-on:click="$wire.viewName = ''; $flux.modal('data-table-save-view').show()">
                            {{ __('Save as new view') }}
                        </flux:menu.item>

                        <flux:menu.item icon="arrow-uturn-left" icon:variant="outline" wire:click="resetView">{{ __('Reset view') }}</flux:menu.item>

                        <flux:menu.separator />
                    @endif

                    @if ($table->exportName !== null && $table->hasExportFormatMenu())
                        <flux:menu.submenu icon="arrow-down-tray" icon:variant="outline" :heading="$exportLabel">
                            @foreach ($table->exportFormats as $format)
                                <flux:menu.item wire:key="export-narrow-{{ $format->key }}" wire:click="export({{ Js::from($format->key) }})">{{ $format->label }}</flux:menu.item>
                            @endforeach
                        </flux:menu.submenu>
                    @elseif ($table->exportName !== null)
                        <flux:menu.item icon="arrow-down-tray" icon:variant="outline" wire:click="export">{{ $exportLabel }}</flux:menu.item>
                    @endif

                    {{-- Pressed a moment later, once the click that closes this menu is over. --}}
                    <flux:menu.item icon="view-columns" icon:variant="outline" x-on:click="setTimeout(() => $refs.columnsButton.click(), 50)">
                        {{ __('Sort and edit columns') }}
                    </flux:menu.item>

                    @if ($table->headerActions !== [])
                        <flux:menu.separator />

                        @foreach ($table->headerActions as $action)
                            <flux:menu.item
                                wire:key="header-narrow-{{ $action->key }}"
                                icon:variant="outline"
                                :icon="$action->icon"
                                :variant="$action->isDanger ? 'danger' : 'default'"
                                :href="$action->url"
                                data-scope="header"
                                data-key="{{ $action->key }}"
                                data-modal="{{ $action->modal }}"
                                data-confirm-title="{{ $action->confirmTitle }}"
                                data-confirm-message="{{ $action->confirmMessage }}"
                                x-on:click="runAction($el)"
                            >{{ $action->label }}</flux:menu.item>
                        @endforeach
                    @endif
                </flux:menu>
            </flux:dropdown>
        </div>
    </div>
</div>

{{-- Applied filters: property, operator, values, remove --}}
@if ($appliedFilters !== [])
    <div class="flex flex-wrap items-center gap-1.5 rounded-b-xl border-t border-zinc-200 bg-zinc-50 px-2 py-1.5 dark:border-zinc-700 dark:bg-zinc-800/50">
        {{-- With more than one filter, choose whether a record must match all of them or any one. --}}
        @if (count($appliedFilters) > 1)
            @php($currentMatch = $livewire->currentMatch)
            @php($matchLabels = ['all' => __('Match all'), 'any' => __('Match any')])

            <flux:dropdown>
                <button
                    type="button"
                    class="flex h-6 cursor-pointer items-center gap-1 rounded-md px-1.5 text-xs font-medium text-zinc-600 outline-sky-600 hover:bg-zinc-200 hover:text-zinc-900 focus-visible:outline-2 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                >
                    {{ $matchLabels[$currentMatch] }}
                    <flux:icon name="chevron-down" class="size-3" />
                </button>

                <flux:menu class="min-w-[10rem]">
                    <flux:menu.radio.group>
                        @foreach ($matchLabels as $matchKey => $matchLabel)
                            <flux:menu.radio
                                wire:key="match-{{ $matchKey }}"
                                wire:click="setMatch('{{ $matchKey }}')"
                                :checked="$currentMatch === $matchKey"
                            >{{ $matchLabel }}</flux:menu.radio>
                        @endforeach
                    </flux:menu.radio.group>
                </flux:menu>
            </flux:dropdown>
        @endif

        @foreach ($appliedFilters as $filterKey => $filter)
            @php($definition = $filterDefinitions[$filterKey])
            @php($hasManyValues = count($filter['values']) > 1)

            <div
                wire:key="applied-{{ $filterKey }}"
                data-filter-anchor="{{ $filterKey }}"
                class="inline-flex h-6 items-stretch divide-x divide-zinc-200 rounded-md border border-zinc-200 bg-white text-xs whitespace-nowrap dark:divide-zinc-600 dark:border-zinc-600 dark:bg-zinc-800"
            >
                <span class="flex items-center gap-1 px-1.5 font-medium">
                    @if ($definition['icon'])
                        <flux:icon :name="$definition['icon']" class="size-3.5 text-zinc-500" />
                    @endif
                    {{ $definition['label'] }}
                </span>

                @php($operatorLabel = fn (string $operator, string $label): string => $operator === 'is' && $hasManyValues ? __('is any of') : $label)

                @if ($definition['isText'])
                    {{-- A text filter picks its operator in its panel, because some operators take no text. --}}
                    <button
                        type="button"
                        data-filter-trigger
                        x-on:click="toggle('{{ $filterKey }}')"
                        class="cursor-pointer px-1.5 text-zinc-600 outline-sky-600 hover:bg-zinc-100 focus-visible:outline-2 dark:text-zinc-400 dark:hover:bg-zinc-700"
                    >{{ $definition['operators'][$filter['operator']] }}</button>
                @else
                <flux:dropdown class="flex">
                    <button type="button" class="cursor-pointer px-1.5 text-zinc-600 outline-sky-600 hover:bg-zinc-100 focus-visible:outline-2 dark:text-zinc-400 dark:hover:bg-zinc-700">
                        {{ $operatorLabel($filter['operator'], $definition['operators'][$filter['operator']]) }}
                    </button>

                    <flux:menu class="min-w-[9rem]">
                        <flux:menu.radio.group>
                            {{-- Going from "is empty" to an operator that takes a value opens the panel to pick one. --}}
                            @foreach ($definition['operators'] as $operator => $label)
                                <flux:menu.radio
                                    wire:key="operator-{{ $filterKey }}-{{ $operator }}"
                                    data-needs-value="{{ $filter['values'] === [] && ! $table->filters[$filterKey]->isValueless($operator) ? '1' : '' }}"
                                    x-on:click="const needsValue = $el.dataset.needsValue; $wire.setFilterOperator('{{ $filterKey }}', '{{ $operator }}').then(() => needsValue && pickValue('{{ $filterKey }}'))"
                                    :checked="$filter['operator'] === $operator"
                                >{{ $operatorLabel($operator, $label) }}</flux:menu.radio>
                            @endforeach
                        </flux:menu.radio.group>
                    </flux:menu>
                </flux:dropdown>
                @endif

                @if ($filter['values'] !== [])
                <button
                    type="button"
                    data-filter-trigger
                    x-on:click="toggle('{{ $filterKey }}')"
                    class="flex cursor-pointer items-center gap-1 px-1.5 outline-sky-600 hover:bg-zinc-100 focus-visible:outline-2 dark:hover:bg-zinc-700"
                >
                    @if ($definition['isDate'])
                        {{ collect($filter['values'])->unique()->map(fn (string $date) => ErsanSerkan\DataTable\Column::formatDate(Illuminate\Support\Carbon::parse($date)))->join(' – ') }}
                    @elseif ($definition['isNumber'])
                        {{ collect($filter['values'])->unique()->join(' – ') }}
                    @elseif ($definition['isText'])
                        <span class="max-w-48 truncate">{{ $filter['values'][0] }}</span>
                    @else
                        {{ collect($filter['values'])->take(3)->map(fn (string $value) => $definition['options'][$value] ?? $value)->join(', ') }}
                    @endif

                    @if (count($filter['values']) > 3)
                        <span class="text-zinc-500">{{ __('+:count more', ['count' => count($filter['values']) - 3]) }}</span>
                    @endif
                </button>
                @endif

                <button
                    type="button"
                    wire:click="removeFilter('{{ $filterKey }}')"
                    class="flex cursor-pointer items-center rounded-e-md px-1 text-zinc-500 outline-sky-600 hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                    aria-label="{{ __('Remove :filter filter', ['filter' => $definition['label']]) }}"
                >
                    <flux:icon name="x-mark" class="size-3" />
                </button>
            </div>
        @endforeach

        <button
            type="button"
            data-filter-trigger
            x-on:click="toggle('menu', $el)"
            class="flex size-6 cursor-pointer items-center justify-center rounded-md text-zinc-500 outline-sky-600 hover:bg-zinc-200 hover:text-zinc-900 focus-visible:outline-2 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
            aria-label="{{ __('Add filter') }}"
        >
            <flux:icon name="plus" class="size-3.5" />
        </button>
    </div>
@endif

{{-- The list of filters. Pointing at one opens its values beside it. --}}
<div x-show="open === 'menu'" x-cloak wire:ignore.self data-filter-panel="menu" class="{{ $floatingPanel }} w-56">
    <flux:select.search
        :clearable="false"
        x-model="menuTerm"
        x-ref="menuSearch"
        placeholder="{{ __('Add filter...') }}"
        aria-label="{{ __('Add filter') }}"
        autocomplete="off"
    />

    @foreach ($filterDefinitions as $filterKey => $definition)
        <button
            type="button"
            wire:key="filter-menu-{{ $filterKey }}"
            data-label="{{ Str::lower($definition['label']) }}"
            x-show="! menuTerm || $el.dataset.label.includes(menuTerm.toLowerCase())"
            x-on:mouseenter="showValues('{{ $filterKey }}', $el)"
            x-on:click="showValues('{{ $filterKey }}', $el)"
            x-bind:class="sub === '{{ $filterKey }}' && 'bg-zinc-100 dark:bg-zinc-600'"
            class="{{ $optionRow }}"
        >
            <span class="min-w-0 flex-1 truncate">{{ $definition['label'] }}</span>
            <flux:icon name="chevron-right" class="size-3 text-zinc-400" />
        </button>
    @endforeach
</div>

{{-- The values of each filter. The checkbox and the label both pick the value and keep the list open. --}}
@foreach ($filterDefinitions as $filterKey => $definition)
    @php($selectedValues = $activeFilters[$filterKey]['values'] ?? [])

    <div
        wire:key="filter-values-{{ $filterKey }}"
        x-show="isShown('{{ $filterKey }}')"
        x-cloak
        wire:ignore.self
        data-filter-panel="{{ $filterKey }}"
        class="{{ $floatingPanel }} w-60"
    >
        @if ($definition['isDate'])
            {{-- A date filter offers a few ranges, and a date or a range of your own. --}}
            @foreach ($datePresets as $presetLabel => $presetRange)
                <button
                    type="button"
                    wire:key="filter-preset-{{ $filterKey }}-{{ $loop->index }}"
                    wire:click="setFilterDate('{{ $filterKey }}', '{{ $presetRange }}')"
                    x-on:click="close()"
                    class="{{ $optionRow }}"
                >{{ $presetLabel }}</button>
            @endforeach

            <div class="{{ $panelDivider }}"></div>

            @php($isRange = ($activeFilters[$filterKey]['operator'] ?? null) === 'between' && $selectedValues !== [])
            @php($rangeValue = $isRange ? $selectedValues[0].'/'.($selectedValues[1] ?? $selectedValues[0]) : '')
            @php($dateValue = $isRange ? '' : ($selectedValues[0] ?? ''))

            <div class="flex flex-col gap-1.5 px-2 pb-1.5">
                <flux:date-picker
                    size="sm"
                    selectable-header
                    with-today
                    value="{{ $dateValue }}"
                    wire:key="filter-date-{{ $filterKey }}-{{ $dateValue ?: 'none' }}"
                    x-on:change="setDate('{{ $filterKey }}', $event.target.value)"
                    :placeholder="__('Custom date')"
                />

                <flux:date-picker
                    mode="range"
                    size="sm"
                    months="1"
                    selectable-header
                    with-today
                    value="{{ $rangeValue }}"
                    wire:key="filter-range-{{ $filterKey }}-{{ $rangeValue ?: 'none-'.$dateValue }}"
                    x-on:change="setDate('{{ $filterKey }}', $event.target.value)"
                    :placeholder="__('Custom range')"
                />
            </div>
        @elseif ($definition['isNumber'])
            {{-- A number filter compares with a number of your own, or with a range of them. --}}
            @php($numberOperator = $activeFilters[$filterKey]['operator'] ?? array_key_first($definition['operators']))

            <form
                wire:key="filter-number-{{ $filterKey }}-{{ $numberOperator }}-{{ implode('-', $selectedValues) ?: 'none' }}"
                x-data="{
                    operator: {{ Js::from($numberOperator) }},
                    number: {{ Js::from($selectedValues[0] ?? '') }},
                    otherNumber: {{ Js::from($selectedValues[1] ?? '') }},
                    get needsNumber() { return ! ['empty', 'not_empty'].includes(this.operator) },
                }"
                x-on:submit.prevent="needsNumber
                    ? $wire.setFilterNumber('{{ $filterKey }}', operator, String(number ?? ''), String(otherNumber ?? ''))
                    : $wire.setFilterEmpty('{{ $filterKey }}', operator); close()"
                class="flex flex-col gap-1.5 p-1"
            >
                <flux:select size="sm" x-model="operator" aria-label="{{ __('Comparison') }}">
                    @foreach ($definition['operators'] as $operator => $label)
                        <flux:select.option value="{{ $operator }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>

                <div class="flex items-center gap-1.5" x-show="needsNumber">
                    <flux:input
                        size="sm"
                        type="number"
                        step="any"
                        x-model="number"
                        x-bind:placeholder="operator === 'between' ? $el.dataset.min : $el.dataset.number"
                        data-min="{{ __('Min') }}"
                        data-number="{{ __('Number') }}"
                        aria-label="{{ __('Number') }}"
                    />

                    <template x-if="operator === 'between'">
                        <flux:input size="sm" type="number" step="any" x-model="otherNumber" :placeholder="__('Max')" aria-label="{{ __('Max') }}" />
                    </template>
                </div>

                <flux:button
                    type="submit"
                    size="sm"
                    variant="primary"
                    :loading="false"
                    x-bind:disabled="needsNumber && (String(number ?? '') === '' || (operator === 'between' && String(otherNumber ?? '') === ''))"
                >{{ __('Apply') }}</flux:button>
            </form>
        @elseif ($definition['isText'])
            {{-- A text filter matches text of your own, or checks whether the column is empty. --}}
            @php($textOperator = isset($appliedFilters[$filterKey]) ? $activeFilters[$filterKey]['operator'] : array_key_first($definition['operators']))

            <form
                wire:key="filter-text-{{ $filterKey }}-{{ $textOperator }}-{{ md5($selectedValues[0] ?? '') }}"
                x-data="{
                    operator: {{ Js::from($textOperator) }},
                    text: {{ Js::from($selectedValues[0] ?? '') }},
                    get needsText() { return ! ['empty', 'not_empty'].includes(this.operator) },
                }"
                x-on:submit.prevent="$wire.setFilterText('{{ $filterKey }}', operator, needsText ? text : ''); close()"
                class="flex flex-col gap-1.5 p-1"
            >
                <flux:select size="sm" x-model="operator" aria-label="{{ __('Comparison') }}">
                    @foreach ($definition['operators'] as $operator => $label)
                        <flux:select.option value="{{ $operator }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>

                <div x-show="needsText">
                    <flux:input size="sm" x-model="text" :placeholder="__('Text')" aria-label="{{ __('Text') }}" autocomplete="off" />
                </div>

                <flux:button
                    type="submit"
                    size="sm"
                    variant="primary"
                    :loading="false"
                    x-bind:disabled="needsText && text.trim() === ''"
                >{{ __('Apply') }}</flux:button>
            </form>
        @elseif ($definition['isSearchable'])
            {{-- The options are searched on the server as the user types. The chosen ones always lead the list. --}}
            <div
                wire:key="filter-search-{{ $filterKey }}"
                x-data="dataTableFilterOptions({{ Js::from($filterKey) }})"
                x-effect="isShown({{ Js::from($filterKey) }}) && load()"
                data-chosen="{{ json_encode($definition['options']) }}"
            >
                <flux:select.search
                    :clearable="false"
                    x-model="query"
                    x-on:input.debounce.300ms="search()"
                    placeholder="{{ __('Filter...') }}"
                    aria-label="{{ __('Search :filter', ['filter' => Str::lower($definition['label'])]) }}"
                    autocomplete="off"
                />

                <div class="max-h-64 overflow-y-auto" x-bind:class="isSearching && 'opacity-60'">
                    <template x-for="option in rows" x-bind:key="option.value">
                        <div class="flex items-center rounded-md text-sm font-medium text-zinc-800 hover:bg-zinc-100 dark:text-white dark:hover:bg-zinc-600">
                            <button
                                type="button"
                                role="checkbox"
                                x-bind:aria-checked="isChosen(option.value) ? 'true' : 'false'"
                                x-bind:aria-label="option.label"
                                x-on:click="$wire.toggleFilterValue(key, option.value)"
                                class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-md outline-sky-600 focus-visible:outline-2"
                            >
                                <span
                                    class="flex size-[1.125rem] items-center justify-center rounded-[.3rem] border"
                                    x-bind:class="isChosen(option.value)
                                        ? 'border-transparent bg-(--color-accent) text-(--color-accent-foreground)'
                                        : 'border-zinc-300 bg-white dark:border-white/10 dark:bg-white/10'"
                                >
                                    <flux:icon name="check" variant="micro" x-show="isChosen(option.value)" />
                                </span>
                            </button>

                            <button
                                type="button"
                                x-on:click="$wire.toggleFilterValue(key, option.value)"
                                x-text="option.label"
                                class="min-w-0 flex-1 cursor-pointer truncate rounded-md py-1.5 pe-2 text-start outline-sky-600 focus-visible:outline-2"
                            ></button>
                        </div>
                    </template>

                    <p x-show="isLoaded && rows.length === 0" x-cloak class="{{ $emptyRow }}">{{ __('No options') }}</p>
                    <p x-show="hasMore" x-cloak class="px-2 py-1.5 text-xs text-zinc-500 dark:text-zinc-300">{{ __('Type to search for more') }}</p>
                </div>
            </div>
        @else
            <flux:select.search
                :clearable="false"
                x-model="term"
                placeholder="{{ __('Filter...') }}"
                aria-label="{{ __('Search :filter', ['filter' => Str::lower($definition['label'])]) }}"
                autocomplete="off"
            />

            <div class="max-h-64 overflow-y-auto">
                @forelse ($definition['options'] as $value => $label)
                    @php($isChecked = in_array((string) $value, $selectedValues, true))

                    <div
                        wire:key="filter-value-{{ $filterKey }}-{{ $value }}"
                        data-label="{{ Str::lower($label) }}"
                        x-show="! term || $el.dataset.label.includes(term.toLowerCase())"
                        class="flex items-center rounded-md text-sm font-medium text-zinc-800 hover:bg-zinc-100 dark:text-white dark:hover:bg-zinc-600"
                    >
                        <button
                            type="button"
                            role="checkbox"
                            aria-checked="{{ $isChecked ? 'true' : 'false' }}"
                            aria-label="{{ $label }}"
                            wire:click="toggleFilterValue('{{ $filterKey }}', {{ Js::from((string) $value) }})"
                            class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-md outline-sky-600 focus-visible:outline-2"
                        >
                            <span @class([
                                'flex size-[1.125rem] items-center justify-center rounded-[.3rem] border',
                                'border-transparent bg-(--color-accent) text-(--color-accent-foreground)' => $isChecked,
                                'border-zinc-300 bg-white dark:border-white/10 dark:bg-white/10' => ! $isChecked,
                            ])>
                                @if ($isChecked)
                                    <flux:icon name="check" variant="micro" />
                                @endif
                            </span>
                        </button>

                        <button
                            type="button"
                            wire:click="toggleFilterValue('{{ $filterKey }}', {{ Js::from((string) $value) }})"
                            class="min-w-0 flex-1 cursor-pointer truncate rounded-md py-1.5 pe-2 text-start outline-sky-600 focus-visible:outline-2"
                        >{{ $label }}</button>
                    </div>
                @empty
                    <p class="{{ $emptyRow }}">{{ __('No options') }}</p>
                @endforelse
            </div>
        @endif

        {{-- Filtering on having no value at all, for the panels that pick values. Text and number filters choose it as their operator. --}}
        @if (isset($definition['operators']['empty']) && ! $definition['isText'] && ! $definition['isNumber'])
            @php($activeOperator = isset($appliedFilters[$filterKey]) ? $activeFilters[$filterKey]['operator'] : null)

            <div class="{{ $panelDivider }}"></div>

            @foreach (['empty', 'not_empty'] as $emptyOperator)
                <button
                    type="button"
                    wire:key="filter-empty-{{ $filterKey }}-{{ $emptyOperator }}"
                    wire:click="setFilterEmpty('{{ $filterKey }}', '{{ $emptyOperator }}')"
                    x-on:click="close()"
                    class="{{ $optionRow }}"
                >
                    <span class="flex-1">{{ Str::ucfirst($definition['operators'][$emptyOperator]) }}</span>

                    @if ($activeOperator === $emptyOperator)
                        <flux:icon name="check" class="size-4" />
                    @endif
                </button>
            @endforeach
        @endif
    </div>
@endforeach
</div>
