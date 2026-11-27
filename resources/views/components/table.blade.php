@props(['livewire' => null])

@php
    // The table lives inside a Livewire component that uses the WithDataTable trait.
    $livewire ??= $__env->shared('__livewire');
    $table = $livewire->dataTable;
    $records = $livewire->records;
    $pageKeys = $records->getCollection()->map(fn ($record) => (string) $record->getKey())->all();
    $primary = $table->primaryColumn;
    $visibleColumns = $livewire->visibleColumns;
    $currentSort = $livewire->currentSort;
    $currentDirection = $livewire->currentDirection;
    $group = $table->groups[$livewire->currentGroup] ?? null;
    $groupCounts = $livewire->groupCounts;
    $previousGroupValue = null;
    $widths = $livewire->currentWidths;
    $widthStyle = fn (string $key): string => isset($widths[$key]) ? "width:{$widths[$key]}px;min-width:{$widths[$key]}px;max-width:{$widths[$key]}px" : '';
    $hasCriteria = $livewire->search !== '' || $livewire->activeFilters !== [];
    $inlineActions = array_filter($table->bulkActions, fn ($action) => $action->isInline);
    $menuActions = array_filter($table->bulkActions, fn ($action) => ! $action->isInline);
    $ariaSort = fn (?string $sortKey) => $currentSort === $sortKey ? ($currentDirection === 'asc' ? 'ascending' : 'descending') : 'none';
    // Written out in full so Tailwind can see every class.
    $badgeColors = [
        'zinc' => 'bg-zinc-200 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-300',
        'lime' => 'bg-lime-300/70 text-lime-950 dark:bg-lime-400/20 dark:text-lime-300',
        'green' => 'bg-green-200/80 text-green-950 dark:bg-green-400/20 dark:text-green-300',
        'sky' => 'bg-sky-200/80 text-sky-950 dark:bg-sky-400/20 dark:text-sky-300',
        'amber' => 'bg-amber-200/80 text-amber-950 dark:bg-amber-400/20 dark:text-amber-300',
        'red' => 'bg-red-200/80 text-red-950 dark:bg-red-400/20 dark:text-red-300',
        'violet' => 'bg-violet-200/80 text-violet-950 dark:bg-violet-400/20 dark:text-violet-300',
    ];
    // The headings follow the window with a shift the script keeps up to date, see `pinHeader`.
    $headerCell = '[translate:0_var(--data-table-head,0px)] bg-zinc-100 px-3 py-2 text-xs font-medium whitespace-nowrap text-zinc-600 first:rounded-s-lg last:rounded-e-lg dark:bg-zinc-900 dark:text-zinc-400';
    // Row height: the cell padding, the least height of the first cell and the size of its image.
    [$cellPadding, $rowHeight, $imageSize] = match ($livewire->currentDensity) {
        'compact' => ['py-0.5', 'min-h-7', 'size-6 rounded-md'],
        'comfortable' => ['py-2', 'min-h-12', 'size-12 rounded-lg'],
        default => ['py-1', 'min-h-10', 'size-10 rounded-lg'],
    };
    $bodyCell = "border-b border-zinc-100 px-3 {$cellPadding} whitespace-nowrap dark:border-zinc-700/60";
    $sortButton = 'group/sort inline-flex cursor-pointer items-center gap-1 rounded outline-offset-2 outline-sky-600 hover:text-zinc-900 focus-visible:outline-2 dark:hover:text-zinc-100';
@endphp

<div
    x-data="dataTable"
    data-page-keys="{{ json_encode($pageKeys) }}"
    data-total="{{ $records->total() }}"
    {{ $attributes->class('relative isolate text-[13px] text-zinc-900 dark:text-zinc-100') }}
>
    <div wire:loading.delay class="absolute inset-x-3 top-0 z-40 h-0.5 animate-pulse rounded-full bg-sky-500"></div>

    <x-data-table.toolbar :$livewire :$table />

    {{--
        The page scrolls up and down and the table scrolls sideways, so a wide table never makes the
        whole page scroll sideways. A wrapper that scrolls traps `position: sticky`, so the column
        headers are kept at the top of the window by the script instead.
    --}}
    <div data-table-scroll class="overflow-x-auto">
        <table class="w-full min-w-max border-separate border-spacing-0 [&_tbody_tr:last-child_td]:border-b-0">
            <thead>
                <tr>
                    <th class="{{ $headerCell }} sticky left-0 z-30 w-10 !pe-1 text-left">
                        <div class="flex items-center">
                            <flux:checkbox
                                aria-label="{{ __('Select all :count on page', ['count' => count($pageKeys)]) }}"
                                x-bind:checked="allOnPage"
                                x-bind:data-indeterminate="count > 0 && ! allOnPage"
                                x-on:click="togglePage()"
                            />
                        </div>

                        {{-- Bulk actions bar, overlays the column headers while rows are selected --}}
                        <div x-show="count > 0" x-cloak class="absolute inset-y-0 left-10 flex w-max items-center gap-1.5 bg-zinc-100 pe-4 dark:bg-zinc-900">
                            <flux:dropdown>
                                <flux:button icon:variant="outline" variant="ghost" size="xs" icon:trailing="chevron-down">
                                    <span
                                        data-all="{{ __('All :count selected', ['count' => $records->total()]) }}"
                                        data-selected="{{ __('selected') }}"
                                        x-text="$wire.selectAllResults ? $el.dataset.all : count + ' ' + $el.dataset.selected"
                                    ></span>
                                </flux:button>

                                <flux:menu class="min-w-[13rem]">
                                    <div x-show="! allOnPage">
                                        <flux:menu.item x-on:click="selectPage()">
                                            {{ __('Select all :count on page', ['count' => count($pageKeys)]) }}
                                        </flux:menu.item>
                                    </div>

                                    @if ($records->total() > count($pageKeys))
                                        <div x-show="! $wire.selectAllResults">
                                            <flux:menu.item x-on:click="selectAllResults()">{{ __('Select all results') }}</flux:menu.item>
                                        </div>
                                    @endif

                                    <flux:menu.item x-on:click="clearSelection()">{{ __('Unselect all') }}</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>

                            @foreach ($inlineActions as $action)
                                <flux:button
                                    wire:key="bulk-{{ $action->key }}"
                                    variant="filled"
                                    size="xs"
                                    data-key="{{ $action->key }}"
                                    data-modal="{{ $action->modal }}"
                                    data-confirm-title="{{ $action->confirmTitle }}"
                                    data-confirm-message="{{ $action->confirmMessage }}"
                                    x-on:click="runAction($el)"
                                >{{ $action->label }}</flux:button>
                            @endforeach

                            @if ($menuActions !== [] || $table->exportName !== null)
                                <flux:dropdown>
                                    <flux:button icon:variant="outline" variant="filled" size="xs" icon="ellipsis-horizontal" aria-label="{{ __('More actions') }}" />

                                    <flux:menu class="min-w-[15rem]">
                                        @foreach ($menuActions as $action)
                                            @if ($action->hasSeparatorBefore && ! $loop->first)
                                                <flux:menu.separator />
                                            @endif

                                            <flux:menu.item
                                                wire:key="bulk-{{ $action->key }}"
                                                icon:variant="outline"
                                                :icon="$action->icon"
                                                :variant="$action->isDanger ? 'danger' : 'default'"
                                                data-key="{{ $action->key }}"
                                                data-modal="{{ $action->modal }}"
                                                data-confirm-title="{{ $action->confirmTitle }}"
                                                data-confirm-message="{{ $action->confirmMessage }}"
                                                x-on:click="runAction($el)"
                                            >{{ $action->label }}</flux:menu.item>
                                        @endforeach

                                        @if ($table->exportName !== null)
                                            @if ($menuActions !== [])
                                                <flux:menu.separator />
                                            @endif

                                            <flux:menu.item icon:variant="outline" icon="arrow-down-tray" wire:click="exportSelected">
                                                {{ __('Export selected') }}
                                            </flux:menu.item>
                                        @endif
                                    </flux:menu>
                                </flux:dropdown>
                            @endif
                        </div>
                    </th>

                    <th class="{{ $headerCell }} sticky z-20 text-left sm:left-10" @if ($primary->sortKey) aria-sort="{{ $ariaSort($primary->sortKey) }}" @endif>
                        <span x-bind:style="count > 0 && 'visibility: hidden'">
                            @if ($primary->sortKey)
                                <button type="button" wire:click="sort('{{ $primary->sortKey }}')" class="{{ $sortButton }}">
                                    {{ $primary->label }}
                                    @if ($currentSort === $primary->sortKey)
                                        <flux:icon :name="$currentDirection === 'asc' ? 'arrow-up' : 'arrow-down'" class="size-3" />
                                    @else
                                        <flux:icon name="arrow-up" class="size-3 opacity-0 group-hover/sort:opacity-50" />
                                    @endif
                                </button>
                            @else
                                {{ $primary->label }}
                            @endif
                        </span>
                    </th>

                    @foreach ($visibleColumns as $columnKey)
                        @php($column = $table->columns[$columnKey])

                        <th
                            wire:key="head-{{ $columnKey }}"
                            data-column="{{ $columnKey }}"
                            data-min-width="{{ $column->minWidth }}"
                            style="{{ $widthStyle($columnKey) }}"
                            @class([$headerCell, 'group/head relative z-10 overflow-hidden text-ellipsis', 'text-right' => $column->align === 'end', 'text-left' => $column->align !== 'end'])
                            @if ($column->sortKey) aria-sort="{{ $ariaSort($column->sortKey) }}" @endif
                        >
                            {{-- Drag to resize the column, double click to let it fit its content again. --}}
                            <span
                                x-on:pointerdown="startResize($event, '{{ $columnKey }}')"
                                x-on:dblclick="$wire.setColumnWidth('{{ $columnKey }}')"
                                class="absolute inset-y-1 right-0 w-1.5 cursor-col-resize rounded-full opacity-0 group-hover/head:bg-zinc-300 group-hover/head:opacity-100 hover:!bg-sky-500 dark:group-hover/head:bg-zinc-600"
                                aria-hidden="true"
                            ></span>

                            <span x-bind:style="count > 0 && 'visibility: hidden'">
                                @if ($column->sortKey)
                                    <button type="button" wire:click="sort('{{ $column->sortKey }}')" class="{{ $sortButton }}">
                                        {{ $column->label }}
                                        @if ($currentSort === $column->sortKey)
                                            <flux:icon :name="$currentDirection === 'asc' ? 'arrow-up' : 'arrow-down'" class="size-3" />
                                        @else
                                            <flux:icon name="arrow-up" class="size-3 opacity-0 group-hover/sort:opacity-50" />
                                        @endif
                                    </button>
                                @else
                                    {{ $column->label }}
                                @endif
                            </span>
                        </th>
                    @endforeach

                    <th class="{{ $headerCell }} sticky right-0 z-30 w-10">
                        <span class="sr-only">{{ __('Actions') }}</span>

                        <div x-show="count > 0" x-cloak class="absolute inset-y-0 right-3 flex w-max items-center bg-zinc-100 ps-3 dark:bg-zinc-900">
                            <flux:switch wire:model.live="showOnlySelected" :label="__('Show all selected')" align="left" />
                        </div>
                    </th>
                </tr>
            </thead>

            <tbody wire:loading.class.delay="opacity-60" class="transition-opacity">
                @forelse ($records as $record)
                    @php($recordKey = (string) $record->getKey())
                    @php($recordTitle = $primary->value($record))
                    @php($groupValue = $group?->valueFor($record))
                    @php($recordUrl = $table->recordUrlFor($record))

                    {{-- A heading opens each group, and again on the next page when the group continues there. --}}
                    @if ($group && $groupValue !== $previousGroupValue)
                        @php($previousGroupValue = $groupValue)

                        <tr wire:key="group-{{ $groupValue }}">
                            <td colspan="{{ count($visibleColumns) + 3 }}" class="border-b border-zinc-100 bg-zinc-50 p-0 dark:border-zinc-700/60 dark:bg-zinc-900/60">
                                <button
                                    type="button"
                                    x-on:click="toggleGroup({{ Js::from($groupValue) }})"
                                    x-bind:aria-expanded="! isCollapsed({{ Js::from($groupValue) }})"
                                    class="sticky left-0 flex cursor-pointer items-center gap-2 px-3 py-1.5 font-medium outline-sky-600 focus-visible:outline-2"
                                >
                                    <flux:icon
                                        name="chevron-down"
                                        class="size-3.5 text-zinc-500 transition-transform"
                                        x-bind:class="isCollapsed({{ Js::from($groupValue) }}) && '-rotate-90'"
                                    />
                                    {{ $group->titleFor($record) }}
                                    <span class="font-normal text-zinc-500 tabular-nums dark:text-zinc-400">{{ number_format($groupCounts[$groupValue] ?? 0) }}</span>
                                </button>
                            </td>
                        </tr>
                    @endif

                    <tr
                        {{-- The group is part of the key so a row is rebuilt, with its folding, when the grouping changes. --}}
                        @if ($group) x-show="! isCollapsed({{ Js::from($groupValue) }})" @endif
                        wire:key="record-{{ $recordKey }}-{{ $group?->key }}"
                        {{-- A row with a page of its own opens it when clicked anywhere that is not a control. --}}
                        @if ($recordUrl)
                            data-url="{{ $recordUrl }}"
                            x-on:click="openRecord($event)"
                            x-on:auxclick="openRecord($event)"
                        @endif
                        @class([
                            'group bg-white hover:bg-zinc-50 has-[td:first-child_[data-checked]]:bg-zinc-100 dark:bg-zinc-800 dark:hover:bg-zinc-700 dark:has-[td:first-child_[data-checked]]:bg-zinc-700',
                            'cursor-pointer' => $recordUrl,
                        ])
                    >
                        <td class="{{ $bodyCell }} sticky left-0 z-[5] w-10 bg-inherit !pe-1">
                            <div class="flex items-center">
                                <flux:checkbox
                                    aria-label="{{ __('Select :title', ['title' => $recordTitle]) }}"
                                    x-bind:checked="isSelected({{ Js::from($recordKey) }})"
                                    x-on:click="toggleRow({{ Js::from($recordKey) }}, {{ $loop->index }}, $event)"
                                />
                            </div>
                        </td>

                        <td class="{{ $bodyCell }} z-[5] bg-inherit sm:sticky sm:left-10">
                            <div class="flex {{ $rowHeight }} items-center gap-3">
                                @if ($primary->hasImage())
                                    <span class="{{ $imageSize }} flex shrink-0 items-center justify-center overflow-hidden border border-zinc-200 bg-zinc-100 text-zinc-400 dark:border-zinc-700 dark:bg-zinc-800">
                                        @if ($imageUrl = $primary->imageUrl($record))
                                            <img src="{{ $imageUrl }}" alt="" loading="lazy" class="size-full object-cover" />
                                        @else
                                            <flux:icon name="photo" class="size-1/2" />
                                        @endif
                                    </span>
                                @endif

                                @if ($recordUrl)
                                    <a
                                        href="{{ $recordUrl }}"
                                        class="max-w-72 truncate rounded font-semibold outline-offset-2 outline-sky-600 hover:underline focus-visible:outline-2"
                                    >{{ $recordTitle }}</a>
                                @elseif ($table->recordAction)
                                    <button
                                        type="button"
                                        wire:click="{{ $table->recordAction }}({{ Js::from($recordKey) }})"
                                        class="max-w-72 cursor-pointer truncate rounded text-left font-semibold outline-offset-2 outline-sky-600 hover:underline focus-visible:outline-2"
                                    >{{ $recordTitle }}</button>
                                @else
                                    <span class="max-w-72 truncate font-semibold">{{ $recordTitle }}</span>
                                @endif
                            </div>
                        </td>

                        @foreach ($visibleColumns as $columnKey)
                            @php($column = $table->columns[$columnKey])

                            <td
                                wire:key="cell-{{ $recordKey }}-{{ $columnKey }}"
                                data-column="{{ $columnKey }}"
                                style="{{ $widthStyle($columnKey) }}"
                                @if (isset($widths[$columnKey]) && ! $column->view) title="{{ $column->value($record) }}" @endif
                                @class([$bodyCell, 'overflow-hidden text-ellipsis', 'text-right tabular-nums' => $column->align === 'end', 'text-zinc-600 dark:text-zinc-400' => $column->isMuted])
                            >
                                @php($canEdit = $column->isEditableFor($record))
                                @php($editValue = $canEdit ? $column->editValue($record) : '')

                                {{-- An editable cell is a button showing the value; clicking it swaps in a field. --}}
                                @if ($canEdit)
                                    <div
                                        wire:key="edit-{{ $recordKey }}-{{ $columnKey }}-{{ md5($editValue) }}"
                                        x-data="dataTableCell({{ Js::from($recordKey) }}, {{ Js::from($columnKey) }}, {{ Js::from($editValue) }})"
                                        @class(['flex flex-col', 'items-end' => $column->align === 'end', 'items-start' => $column->align !== 'end'])
                                    >
                                        <button
                                            type="button"
                                            x-show="! editing"
                                            x-on:click="start()"
                                            aria-label="{{ __('Edit :column', ['column' => Str::lower($column->label)]) }}: {{ $recordTitle }}"
                                            class="-mx-1.5 min-h-6 min-w-8 cursor-text rounded-md px-1.5 py-0.5 text-inherit outline-sky-600 hover:bg-white hover:ring-1 hover:ring-zinc-300 focus-visible:outline-2 dark:hover:bg-zinc-800 dark:hover:ring-zinc-600"
                                        >
                                @endif

                                @if ($column->view)
                                    @include($column->view, ['record' => $record, 'column' => $column])
                                @elseif ($column->isBadge())
                                    @if (($badge = $column->value($record)) !== '')
                                        <span class="{{ $badgeColors[$column->badgeColor($record)] ?? $badgeColors['zinc'] }} inline-flex rounded-lg px-2 py-0.5 text-xs font-medium">
                                            {{ $badge }}
                                        </span>
                                    @endif
                                @elseif ($column->isBoolean)
                                    @if (($isTrue = $column->booleanValue($record)) !== null)
                                        <flux:icon
                                            :name="$isTrue ? 'check' : 'minus'"
                                            @class(['inline size-4', 'text-green-600 dark:text-green-400' => $isTrue, 'text-zinc-400 dark:text-zinc-500' => ! $isTrue])
                                        />
                                        <span class="sr-only">{{ $isTrue ? __('Yes') : __('No') }}</span>
                                    @endif
                                @elseif (($cellValue = $column->value($record)) !== '' && ($cellUrl = $column->urlFor($record)))
                                    <a
                                        href="{{ $cellUrl }}"
                                        @if ($column->opensInNewTab) target="_blank" rel="noopener" @endif
                                        class="rounded underline decoration-zinc-300 underline-offset-2 outline-offset-2 outline-sky-600 hover:decoration-current focus-visible:outline-2 dark:decoration-zinc-600"
                                    >{{ $cellValue }}</a>
                                @else
                                    {{ $column->value($record) }}
                                @endif

                                @if ($canEdit)
                                        </button>

                                        @php($field = '-mx-1.5 h-7 max-w-full rounded-md border border-zinc-300 bg-white px-1.5 text-[13px] text-zinc-900 outline-sky-600 focus:outline-2 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100')

                                        @if ($column->editOptions !== null)
                                            <select
                                                x-ref="field"
                                                x-show="editing"
                                                x-cloak
                                                x-model="draft"
                                                x-on:change="save()"
                                                x-on:blur="cancel()"
                                                x-on:keydown.escape.stop="cancel()"
                                                aria-label="{{ $column->label }}"
                                                class="{{ $field }}"
                                            >
                                                @foreach ($column->editOptions as $optionValue => $optionLabel)
                                                    <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
                                                @endforeach
                                            </select>
                                        @else
                                            <input
                                                x-ref="field"
                                                x-show="editing"
                                                x-cloak
                                                x-model="draft"
                                                x-on:keydown.enter.prevent="save()"
                                                x-on:keydown.escape.stop="cancel()"
                                                x-on:blur="save()"
                                                type="{{ $column->editsNumber() ? 'number' : 'text' }}"
                                                step="any"
                                                aria-label="{{ $column->label }}"
                                                @class([$field, 'w-24 text-right tabular-nums' => $column->editsNumber(), 'w-48' => ! $column->editsNumber()])
                                            />
                                        @endif

                                        <p x-show="error" x-cloak x-text="error" class="mt-1 max-w-56 text-xs whitespace-normal text-red-600 dark:text-red-400" role="alert"></p>
                                    </div>
                                @endif
                            </td>
                        @endforeach

                        <td class="{{ $bodyCell }} sticky right-0 z-[5] w-10 bg-inherit !px-1.5">
                            @php($rowActions = array_filter($table->rowActions, fn ($action) => $action->isVisibleFor($record)))
                            @php($rowMenuActions = array_filter($rowActions, fn ($action) => ! $action->isInline))

                            {{-- Shown while the row is hovered, focused or has its menu open, and always on touch screens. --}}
                            <div class="flex items-center justify-end gap-0.5 opacity-0 group-hover:opacity-100 focus-within:opacity-100 has-[[data-open]]:opacity-100 [@media(hover:none)]:opacity-100">
                                @if ($table->recordAction)
                                    <flux:button
                                        icon:variant="outline"
                                        variant="ghost"
                                        size="xs"
                                        icon="eye"
                                        wire:click="{{ $table->recordAction }}({{ Js::from($recordKey) }})"
                                        aria-label="{{ __('Preview :title', ['title' => $recordTitle]) }}"
                                    />
                                @endif

                                @foreach (array_filter($rowActions, fn ($action) => $action->isInline) as $action)
                                    <flux:button
                                        wire:key="row-{{ $recordKey }}-{{ $action->key }}"
                                        icon:variant="outline"
                                        variant="ghost"
                                        size="xs"
                                        :icon="$action->icon ?? 'bolt'"
                                        :href="$action->urlFor($record)"
                                        aria-label="{{ $action->label }}: {{ $recordTitle }}"
                                        data-key="{{ $action->key }}"
                                        data-record="{{ $recordKey }}"
                                        data-record-title="{{ $recordTitle }}"
                                        data-confirm-title="{{ $action->confirmTitle }}"
                                        data-confirm-message="{{ $action->confirmMessage }}"
                                        x-on:click="runAction($el)"
                                    />
                                @endforeach

                                @if ($rowMenuActions !== [])
                                    <flux:dropdown align="end">
                                        <flux:button
                                            icon:variant="outline"
                                            variant="ghost"
                                            size="xs"
                                            icon="ellipsis-horizontal"
                                            aria-label="{{ __('Actions for :title', ['title' => $recordTitle]) }}"
                                        />

                                        <flux:menu class="min-w-[12rem]">
                                            @foreach ($rowMenuActions as $action)
                                                @if ($action->hasSeparatorBefore && ! $loop->first)
                                                    <flux:menu.separator />
                                                @endif

                                                <flux:menu.item
                                                    wire:key="row-{{ $recordKey }}-{{ $action->key }}"
                                                    icon:variant="outline"
                                                    :icon="$action->icon"
                                                    :variant="$action->isDanger ? 'danger' : 'default'"
                                                    :href="$action->urlFor($record)"
                                                    data-key="{{ $action->key }}"
                                                    data-record="{{ $recordKey }}"
                                                    data-record-title="{{ $recordTitle }}"
                                                    data-confirm-title="{{ $action->confirmTitle }}"
                                                    data-confirm-message="{{ $action->confirmMessage }}"
                                                    x-on:click="runAction($el)"
                                                >{{ $action->label }}</flux:menu.item>
                                            @endforeach
                                        </flux:menu>
                                    </flux:dropdown>
                                @endif
                            </div>
                        </td>
                    </tr>

                    {{-- Scrolling this row into view loads the next batch. Its key changes with every batch so it fires again. --}}
                    @if ($table->isInfinite && $loop->last && $records->hasMorePages())
                        <tr wire:key="load-more-{{ $records->count() }}">
                            <td colspan="{{ count($visibleColumns) + 3 }}" class="px-3 py-3 text-center text-zinc-500 dark:text-zinc-400">
                                <span wire:intersect="loadMore">{{ __('Loading more...') }}</span>
                            </td>
                        </tr>
                    @endif
                @empty
                    {{-- The table's own empty state is for a table without records, not for a search or filter without results. --}}
                    @php($isNarrowed = $livewire->search !== '' || $livewire->toggles !== [] || $livewire->showOnlySelected || collect($livewire->activeFilters)->contains(
                        fn (array $filter, string $key): bool => $filter['values'] !== [] || $table->filters[$key]->isValueless($filter['operator']),
                    ))
                    @php($emptyState = $isNarrowed ? null : $table->emptyState)

                    <tr>
                        <td colspan="{{ count($visibleColumns) + 3 }}" class="px-4 py-16 text-center">
                            <div class="sticky left-0 mx-auto flex max-w-sm flex-col items-center gap-2">
                                @if ($emptyState)
                                    <flux:icon :name="$emptyState['icon']" class="size-8 text-zinc-400" />
                                    <p class="text-sm font-semibold">{{ $emptyState['heading'] }}</p>

                                    @if ($emptyState['description'])
                                        <p class="text-zinc-600 dark:text-zinc-400">{{ $emptyState['description'] }}</p>
                                    @endif

                                    @if ($emptyState['actionLabel'] && $emptyState['actionUrl'])
                                        <flux:button variant="primary" size="sm" :href="$emptyState['actionUrl']">{{ $emptyState['actionLabel'] }}</flux:button>
                                    @endif
                                @else
                                    <flux:icon name="magnifying-glass" class="size-8 text-zinc-400" />
                                    <p class="text-sm font-semibold">{{ __('Nothing found') }}</p>
                                    <p class="text-zinc-600 dark:text-zinc-400">{{ __('Try changing the filters or search term') }}</p>

                                    @if ($hasCriteria)
                                        <flux:button variant="filled" size="sm" wire:click="clearFilters">{{ __('Clear all') }}</flux:button>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>

            {{-- Summaries of the columns over every result, not only the page shown. --}}
            @if (($summaries = $livewire->summaries) !== [] && $records->total() > 0)
                @php($summaryCell = 'border-t border-zinc-200 bg-zinc-50 px-3 py-2 font-medium whitespace-nowrap first:rounded-es-lg last:rounded-ee-lg dark:border-zinc-700 dark:bg-zinc-900')

                <tfoot>
                    <tr>
                        <td class="{{ $summaryCell }}"></td>
                        <td class="{{ $summaryCell }} text-zinc-600 dark:text-zinc-400">{{ $table->recordCount($records->total()) }}</td>

                        @foreach ($visibleColumns as $columnKey)
                            @php($column = $table->columns[$columnKey])

                            <td
                                wire:key="summary-{{ $columnKey }}"
                                @class([$summaryCell, 'text-right tabular-nums' => $column->align === 'end'])
                            >
                                @isset($summaries[$columnKey])
                                    <span class="me-1 text-xs font-normal text-zinc-500 dark:text-zinc-400">{{ $column->summaryLabel() }}</span>{{ $summaries[$columnKey] }}
                                @endisset
                            </td>
                        @endforeach

                        <td class="{{ $summaryCell }}"></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>

    {{-- Page navigation floats at the bottom left of the window, and only when there is more than one page to move between. --}}
    @if ($table->isInfinite)
        @if ($records->hasMorePages())
            <div
                class="sticky bottom-4 z-30 mt-3 w-fit rounded-full border border-zinc-200 bg-white px-3 py-1.5 font-medium tabular-nums shadow-lg dark:border-zinc-600 dark:bg-zinc-800"
                aria-live="polite"
            >
                {{ $records->count() }}
                <span class="font-normal text-zinc-400 dark:text-zinc-500">/ {{ $records->total() }}</span>
            </div>
        @endif
    @elseif ($records->hasPages() || $records->total() > min($table->perPageOptions))
        <nav
            class="sticky bottom-4 z-30 mt-3 flex w-fit items-center gap-0.5 rounded-full border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-600 dark:bg-zinc-800"
            aria-label="{{ __('Pagination navigation') }}"
        >
            <flux:button icon:variant="outline" variant="ghost" size="sm" icon="chevron-left" class="!rounded-full" wire:click="previousPage" :disabled="$records->onFirstPage()" aria-label="{{ __('Previous') }}" />

            <flux:dropdown position="top" align="center">
                <flux:button variant="ghost" size="sm" class="min-w-14 !rounded-full tabular-nums" aria-label="{{ __('Rows per page') }}">
                    {{ $records->firstItem() ?? 0 }}-{{ $records->lastItem() ?? 0 }}
                </flux:button>

                <flux:menu class="min-w-[10rem]">
                    <flux:menu.radio.group>
                        @foreach ($table->perPageOptions as $size)
                            <flux:menu.radio
                                wire:key="per-page-{{ $size }}"
                                wire:click="setPerPage({{ $size }})"
                                :checked="$livewire->pageSize === $size"
                            >{{ __(':count per page', ['count' => $size]) }}</flux:menu.radio>
                        @endforeach
                    </flux:menu.radio.group>
                </flux:menu>
            </flux:dropdown>

            <flux:button icon:variant="outline" variant="ghost" size="sm" icon="chevron-right" class="!rounded-full" wire:click="nextPage" :disabled="! $records->hasMorePages()" aria-label="{{ __('Next') }}" />
        </nav>
    @endif

    <x-data-table.dialogs :$livewire />
</div>
