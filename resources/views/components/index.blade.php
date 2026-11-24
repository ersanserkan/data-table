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
    $headerCell = 'sticky top-0 bg-zinc-100 px-3 py-2 text-xs font-medium whitespace-nowrap text-zinc-600 first:rounded-s-lg last:rounded-e-lg dark:bg-zinc-900 dark:text-zinc-400';
    $bodyCell = 'border-b border-zinc-100 px-3 py-1 whitespace-nowrap dark:border-zinc-700/60';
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
        The page scrolls, not the table, and the column headers stick to the top of the window.
        A scrolling wrapper would trap the sticky header, so the table only scrolls sideways
        on small screens, where it cannot fit.
    --}}
    <div class="overflow-x-auto lg:overflow-visible">
        <table class="w-full min-w-max border-separate border-spacing-0 [&_tbody_tr:last-child_td]:border-b-0">
            <thead>
                <tr>
                    <th class="{{ $headerCell }} left-0 z-30 w-10 !pe-1 text-left">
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

                            @if ($menuActions !== [])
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
                                    </flux:menu>
                                </flux:dropdown>
                            @endif
                        </div>
                    </th>

                    <th class="{{ $headerCell }} z-20 text-left sm:left-10" @if ($primary->sortKey) aria-sort="{{ $ariaSort($primary->sortKey) }}" @endif>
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
                            @class([$headerCell, 'z-10', 'text-right' => $column->align === 'end', 'text-left' => $column->align !== 'end'])
                            @if ($column->sortKey) aria-sort="{{ $ariaSort($column->sortKey) }}" @endif
                        >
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

                    <th class="{{ $headerCell }} right-0 z-30 w-10">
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

                    <tr
                        wire:key="record-{{ $recordKey }}"
                        class="group bg-white hover:bg-zinc-50 has-[td:first-child_[data-checked]]:bg-zinc-100 dark:bg-zinc-800 dark:hover:bg-zinc-700 dark:has-[td:first-child_[data-checked]]:bg-zinc-700"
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
                            <div class="flex min-h-10 items-center gap-3">
                                @if ($primary->hasImage())
                                    <span class="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-zinc-200 bg-zinc-100 text-zinc-400 dark:border-zinc-700 dark:bg-zinc-800">
                                        @if ($imageUrl = $primary->imageUrl($record))
                                            <img src="{{ $imageUrl }}" alt="" loading="lazy" class="size-full object-cover" />
                                        @else
                                            <flux:icon name="photo" class="size-5" />
                                        @endif
                                    </span>
                                @endif

                                @if ($table->recordAction)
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
                                @class([$bodyCell, 'text-right tabular-nums' => $column->align === 'end', 'text-zinc-600 dark:text-zinc-400' => $column->isMuted])
                            >
                                @if ($column->view)
                                    @include($column->view, ['record' => $record, 'column' => $column])
                                @elseif ($column->isBadge())
                                    @if (($badge = $column->value($record)) !== '')
                                        <span class="{{ $badgeColors[$column->badgeColor($record)] ?? $badgeColors['zinc'] }} inline-flex rounded-lg px-2 py-0.5 text-xs font-medium">
                                            {{ $badge }}
                                        </span>
                                    @endif
                                @else
                                    {{ $column->value($record) }}
                                @endif
                            </td>
                        @endforeach

                        <td class="{{ $bodyCell }} sticky right-0 z-[5] w-10 bg-inherit !px-1.5">
                            @if ($table->recordAction)
                                <flux:button
                                    icon:variant="outline"
                                    variant="ghost"
                                    size="xs"
                                    icon="eye"
                                    wire:click="{{ $table->recordAction }}({{ Js::from($recordKey) }})"
                                    class="opacity-0 group-hover:opacity-100 focus-visible:opacity-100"
                                    aria-label="{{ __('Preview :title', ['title' => $recordTitle]) }}"
                                />
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($visibleColumns) + 3 }}" class="px-4 py-16 text-center">
                            <div class="sticky left-0 mx-auto flex max-w-sm flex-col items-center gap-2">
                                <flux:icon name="magnifying-glass" class="size-8 text-zinc-400" />
                                <p class="text-sm font-semibold">{{ __('Nothing found') }}</p>
                                <p class="text-zinc-600 dark:text-zinc-400">{{ __('Try changing the filters or search term') }}</p>

                                @if ($hasCriteria)
                                    <flux:button variant="filled" size="sm" wire:click="clearFilters">{{ __('Clear all') }}</flux:button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Page navigation floats at the bottom left of the window, and only when there is more than one page to move between. --}}
    @if ($records->hasPages() || $records->total() > min($table->perPageOptions))
        <nav
            class="sticky bottom-4 z-30 mt-3 flex w-fit items-center gap-0.5 rounded-full border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-600 dark:bg-zinc-800"
            aria-label="{{ __('Pagination navigation') }}"
        >
            <flux:button icon:variant="outline" variant="ghost" size="sm" icon="chevron-left" class="!rounded-full" wire:click="previousPage" :disabled="$records->onFirstPage()" aria-label="{{ __('Previous') }}" />

            <flux:dropdown position="top" align="center">
                <flux:button variant="ghost" size="sm" class="min-w-14 !rounded-full tabular-nums" aria-label="{{ __('Rows per page') }}">
                    {{ $records->firstItem() ?? 0 }}-{{ $records->lastItem() ?? 0 }}
                    <span class="font-normal text-zinc-400 dark:text-zinc-500">/ {{ $records->total() }}</span>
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
