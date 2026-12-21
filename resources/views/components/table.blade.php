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
    // A table that defers its totals shows what was loaded for these results, or placeholders until that arrives.
    $deferredTotals = $table->defersSummaries ? $livewire->deferredTotals : null;
    $awaitsTotals = $table->defersSummaries && $deferredTotals === null;
    $groupCounts = $table->defersSummaries ? ($deferredTotals['groupCounts'] ?? []) : $livewire->groupCounts;
    $previousGroupValue = null;
    // Every group of the results, as text, for folding them all at once: those counted and those on this page.
    $groupValues = $group
        ? array_values(array_unique([
            ...array_map(strval(...), array_keys($groupCounts)),
            ...$records->getCollection()->map(fn ($record) => $group->valueFor($record))->all(),
        ]))
        : [];
    // The keys of each group's rows on this page, which the group's heading selects together.
    $groupPageKeys = $group && $table->isSelectable
        ? $records->getCollection()->groupBy(fn ($record) => $group->valueFor($record))->map(fn ($groupRecords) => $groupRecords->map(fn ($record) => (string) $record->getKey())->values()->all())->all()
        : [];
    $widths = $livewire->currentWidths;
    $widthStyle = fn (string $key): string => isset($widths[$key]) ? "width:{$widths[$key]}px;min-width:{$widths[$key]}px;max-width:{$widths[$key]}px" : '';
    $hasCriteria = $livewire->search !== '' || $livewire->activeFilters !== [];
    $inlineActions = array_filter($table->bulkActions, fn ($action) => $action->isInline);
    $menuActions = array_filter($table->bulkActions, fn ($action) => ! $action->isInline);
    // Coloured or labelled row buttons widen the actions column to fit them.
    $actionsCellWidth = collect($table->rowActions)->contains(fn ($action) => $action->isInline && $action->hasProminentButton()) ? 'w-px whitespace-nowrap' : 'w-10';
    // The cells every row has besides its visible columns: the primary one, the actions and the checkbox.
    $fixedCells = $table->isSelectable ? 3 : 2;
    $primaryOffset = $table->isSelectable ? 'sm:left-10' : 'sm:left-0';
    $exportsInMenu = $table->exportName !== null && ! $table->exportsSelectedInline;
    $showsTrash = $livewire->currentTrash !== 'hide';
    $ariaSort = fn (?string $sortKey) => $currentSort === $sortKey ? ($currentDirection === 'asc' ? 'ascending' : 'descending') : 'none';
    // Written out in full so Tailwind can see every class.
    // Amber and red are also set in a heavier weight, so they do not rely on colour alone.
    $textColors = [
        'zinc' => 'text-zinc-700 dark:text-zinc-400',
        'lime' => 'text-lime-700 dark:text-lime-400',
        'green' => 'text-green-700 dark:text-green-400',
        'sky' => 'text-sky-700 dark:text-sky-400',
        'amber' => 'font-semibold text-amber-600 dark:text-amber-400',
        'red' => 'font-semibold text-red-600 dark:text-red-400',
        'violet' => 'text-violet-700 dark:text-violet-400',
    ];
    // A tinted row keeps an opaque background, because the cells that stay put while the table
    // scrolls sideways take their background from the row.
    $rowColors = [
        'zinc' => 'bg-zinc-50 hover:bg-zinc-100 dark:bg-[color-mix(in_oklab,var(--color-zinc-500)_12%,var(--color-zinc-800))] dark:hover:bg-[color-mix(in_oklab,var(--color-zinc-500)_20%,var(--color-zinc-800))] [&>td:first-child]:shadow-[inset_3px_0_0_var(--color-zinc-500)]',
        'lime' => 'bg-lime-50 hover:bg-lime-100 dark:bg-[color-mix(in_oklab,var(--color-lime-500)_12%,var(--color-zinc-800))] dark:hover:bg-[color-mix(in_oklab,var(--color-lime-500)_20%,var(--color-zinc-800))] [&>td:first-child]:shadow-[inset_3px_0_0_var(--color-lime-500)]',
        'green' => 'bg-green-50 hover:bg-green-100 dark:bg-[color-mix(in_oklab,var(--color-green-500)_12%,var(--color-zinc-800))] dark:hover:bg-[color-mix(in_oklab,var(--color-green-500)_20%,var(--color-zinc-800))] [&>td:first-child]:shadow-[inset_3px_0_0_var(--color-green-500)]',
        'sky' => 'bg-sky-50 hover:bg-sky-100 dark:bg-[color-mix(in_oklab,var(--color-sky-500)_12%,var(--color-zinc-800))] dark:hover:bg-[color-mix(in_oklab,var(--color-sky-500)_20%,var(--color-zinc-800))] [&>td:first-child]:shadow-[inset_3px_0_0_var(--color-sky-500)]',
        'amber' => 'bg-amber-50 hover:bg-amber-100 dark:bg-[color-mix(in_oklab,var(--color-amber-500)_12%,var(--color-zinc-800))] dark:hover:bg-[color-mix(in_oklab,var(--color-amber-500)_20%,var(--color-zinc-800))] [&>td:first-child]:shadow-[inset_3px_0_0_var(--color-amber-500)]',
        'red' => 'bg-red-50 hover:bg-red-100 dark:bg-[color-mix(in_oklab,var(--color-red-500)_12%,var(--color-zinc-800))] dark:hover:bg-[color-mix(in_oklab,var(--color-red-500)_20%,var(--color-zinc-800))] [&>td:first-child]:shadow-[inset_3px_0_0_var(--color-red-500)]',
        'violet' => 'bg-violet-50 hover:bg-violet-100 dark:bg-[color-mix(in_oklab,var(--color-violet-500)_12%,var(--color-zinc-800))] dark:hover:bg-[color-mix(in_oklab,var(--color-violet-500)_20%,var(--color-zinc-800))] [&>td:first-child]:shadow-[inset_3px_0_0_var(--color-violet-500)]',
    ];
    $plainRow = 'bg-white hover:bg-zinc-50 dark:bg-zinc-800 dark:hover:bg-zinc-700';
    $mutedRow = '[&>td]:text-zinc-400 dark:[&>td]:text-zinc-500 [&_img]:opacity-50';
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
    data-table-key="{{ $table->key }}"
    data-page-keys="{{ json_encode($pageKeys) }}"
    data-total="{{ $records->total() }}"
    data-group-values="{{ json_encode($groupValues) }}"
    {{-- What the results depend on, so that the keys of whole groups loaded for selecting are forgotten when it changes. --}}
    data-results-signature="{{ $group && $table->isSelectable ? md5(serialize([$livewire->search, $livewire->filters, $livewire->currentMatch, $livewire->currentTrash, $livewire->toggles, $group->key, $livewire->showOnlySelected, $groupCounts])) : '' }}"
    {{ $attributes->class('relative isolate text-[13px] text-zinc-900 dark:text-zinc-100') }}
>
    <div wire:loading.delay class="absolute inset-x-3 top-0 z-40 h-0.5 animate-pulse rounded-full bg-sky-500"></div>

    {{-- Deferred summaries and group counts are asked for once the server says they are missing. --}}
    @if ($table->defersSummaries)
        <div hidden x-effect="$wire.totalsFor === '' && $wire.loadTotals()"></div>
    @endif

    <x-data-table.toolbar :$livewire :$table />

    {{--
        The page scrolls up and down and the table scrolls sideways, so a wide table never makes the
        whole page scroll sideways. A wrapper that scrolls traps `position: sticky`, so the column
        headers are kept at the top of the window by the script instead. The wrapper is positioned so
        that text for screen readers, which is taken out of the flow, scrolls with the table and does
        not widen the page from a cell far to the right.
    --}}
    <div data-table-scroll class="relative overflow-x-auto">
        <table class="w-full min-w-max border-separate border-spacing-0 [&_tbody_tr:last-child_td]:border-b-0">
            <thead>
                <tr>
                    @if ($table->isSelectable)
                    <th class="{{ $headerCell }} sticky left-0 z-30 w-10 !pe-1 text-left">
                        <div class="flex items-center">
                            <flux:checkbox
                                aria-label="{{ __('Select all :count on page', ['count' => count($pageKeys)]) }}"
                                x-bind:checked="allOnPage"
                                x-bind:data-indeterminate="count > 0 && ! allOnPage"
                                x-on:click="togglePage()"
                            />
                        </div>

                        {{-- Bulk actions bar, overlays the column headers while rows are selected. A narrow screen has its own at the bottom of the window. --}}
                        <div x-show="count > 0" x-cloak class="absolute inset-y-0 left-10 flex w-max items-center gap-1.5 bg-zinc-100 pe-4 max-sm:hidden dark:bg-zinc-900">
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
                                    data-form="{{ $action->hasForm() ? '1' : '' }}"
                                    x-on:click="runAction($el)"
                                >{{ $action->label }}</flux:button>
                            @endforeach

                            @if ($table->bulkEditColumns() !== [])
                                <flux:button variant="filled" size="xs" icon="pencil-square" icon:variant="micro" x-on:click="$flux.modal('data-table-bulk-edit').show()">
                                    {{ __('Edit') }}
                                </flux:button>
                            @endif

                            @if ($table->exportName !== null && $table->exportsSelectedInline && $table->hasExportFormatMenu())
                                <flux:dropdown>
                                    <flux:button variant="filled" size="xs" icon="arrow-down-tray" icon:variant="micro">
                                        {{ __('Export selected') }}
                                    </flux:button>

                                    <flux:menu class="min-w-[11rem]">
                                        @foreach ($table->exportFormats as $format)
                                            <flux:menu.item wire:key="export-selected-inline-{{ $format->key }}" wire:click="exportSelected({{ Js::from($format->key) }})">{{ $format->label }}</flux:menu.item>
                                        @endforeach
                                    </flux:menu>
                                </flux:dropdown>
                            @elseif ($table->exportName !== null && $table->exportsSelectedInline)
                                <flux:button variant="filled" size="xs" icon="arrow-down-tray" icon:variant="micro" wire:click="exportSelected">
                                    {{ __('Export selected') }}
                                </flux:button>
                            @endif

                            @if ($menuActions !== [] || $exportsInMenu || $showsTrash)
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
                                    data-form="{{ $action->hasForm() ? '1' : '' }}"
                                                x-on:click="runAction($el)"
                                            >{{ $action->label }}</flux:menu.item>
                                        @endforeach

                                        @if ($exportsInMenu)
                                            @if ($menuActions !== [])
                                                <flux:menu.separator />
                                            @endif

                                            @if ($table->hasExportFormatMenu())
                                                <flux:menu.submenu icon:variant="outline" icon="arrow-down-tray" :heading="__('Export selected')">
                                                    @foreach ($table->exportFormats as $format)
                                                        <flux:menu.item wire:key="export-selected-{{ $format->key }}" wire:click="exportSelected({{ Js::from($format->key) }})">{{ $format->label }}</flux:menu.item>
                                                    @endforeach
                                                </flux:menu.submenu>
                                            @else
                                                <flux:menu.item icon:variant="outline" icon="arrow-down-tray" wire:click="exportSelected">
                                                    {{ __('Export selected') }}
                                                </flux:menu.item>
                                            @endif
                                        @endif

                                        {{-- While deleted records are shown, the selected ones among them can be restored or deleted for good. --}}
                                        @if ($showsTrash)
                                            @if ($menuActions !== [] || $exportsInMenu)
                                                <flux:menu.separator />
                                            @endif

                                            <flux:menu.item icon:variant="outline" icon="arrow-uturn-left" wire:click="runTrashAction('restore')">
                                                {{ __('Restore') }}
                                            </flux:menu.item>

                                            @if ($table->canForceDelete())
                                                <flux:menu.item
                                                    icon:variant="outline"
                                                    icon="trash"
                                                    variant="danger"
                                                    data-scope="trash"
                                                    data-key="forceDelete"
                                                    data-confirm-title="{{ __('Delete forever?') }}"
                                                    data-confirm-message="{{ __('This can\'t be undone.') }}"
                                                    x-on:click="runAction($el)"
                                                >{{ __('Delete forever') }}</flux:menu.item>
                                            @endif
                                        @endif
                                    </flux:menu>
                                </flux:dropdown>
                            @endif
                        </div>
                    </th>
                    @endif

                    <th class="{{ $headerCell }} sticky z-20 text-left {{ $primaryOffset }}" @if ($primary->sortKey) aria-sort="{{ $ariaSort($primary->sortKey) }}" @endif>
                        <span x-bind:class="count > 0 && 'sm:invisible'" class="inline-flex items-center gap-1.5">
                            {{-- Folds every group, or opens them all again when every one is folded. --}}
                            @if ($group)
                                <button
                                    type="button"
                                    data-collapse="{{ __('Collapse all groups') }}"
                                    data-expand="{{ __('Expand all groups') }}"
                                    x-on:click="toggleAllGroups()"
                                    x-bind:aria-label="allCollapsed ? $el.dataset.expand : $el.dataset.collapse"
                                    x-bind:aria-expanded="! allCollapsed"
                                    {{-- Pulled back by the cell's padding beyond a group heading's, so it lines up with the groups' arrows. --}}
                                    @class([
                                        'inline-flex cursor-pointer rounded p-0.5 text-zinc-500 outline-sky-600 hover:text-zinc-900 focus-visible:outline-2 dark:text-zinc-400 dark:hover:text-zinc-100',
                                        $table->isSelectable ? '-ms-2.5' : '-ms-0.5',
                                    ])
                                >
                                    <flux:icon name="chevrons-down-up" class="size-3.5" x-show="! allCollapsed" />
                                    <flux:icon name="chevrons-up-down" class="size-3.5" x-show="allCollapsed" x-cloak />
                                </button>
                            @endif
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
                            @if ($table->hasResizableColumns)
                                <span
                                    x-on:pointerdown="startResize($event, '{{ $columnKey }}')"
                                    x-on:dblclick="$wire.setColumnWidth('{{ $columnKey }}')"
                                    class="absolute inset-y-1 right-0 w-1.5 cursor-col-resize rounded-full opacity-0 group-hover/head:bg-zinc-300 group-hover/head:opacity-100 hover:!bg-sky-500 dark:group-hover/head:bg-zinc-600"
                                    aria-hidden="true"
                                ></span>
                            @endif

                            <span class="inline-flex items-center gap-1 align-middle" x-bind:class="count > 0 && 'sm:invisible'">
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

                                @if ($column->description)
                                    <flux:tooltip :content="$column->description" position="bottom">
                                        <button
                                            type="button"
                                            aria-label="{{ $column->label }}: {{ $column->description }}"
                                            class="flex cursor-help rounded text-zinc-400 outline-offset-2 outline-sky-600 hover:text-zinc-600 focus-visible:outline-2 dark:text-zinc-500 dark:hover:text-zinc-300"
                                        >
                                            <flux:icon name="information-circle" variant="micro" class="size-3.5" />
                                        </button>
                                    </flux:tooltip>
                                @endif
                            </span>
                        </th>
                    @endforeach

                    <th class="{{ $headerCell }} sticky right-0 z-30 {{ $actionsCellWidth }}">
                        <span class="sr-only">{{ __('Actions') }}</span>

                        @if ($table->isSelectable)
                            <div x-show="count > 0" x-cloak class="absolute inset-y-0 right-3 flex w-max items-center bg-zinc-100 ps-3 max-sm:hidden dark:bg-zinc-900">
                                <flux:switch wire:model.live="showOnlySelected" :label="__('Show all selected')" align="left" />
                            </div>
                        @endif
                    </th>
                </tr>
            </thead>

            <tbody wire:loading.class.delay="opacity-60" class="transition-opacity">
                @forelse ($records as $record)
                    @php($recordKey = (string) $record->getKey())
                    @php($recordTitle = $primary->value($record))
                    @php($groupValue = $group?->valueFor($record))
                    {{-- A record in the trash is shown faded, cannot be opened or edited, and only offers the trash's own actions. --}}
                    @php($isTrashed = $table->isTrashed($record))
                    @php($recordUrl = $isTrashed ? null : $table->recordUrlFor($record))
                    @php($rowColor = $isTrashed ? null : $table->rowColorFor($record))
                    @php($canExpand = $table->canExpand($record))
                    @php($isExpanded = $canExpand && in_array($recordKey, $livewire->expanded, true))

                    {{-- A heading opens each group, and again on the next page when the group continues there. --}}
                    @if ($group && $groupValue !== $previousGroupValue)
                        @php($previousGroupValue = $groupValue)

                        <tr wire:key="group-{{ $groupValue }}">
                            {{-- The group's own checkbox selects its rows on this page. --}}
                            @if ($table->isSelectable)
                                {{-- The group's value, its loaded keys and its size, or null while the size is still loading. --}}
                                @php($groupArgs = Js::from($groupValue).', '.Js::from($groupPageKeys[$groupValue] ?? []).', '.Js::from($awaitsTotals ? null : ($groupCounts[$groupValue] ?? 0)))
                                <td class="sticky left-0 z-[5] w-10 border-b border-zinc-100 bg-zinc-50 py-1.5 ps-3 pe-1 dark:border-zinc-700/60 dark:bg-zinc-900">
                                    <div class="flex items-center">
                                        <flux:checkbox
                                            aria-label="{{ __('Select all in :group', ['group' => $group->titleFor($record)]) }}"
                                            x-bind:checked="groupSelection({{ $groupArgs }}) === 'all'"
                                            x-bind:data-indeterminate="groupSelection({{ $groupArgs }}) === 'some'"
                                            x-on:click="toggleGroupSelection({{ $groupArgs }})"
                                        />
                                    </div>
                                </td>
                            @endif
                            <td colspan="{{ count($visibleColumns) + $fixedCells - ($table->isSelectable ? 1 : 0) }}" class="border-b border-zinc-100 bg-zinc-50 p-0 dark:border-zinc-700/60 dark:bg-zinc-900/60">
                                <button
                                    type="button"
                                    x-on:click="toggleGroup({{ Js::from($groupValue) }})"
                                    x-bind:aria-expanded="! isCollapsed({{ Js::from($groupValue) }})"
                                    @class([
                                        'sticky flex cursor-pointer items-center gap-2 py-1.5 pe-3 font-medium outline-sky-600 focus-visible:outline-2',
                                        $table->isSelectable ? 'left-10 ps-1' : 'left-0 ps-3',
                                    ])
                                >
                                    <flux:icon
                                        name="chevron-down"
                                        class="size-3.5 text-zinc-500 transition-transform"
                                        x-bind:class="isCollapsed({{ Js::from($groupValue) }}) && '-rotate-90'"
                                    />
                                    {{ $group->titleFor($record) }}
                                    @if ($awaitsTotals)
                                        <flux:skeleton animate="shimmer" class="h-3.5 w-6 rounded" />
                                    @else
                                        <span class="font-normal text-zinc-500 tabular-nums dark:text-zinc-400">{{ number_format($groupCounts[$groupValue] ?? 0) }}</span>
                                    @endif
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
                            'group has-[td[data-select]_[data-checked]]:bg-zinc-100 dark:has-[td[data-select]_[data-checked]]:bg-zinc-700',
                            $rowColors[$rowColor ?? ''] ?? $plainRow,
                            'cursor-pointer' => $recordUrl,
                            $mutedRow => $isTrashed || $rowColor === 'muted',
                        ])
                    >
                        @if ($table->isSelectable)
                            <td data-select class="{{ $bodyCell }} sticky left-0 z-[5] w-10 bg-inherit !pe-1">
                                <div class="flex items-center">
                                    <flux:checkbox
                                        aria-label="{{ __('Select :title', ['title' => $recordTitle]) }}"
                                        x-bind:checked="isSelected({{ Js::from($recordKey) }})"
                                        x-on:click="toggleRow({{ Js::from($recordKey) }}, {{ $loop->index }}, $event)"
                                    />
                                </div>
                            </td>
                        @endif

                        <td class="{{ $bodyCell }} z-[5] bg-inherit sm:sticky {{ $primaryOffset }}">
                            <div class="flex {{ $rowHeight }} items-center gap-3">
                                @if ($canExpand)
                                    <flux:button
                                        variant="ghost"
                                        size="xs"
                                        icon="chevron-right"
                                        icon:variant="micro"
                                        wire:click="toggleExpanded({{ Js::from($recordKey) }})"
                                        aria-expanded="{{ $isExpanded ? 'true' : 'false' }}"
                                        aria-label="{{ $isExpanded ? __('Hide details') : __('Show details') }}: {{ $recordTitle }}"
                                        @class(['-ms-1.5 shrink-0 transition-transform', 'rotate-90' => $isExpanded])
                                    />
                                @elseif ($table->expandView)
                                    {{-- Keeps the titles in line when only some rows can be opened. --}}
                                    <span class="-ms-1.5 size-6 shrink-0"></span>
                                @endif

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
                                        class="max-w-72 rounded font-semibold whitespace-normal outline-offset-2 outline-sky-600 hover:underline focus-visible:outline-2"
                                    >{{ $recordTitle }}</a>
                                @elseif ($table->recordAction)
                                    <button
                                        type="button"
                                        wire:click="{{ $table->recordAction }}({{ Js::from($recordKey) }})"
                                        class="max-w-72 cursor-pointer rounded text-left whitespace-normal font-semibold outline-offset-2 outline-sky-600 hover:underline focus-visible:outline-2"
                                    >{{ $recordTitle }}</button>
                                @else
                                    <span class="max-w-72 font-semibold whitespace-normal">{{ $recordTitle }}</span>
                                @endif

                                @if ($isTrashed)
                                    <span class="inline-flex rounded-lg bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700 dark:bg-red-400/20 dark:text-red-300">
                                        {{ __('Deleted :date', ['date' => ErsanSerkan\DataTable\Column::formatDate($record->getAttribute($table->deletedAtColumn))]) }}
                                    </span>
                                @endif
                            </div>
                        </td>

                        @foreach ($visibleColumns as $columnKey)
                            @php($column = $table->columns[$columnKey])

                            @php($cellColor = $textColors[$column->colorFor($record) ?? ''] ?? null)

                            <td
                                wire:key="cell-{{ $recordKey }}-{{ $columnKey }}"
                                data-column="{{ $columnKey }}"
                                style="{{ $widthStyle($columnKey) }}"
                                @if (isset($widths[$columnKey]) && ! $column->view) title="{{ $column->value($record) }}" @endif
                                @class([$bodyCell, 'overflow-hidden text-ellipsis', $cellColor, 'text-right tabular-nums' => $column->align === 'end', 'text-zinc-600 dark:text-zinc-400' => $column->isMuted && ! $cellColor])
                            >
                                @php($canEdit = ! $isTrashed && $column->isEditableFor($record))
                                @php($cellIcon = $column->iconFor($record))
                                @php($editValue = $canEdit ? $column->editValue($record) : '')

                                {{-- With its field always visible the cell is the field itself, saved when it is left. --}}
                                @if ($canEdit && $column->isEditFieldAlwaysVisible)
                                    <div
                                        wire:key="edit-{{ $recordKey }}-{{ $columnKey }}-{{ md5($editValue) }}"
                                        x-data="dataTableField({{ Js::from($recordKey) }}, {{ Js::from($columnKey) }}, {{ Js::from($editValue) }}, {{ Js::from($column->editOptions === null && $column->editsNumber()) }})"
                                        @class(['flex flex-col', 'items-end' => $column->align === 'end', 'items-start' => $column->align !== 'end'])
                                    >
                                        <div @class(['max-w-full', 'w-full' => isset($widths[$columnKey]), 'w-24' => ! isset($widths[$columnKey]) && $column->editsNumber(), 'w-48' => ! isset($widths[$columnKey]) && ! $column->editsNumber()])>
                                            @if ($column->editOptions !== null)
                                                <flux:select
                                                    size="xs"
                                                    x-ref="field"
                                                    x-model="draft"
                                                    x-on:focus="enter()"
                                                    x-on:blur="leave()"
                                                    x-on:change="save()"
                                                    x-on:keydown.escape.stop="revert()"
                                                    x-on:keydown.tab="move($event, $event.shiftKey ? -1 : 1)"
                                                    x-bind:aria-invalid="error !== ''"
                                                    data-table-field
                                                    aria-label="{{ __('Edit :column', ['column' => Str::lower($column->label)]) }}: {{ $recordTitle }}"
                                                >
                                                    @foreach ($column->editOptions as $optionValue => $optionLabel)
                                                        <flux:select.option value="{{ $optionValue }}">{{ $optionLabel }}</flux:select.option>
                                                    @endforeach
                                                </flux:select>
                                            @else
                                                {{-- A number is typed as text, so that a decimal comma can be typed too. --}}
                                                <flux:input
                                                    size="xs"
                                                    x-ref="field"
                                                    x-model="draft"
                                                    x-on:focus="enter()"
                                                    x-on:blur="leave(true)"
                                                    x-on:keydown.enter.prevent="$el.blur()"
                                                    x-on:keydown.escape.stop="revert()"
                                                    x-on:keydown.tab="move($event, $event.shiftKey ? -1 : 1)"
                                                    x-on:keydown.down="move($event, 1)"
                                                    x-on:keydown.up="move($event, -1)"
                                                    x-bind:readonly="saving"
                                                    x-bind:aria-invalid="error !== ''"
                                                    type="text"
                                                    :inputmode="$column->editsNumber() ? 'decimal' : null"
                                                    autocomplete="off"
                                                    data-table-field
                                                    aria-label="{{ __('Edit :column', ['column' => Str::lower($column->label)]) }}: {{ $recordTitle }}"
                                                    :class:input="$column->editsNumber() ? 'text-right tabular-nums' : ''"
                                                />
                                            @endif
                                        </div>

                                        <p x-show="error" x-cloak x-text="error" class="mt-1 max-w-56 text-xs whitespace-normal text-red-600 dark:text-red-400" role="alert"></p>
                                    </div>
                                @else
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

                                    @if ($cellIcon)
                                        <flux:icon :name="$cellIcon" variant="micro" class="me-1 inline size-3.5 align-[-2px]" />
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

                                    {{-- Copies the value, and shows a tick for a moment once it has. Seen on hover, or always where there is none. --}}
                                    @if ($column->isCopyable && ! $canEdit && ! $column->view && ($copyValue = $column->copyValue($record)) !== '')
                                        <button
                                            type="button"
                                            x-data="{ copied: false }"
                                            x-on:click.stop="navigator.clipboard.writeText({{ Js::from($copyValue) }}).then(() => { copied = true; setTimeout(() => copied = false, 1500) })"
                                            aria-label="{{ __('Copy :column', ['column' => Str::lower($column->label)]) }}: {{ $recordTitle }}"
                                            title="{{ __('Copy') }}"
                                            class="ms-0.5 inline-flex cursor-pointer rounded p-0.5 align-[-3px] text-zinc-400 opacity-0 outline-sky-600 group-hover:opacity-100 hover:text-zinc-700 focus-visible:opacity-100 focus-visible:outline-2 dark:text-zinc-500 dark:hover:text-zinc-200 [@media(hover:none)]:opacity-100"
                                        >
                                            <flux:icon name="clipboard" variant="micro" class="size-3.5" x-show="! copied" />
                                            <flux:icon name="check" variant="micro" class="size-3.5 text-green-600 dark:text-green-400" x-show="copied" x-cloak />
                                        </button>
                                    @endif

                                    @if ($canEdit)
                                            </button>

                                            {{-- Flux puts these attributes on the field itself, so the wrapper is what gets hidden. --}}
                                            <div x-show="editing" x-cloak @class(['-mx-1.5 max-w-full', 'w-24' => $column->editsNumber(), 'w-48' => ! $column->editsNumber()])>
                                                @if ($column->editOptions !== null)
                                                    <flux:select
                                                        size="xs"
                                                        x-ref="field"
                                                        x-model="draft"
                                                        x-on:change="save()"
                                                        x-on:blur="cancel()"
                                                        x-on:keydown.escape.stop="cancel()"
                                                        aria-label="{{ $column->label }}"
                                                    >
                                                        @foreach ($column->editOptions as $optionValue => $optionLabel)
                                                            <flux:select.option value="{{ $optionValue }}">{{ $optionLabel }}</flux:select.option>
                                                        @endforeach
                                                    </flux:select>
                                                @else
                                                    <flux:input
                                                        size="xs"
                                                        x-ref="field"
                                                        x-model="draft"
                                                        x-on:keydown.enter.prevent="save()"
                                                        x-on:keydown.escape.stop="cancel()"
                                                        x-on:blur="save()"
                                                        :type="$column->editsNumber() ? 'number' : 'text'"
                                                        step="any"
                                                        aria-label="{{ $column->label }}"
                                                        :class:input="$column->editsNumber() ? 'text-right tabular-nums' : ''"
                                                    />
                                                @endif
                                            </div>

                                            <p x-show="error" x-cloak x-text="error" class="mt-1 max-w-56 text-xs whitespace-normal text-red-600 dark:text-red-400" role="alert"></p>
                                        </div>
                                    @endif
                                @endif
                            </td>
                        @endforeach

                        <td class="{{ $bodyCell }} sticky right-0 z-[5] {{ $actionsCellWidth }} bg-inherit !px-1.5">
                            @php($rowActions = $isTrashed ? [] : array_filter($table->rowActions, fn ($action) => $action->isVisibleFor($record)))
                            @php($rowMenuActions = array_filter($rowActions, fn ($action) => ! $action->isInline))
                            {{-- A coloured or labelled button is always shown, so then each plain icon button hides on its own (see data-table.css). --}}
                            @php($hasProminentButtons = collect($rowActions)->contains(fn ($action) => $action->isInline && $action->hasProminentButton()))

                            {{-- Shown while the row is hovered, focused or has its menu open, and always on touch screens. --}}
                            <div @class([
                                'flex items-center justify-end gap-1' => $hasProminentButtons,
                                'flex items-center justify-end gap-0.5 opacity-0 group-hover:opacity-100 focus-within:opacity-100 has-[[data-open]]:opacity-100 [@media(hover:none)]:opacity-100' => ! $hasProminentButtons,
                            ])>
                                @if ($table->recordAction && ! $isTrashed)
                                    <flux:button
                                        :data-reveals-on-row-hover="$hasProminentButtons"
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
                                        :data-reveals-on-row-hover="$hasProminentButtons && ! $action->hasProminentButton()"
                                        icon:variant="outline"
                                        :variant="$action->inlineVariant()"
                                        :color="$action->color"
                                        size="xs"
                                        :icon="$action->icon ?? 'bolt'"
                                        :href="$action->urlFor($record)"
                                        aria-label="{{ $action->label }}: {{ $recordTitle }}"
                                        data-key="{{ $action->key }}"
                                        data-record="{{ $recordKey }}"
                                        data-record-title="{{ $recordTitle }}"
                                        data-confirm-title="{{ $action->confirmTitle }}"
                                        data-confirm-message="{{ $action->confirmMessage }}"
                                        data-form="{{ $action->hasForm() ? '1' : '' }}"
                                        x-on:click="runAction($el)"
                                    >{{ $action->showsLabel ? $action->label : '' }}</flux:button>
                                @endforeach

                                @if ($rowMenuActions !== [])
                                    <flux:dropdown align="end" :data-reveals-on-row-hover="$hasProminentButtons">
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
                                    data-form="{{ $action->hasForm() ? '1' : '' }}"
                                                    x-on:click="runAction($el)"
                                                >{{ $action->label }}</flux:menu.item>
                                            @endforeach
                                        </flux:menu>
                                    </flux:dropdown>
                                @endif

                                @if ($isTrashed)
                                    <flux:dropdown align="end">
                                        <flux:button
                                            icon:variant="outline"
                                            variant="ghost"
                                            size="xs"
                                            icon="ellipsis-horizontal"
                                            aria-label="{{ __('Actions for :title', ['title' => $recordTitle]) }}"
                                        />

                                        <flux:menu class="min-w-[12rem]">
                                            <flux:menu.item
                                                wire:key="trash-{{ $recordKey }}-restore"
                                                icon:variant="outline"
                                                icon="arrow-uturn-left"
                                                wire:click="runTrashAction('restore', {{ Js::from($recordKey) }})"
                                            >{{ __('Restore') }}</flux:menu.item>

                                            @if ($table->canForceDelete())
                                                <flux:menu.item
                                                    wire:key="trash-{{ $recordKey }}-force-delete"
                                                    icon:variant="outline"
                                                    icon="trash"
                                                    variant="danger"
                                                    data-scope="trash"
                                                    data-key="forceDelete"
                                                    data-record="{{ $recordKey }}"
                                                    data-record-title="{{ $recordTitle }}"
                                                    data-confirm-title="{{ __('Delete forever?') }}"
                                                    data-confirm-message="{{ __('This can\'t be undone.') }}"
                                                    x-on:click="runAction($el)"
                                                >{{ __('Delete forever') }}</flux:menu.item>
                                            @endif
                                        </flux:menu>
                                    </flux:dropdown>
                                @endif
                            </div>
                        </td>
                    </tr>

                    {{-- The details of an open row. Its view is only rendered while the row is open. --}}
                    @if ($isExpanded)
                        <tr
                            wire:key="details-{{ $recordKey }}-{{ $group?->key }}"
                            @if ($group) x-show="! isCollapsed({{ Js::from($groupValue) }})" @endif
                        >
                            <td colspan="{{ count($visibleColumns) + $fixedCells }}" class="border-b border-zinc-100 bg-zinc-50 p-0 dark:border-zinc-700/60 dark:bg-zinc-900/60">
                                {{-- As wide as the table's visible area and held to its start, so it stays in view while the table scrolls sideways. --}}
                                <div class="sticky left-0 box-border w-[var(--data-table-width,100%)] px-4 py-3 whitespace-normal">
                                    @include($table->expandView, ['record' => $record])
                                </div>
                            </td>
                        </tr>
                    @endif

                    {{-- Scrolling this row into view loads the next batch. Its key changes with every batch so it fires again. --}}
                    @if ($table->isInfinite && $loop->last && $records->hasMorePages())
                        <tr wire:key="load-more-{{ $records->count() }}">
                            <td colspan="{{ count($visibleColumns) + $fixedCells }}" class="px-3 py-3 text-center text-zinc-500 dark:text-zinc-400">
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
                        <td colspan="{{ count($visibleColumns) + $fixedCells }}" class="px-4 py-16 text-center">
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
            @php($summaryColumns = $livewire->summaryColumns())
            @php($summaries = match (true) {
                $summaryColumns === [] => [],
                $table->defersSummaries => $deferredTotals['summaries'] ?? [],
                default => $livewire->summaries,
            })

            @if ($summaryColumns !== [] && $records->total() > 0)
                @php($summaryCell = 'border-t border-zinc-200 bg-zinc-50 px-3 py-2 font-medium whitespace-nowrap first:rounded-es-lg last:rounded-ee-lg dark:border-zinc-700 dark:bg-zinc-900')

                <tfoot>
                    <tr>
                        @if ($table->isSelectable)
                            <td class="{{ $summaryCell }}"></td>
                        @endif

                        <td class="{{ $summaryCell }} text-zinc-600 dark:text-zinc-400">{{ $table->recordCount($records->total()) }}</td>

                        @foreach ($visibleColumns as $columnKey)
                            @php($column = $table->columns[$columnKey])

                            <td
                                wire:key="summary-{{ $columnKey }}"
                                @class([$summaryCell, 'text-right tabular-nums' => $column->align === 'end'])
                            >
                                @if ($awaitsTotals && in_array($columnKey, $summaryColumns, true))
                                    <flux:skeleton animate="shimmer" class="inline-block h-3.5 w-16 rounded align-middle" />
                                @endif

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

    {{--
        A second scrollbar for a table too wide for its space, held at the bottom of the window while
        the table's own is further down the page. The script sizes it, shows it and keeps the two in step.
    --}}
    <div data-table-scrollbar wire:ignore aria-hidden="true" class="sticky bottom-0 z-30 -mt-3 h-3 overflow-x-auto overflow-y-hidden" style="display: none">
        <div class="h-px"></div>
    </div>

    {{--
        What floats at the bottom of the window: the page navigation, only when there is more than one page
        to move between, and on a narrow screen the selection. The row itself lets clicks through to the table.
    --}}
    <div class="pointer-events-none sticky bottom-4 z-30 flex flex-wrap items-center gap-x-2">
    @if ($table->isInfinite)
        @if ($records->hasMorePages())
            <div
                class="pointer-events-auto mt-3 w-fit rounded-full border border-zinc-200 bg-white px-3 py-1.5 font-medium tabular-nums shadow-lg dark:border-zinc-600 dark:bg-zinc-800"
                aria-live="polite"
            >
                {{ $records->count() }}
                <span class="font-normal text-zinc-400">/ {{ $records->total() }}</span>
            </div>
        @endif
    @elseif ($records->hasPages() || $records->total() > min($table->perPageOptions))
        <nav
            class="pointer-events-auto mt-3 flex w-fit items-center gap-0.5 rounded-full border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-600 dark:bg-zinc-800"
            aria-label="{{ __('Pagination navigation') }}"
        >
            <flux:button icon:variant="outline" variant="ghost" size="sm" icon="chevron-left" class="!rounded-full" wire:click="previousPage" :disabled="$records->onFirstPage()" aria-label="{{ __('Previous') }}" />

            <flux:dropdown position="top" align="center">
                <flux:button variant="ghost" size="sm" class="min-w-14 !rounded-full tabular-nums" aria-label="{{ __('Rows per page') }}">
                    {{ $records->firstItem() ?? 0 }}-{{ $records->lastItem() ?? 0 }}
                    {{-- The total is left out when every record is on the page. On a narrow screen it makes room for the selection while rows are selected. --}}
                    @if ($table->showsPaginationTotal && $records->hasPages())
                        <span class="font-normal text-zinc-500 dark:text-zinc-400" x-bind:class="count > 0 && 'max-sm:hidden'">/ {{ number_format($records->total()) }}</span>
                    @endif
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

    {{-- On a narrow screen the selection and what can be done with it sit beside the page navigation, or in the middle without one. Every action is in the one menu there. --}}
    @if ($table->isSelectable)
        @php($hasBulkEdit = $table->bulkEditColumns() !== [])

        <div
            x-show="count > 0"
            x-cloak
            class="pointer-events-auto ms-auto mt-3 flex w-fit items-center gap-0.5 rounded-full border border-zinc-200 bg-white p-1 shadow-lg only:mx-auto sm:hidden dark:border-zinc-600 dark:bg-zinc-800"
        >
            <flux:dropdown position="top" align="start">
                <flux:button icon:variant="outline" variant="ghost" size="sm" icon:trailing="chevron-down" class="!rounded-full tabular-nums">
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

                    <flux:menu.item
                        :icon="$livewire->showOnlySelected ? 'check' : null"
                        icon:variant="outline"
                        x-on:click="$wire.set('showOnlySelected', ! $wire.showOnlySelected)"
                    >{{ __('Show all selected') }}</flux:menu.item>

                    <flux:menu.item x-on:click="clearSelection()">{{ __('Unselect all') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>

            @if ($table->bulkActions !== [] || $hasBulkEdit || $table->exportName !== null || $showsTrash)
                <flux:dropdown position="top" align="end">
                    <flux:button variant="filled" size="sm" class="!rounded-full">{{ __('Actions') }}</flux:button>

                    <flux:menu class="min-w-[15rem]">
                        @if ($hasBulkEdit)
                            <flux:menu.item icon:variant="outline" icon="pencil-square" x-on:click="$flux.modal('data-table-bulk-edit').show()">
                                {{ __('Edit') }}
                            </flux:menu.item>
                        @endif

                        @foreach ($table->bulkActions as $action)
                            @if (($action->hasSeparatorBefore && ! $loop->first) || ($loop->first && $hasBulkEdit))
                                <flux:menu.separator />
                            @endif

                            <flux:menu.item
                                wire:key="bulk-narrow-{{ $action->key }}"
                                icon:variant="outline"
                                :icon="$action->icon"
                                :variant="$action->isDanger ? 'danger' : 'default'"
                                data-key="{{ $action->key }}"
                                data-modal="{{ $action->modal }}"
                                data-confirm-title="{{ $action->confirmTitle }}"
                                data-confirm-message="{{ $action->confirmMessage }}"
                                data-form="{{ $action->hasForm() ? '1' : '' }}"
                                x-on:click="runAction($el)"
                            >{{ $action->label }}</flux:menu.item>
                        @endforeach

                        @if ($table->exportName !== null)
                            @if ($table->bulkActions !== [] || $hasBulkEdit)
                                <flux:menu.separator />
                            @endif

                            @if ($table->hasExportFormatMenu())
                                <flux:menu.submenu icon:variant="outline" icon="arrow-down-tray" :heading="__('Export selected')">
                                    @foreach ($table->exportFormats as $format)
                                        <flux:menu.item wire:key="export-selected-narrow-{{ $format->key }}" wire:click="exportSelected({{ Js::from($format->key) }})">{{ $format->label }}</flux:menu.item>
                                    @endforeach
                                </flux:menu.submenu>
                            @else
                                <flux:menu.item icon:variant="outline" icon="arrow-down-tray" wire:click="exportSelected">
                                    {{ __('Export selected') }}
                                </flux:menu.item>
                            @endif
                        @endif

                        @if ($showsTrash)
                            @if ($table->bulkActions !== [] || $hasBulkEdit || $table->exportName !== null)
                                <flux:menu.separator />
                            @endif

                            <flux:menu.item icon:variant="outline" icon="arrow-uturn-left" wire:click="runTrashAction('restore')">
                                {{ __('Restore') }}
                            </flux:menu.item>

                            @if ($table->canForceDelete())
                                <flux:menu.item
                                    icon:variant="outline"
                                    icon="trash"
                                    variant="danger"
                                    data-scope="trash"
                                    data-key="forceDelete"
                                    data-confirm-title="{{ __('Delete forever?') }}"
                                    data-confirm-message="{{ __('This can\'t be undone.') }}"
                                    x-on:click="runAction($el)"
                                >{{ __('Delete forever') }}</flux:menu.item>
                            @endif
                        @endif
                    </flux:menu>
                </flux:dropdown>
            @endif
        </div>
    @endif
    </div>

    <x-data-table.dialogs :$livewire />
</div>
