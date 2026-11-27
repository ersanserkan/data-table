@props(['livewire', 'table'])

@php
    $view = $livewire->view;
    $viewLabels = $livewire->viewLabels;
    $currentViewLabel = $viewLabels[$view] ?? $viewLabels['all'];
    $activeFilters = $livewire->activeFilters;
    $filterDefinitions = collect($table->filters)
        ->map(fn ($filter) => [
            'label' => $filter->label,
            'icon' => $filter->icon,
            'isDate' => $filter->isDate(),
            'isNumber' => $filter->isNumber(),
            'isText' => $filter->isText(),
            'operators' => $filter->operators(),
            'options' => $table->filterOptions($filter->key),
        ])
        ->all();
    $appliedFilters = array_filter(
        $activeFilters,
        fn (array $filter, string $key): bool => $filter['values'] !== [] || $table->filters[$key]->isValueless($filter['operator']),
        ARRAY_FILTER_USE_BOTH,
    );
    $datePresets = [
        __('Today') => ['on', today()->toDateString()],
        __('Last 7 days') => ['after', today()->subDays(7)->toDateString()],
        __('Last 30 days') => ['after', today()->subDays(30)->toDateString()],
        __('Last 90 days') => ['after', today()->subDays(90)->toDateString()],
        __('This year') => ['after', today()->startOfYear()->subDay()->toDateString()],
    ];
    $visibleColumns = $livewire->visibleColumns;
    $currentSort = $livewire->currentSort;
    $currentDirection = $livewire->currentDirection;
    $activeToggles = $livewire->toggles;
    $floatingPanel = 'fixed z-40 overflow-y-auto rounded-xl border border-zinc-200 bg-white p-1.5 shadow-lg dark:border-zinc-600 dark:bg-zinc-800';
    $optionRow = 'flex w-full cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-left outline-none hover:bg-zinc-100 focus-visible:bg-zinc-100 dark:hover:bg-zinc-700 dark:focus-visible:bg-zinc-700';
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
<div class="flex items-center gap-1 px-[3px] py-0.5">
    {{-- The records of each view are only counted once the menu is opened. --}}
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

        <flux:menu.radio.group>
            @foreach ($viewLabels as $viewKey => $viewLabel)
                @php($isCurrentView = $view === (string) $viewKey)

                <div wire:key="view-{{ $viewKey }}" class="flex items-center gap-1">
                    <flux:menu.radio class="min-w-0 flex-1" wire:click="selectView('{{ $viewKey }}')" :checked="$isCurrentView">
                        {{ $viewLabel }}

                        @isset($livewire->viewCounts[(string) $viewKey])
                            <span class="ms-1.5 inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-zinc-100 px-1.5 text-[11px] leading-none font-medium text-zinc-600 tabular-nums dark:bg-zinc-700 dark:text-zinc-300">{{ $livewire->viewCounts[(string) $viewKey] }}</span>
                        @endisset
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

    <div class="group/search flex h-8 min-w-0 flex-1 items-center gap-1.5 rounded-lg px-2">
        <flux:icon name="magnifying-glass" class="size-4 text-zinc-500" />

        <input
            type="text"
            x-ref="searchInput"
            wire:model.live.debounce.300ms="search"
            placeholder="{{ __($table->searchPlaceholder) }}"
            aria-label="{{ __($table->searchPlaceholder) }}"
            autocomplete="off"
            class="h-8 min-w-0 flex-1 bg-transparent outline-none placeholder:text-zinc-500"
        />

        <button
            type="button"
            x-show="$wire.search"
            x-cloak
            x-on:click="$wire.set('search', ''); $refs.searchInput.focus()"
            class="flex size-6 shrink-0 cursor-pointer items-center justify-center rounded-md text-zinc-500 opacity-0 outline-sky-600 group-focus-within/search:opacity-100 group-hover/search:opacity-100 hover:bg-zinc-200 hover:text-zinc-900 focus-visible:opacity-100 focus-visible:outline-2 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
            aria-label="{{ __('Clear search') }}"
        >
            <flux:icon name="x-mark" class="size-3.5" />
        </button>
    </div>

    <div class="flex items-center gap-0.5">
        {{-- Reset and save come first so the filter and column buttons never move when they appear. --}}
        @if ($livewire->isModified)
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
            @php($exportLabel = __('Export :count results as CSV', ['count' => $livewire->records->total()]))

            <flux:button
                icon:variant="outline"
                size="sm"
                variant="ghost"
                icon="arrow-down-tray"
                class="!rounded-[10px]"
                wire:click="export"
                aria-label="{{ $exportLabel }}"
                title="{{ $exportLabel }}"
            />
        @endif

        <flux:dropdown align="end">
                <flux:button icon:variant="outline" size="sm" variant="ghost" class="!rounded-[10px]" icon="view-columns" aria-label="{{ __('Sort and edit columns') }}" title="{{ __('Sort and edit columns') }}" />
            <flux:popover class="w-64 p-1.5 text-[13px]">

            @if ($table->sorts !== [])
                @php($activeSort = $table->sorts[$currentSort] ?? null)

                <div class="flex items-center gap-1.5 px-2 py-1">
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

                <div class="flex items-center gap-1.5 px-2 py-1">
                    <span class="flex-1">{{ __('Group by') }}</span>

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

            @php($currentDensity = $livewire->currentDensity)

            <div class="flex items-center gap-1.5 px-2 py-1">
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

            @foreach ($table->toggles as $toggle)
                <div wire:key="toggle-{{ $toggle->key }}" class="flex items-center gap-2 px-2 py-1.5">
                    <span class="flex-1">{{ $toggle->label }}</span>
                    <flux:switch
                        wire:click="toggleSwitch('{{ $toggle->key }}')"
                        :checked="in_array($toggle->key, $activeToggles, true)"
                        aria-label="{{ $toggle->label }}"
                    />
                </div>
            @endforeach

            <div class="my-1.5 border-t border-zinc-200 dark:border-zinc-700"></div>

            <div class="px-2 py-1 text-xs text-zinc-500 dark:text-zinc-400">{{ __('Columns') }}</div>

            <div wire:sort="reorderColumn">
                @foreach ($livewire->orderedColumns as $column)
                    @php($isVisible = in_array($column, $visibleColumns, true))

                    <div
                        wire:key="column-{{ $column }}"
                        wire:sort:item="{{ $column }}"
                        @class([
                            'flex items-center gap-2 rounded-lg px-2 py-1 hover:bg-zinc-100 dark:hover:bg-zinc-700',
                            'text-zinc-400 dark:text-zinc-500' => ! $isVisible,
                        ])
                    >
                        <span wire:sort:handle class="cursor-grab text-zinc-400 active:cursor-grabbing">
                            <flux:icon name="grip-vertical" class="size-4" />
                        </span>
                        <span class="flex-1 select-none">{{ $table->columns[$column]->label }}</span>
                        <button
                            type="button"
                            wire:sort:ignore
                            wire:click="toggleColumn('{{ $column }}')"
                            class="cursor-pointer rounded p-0.5 outline-sky-600 hover:bg-zinc-200 focus-visible:outline-2 dark:hover:bg-zinc-600"
                            aria-label="{{ $isVisible ? __('Hide :column', ['column' => $table->columns[$column]->label]) : __('Show :column', ['column' => $table->columns[$column]->label]) }}"
                        >
                            <flux:icon :name="$isVisible ? 'eye' : 'eye-slash'" class="size-4" />
                        </button>
                    </div>
                @endforeach
            </div>
        </flux:popover>
    </flux:dropdown>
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
                            @foreach ($definition['operators'] as $operator => $label)
                                <flux:menu.radio
                                    wire:key="operator-{{ $filterKey }}-{{ $operator }}"
                                    wire:click="setFilterOperator('{{ $filterKey }}', '{{ $operator }}')"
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
    <input
        type="text"
        x-model="menuTerm"
        x-ref="menuSearch"
        placeholder="{{ __('Add filter...') }}"
        aria-label="{{ __('Add filter') }}"
        autocomplete="off"
        class="mb-1 h-8 w-full border-b border-zinc-200 bg-transparent px-2 outline-none placeholder:text-zinc-500 dark:border-zinc-700"
    />

    @foreach ($filterDefinitions as $filterKey => $definition)
        <button
            type="button"
            wire:key="filter-menu-{{ $filterKey }}"
            data-label="{{ Str::lower($definition['label']) }}"
            x-show="! menuTerm || $el.dataset.label.includes(menuTerm.toLowerCase())"
            x-on:mouseenter="showValues('{{ $filterKey }}', $el)"
            x-on:click="showValues('{{ $filterKey }}', $el)"
            x-bind:class="sub === '{{ $filterKey }}' && 'bg-zinc-100 dark:bg-zinc-700'"
            class="{{ $optionRow }}"
        >
            <span class="min-w-0 flex-1 truncate">{{ $definition['label'] }}</span>
            <flux:icon name="chevron-right" class="size-3 text-zinc-400" />
        </button>
    @endforeach
</div>

{{-- The values of each filter. The checkbox keeps the list open, the label picks the value and closes it. --}}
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
            {{-- A date filter offers a few ranges and a date of your own. --}}
            @foreach ($datePresets as $presetLabel => [$presetOperator, $presetDate])
                <button
                    type="button"
                    wire:key="filter-preset-{{ $filterKey }}-{{ $loop->index }}"
                    wire:click="setFilterDate('{{ $filterKey }}', '{{ $presetDate }}', '{{ $presetOperator }}')"
                    x-on:click="close()"
                    class="{{ $optionRow }}"
                >{{ $presetLabel }}</button>
            @endforeach

            <div class="my-1.5 border-t border-zinc-200 dark:border-zinc-700"></div>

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
                    with-presets
                    presets="today yesterday last7Days last30Days thisMonth lastMonth yearToDate"
                    value="{{ $rangeValue }}"
                    wire:key="filter-range-{{ $filterKey }}-{{ $rangeValue ?: 'none-'.$dateValue }}"
                    x-on:change="setDate('{{ $filterKey }}', $event.target.value)"
                    :placeholder="__('Custom range')"
                />
            </div>
        @elseif ($definition['isNumber'])
            {{-- A number filter compares with a number of your own, or with a range of them. --}}
            @php($numberOperator = $selectedValues !== [] ? $activeFilters[$filterKey]['operator'] : array_key_first($definition['operators']))

            <form
                wire:key="filter-number-{{ $filterKey }}-{{ $numberOperator }}-{{ implode('-', $selectedValues) ?: 'none' }}"
                x-data="{ operator: {{ Js::from($numberOperator) }}, number: {{ Js::from($selectedValues[0] ?? '') }}, otherNumber: {{ Js::from($selectedValues[1] ?? '') }} }"
                x-on:submit.prevent="$wire.setFilterNumber('{{ $filterKey }}', operator, String(number ?? ''), String(otherNumber ?? '')); close()"
                class="flex flex-col gap-1.5 p-1"
            >
                <flux:select size="sm" x-model="operator" aria-label="{{ __('Comparison') }}">
                    @foreach ($definition['operators'] as $operator => $label)
                        <flux:select.option value="{{ $operator }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>

                <div class="flex items-center gap-1.5">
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
                    x-bind:disabled="String(number ?? '') === '' || (operator === 'between' && String(otherNumber ?? '') === '')"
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
        @else
            <input
                type="text"
                x-model="term"
                placeholder="{{ __('Filter...') }}"
                aria-label="{{ __('Search :filter', ['filter' => Str::lower($definition['label'])]) }}"
                autocomplete="off"
                class="mb-1 h-8 w-full border-b border-zinc-200 bg-transparent px-2 outline-none placeholder:text-zinc-500 dark:border-zinc-700"
            />

            <div class="max-h-64 overflow-y-auto">
                @forelse ($definition['options'] as $value => $label)
                    @php($isChecked = in_array((string) $value, $selectedValues, true))

                    <div
                        wire:key="filter-value-{{ $filterKey }}-{{ $value }}"
                        data-label="{{ Str::lower($label) }}"
                        x-show="! term || $el.dataset.label.includes(term.toLowerCase())"
                        class="group/value flex items-center rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700"
                    >
                        <button
                            type="button"
                            role="checkbox"
                            aria-checked="{{ $isChecked ? 'true' : 'false' }}"
                            aria-label="{{ $label }}"
                            wire:click="toggleFilterValue('{{ $filterKey }}', {{ Js::from((string) $value) }})"
                            class="flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-lg outline-sky-600 focus-visible:outline-2"
                        >
                            <span @class([
                                'flex size-4 items-center justify-center rounded-[5px] border',
                                'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' => $isChecked,
                                'border-zinc-400 opacity-0 group-hover/value:opacity-100 dark:border-zinc-500' => ! $isChecked,
                            ])>
                                @if ($isChecked)
                                    <flux:icon name="check" class="size-3" />
                                @endif
                            </span>
                        </button>

                        <button
                            type="button"
                            wire:click="toggleFilterValue('{{ $filterKey }}', {{ Js::from((string) $value) }})"
                            x-on:click="close()"
                            class="min-w-0 flex-1 cursor-pointer truncate rounded-lg py-1.5 pe-2 text-left outline-sky-600 focus-visible:outline-2"
                        >{{ $label }}</button>
                    </div>
                @empty
                    <p class="px-2 py-1.5 text-zinc-500">{{ __('No options') }}</p>
                @endforelse
            </div>
        @endif
    </div>
@endforeach
</div>
