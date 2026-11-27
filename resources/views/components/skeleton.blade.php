@props(['livewire', 'table'])

@php
    $columnCount = count($livewire->visibleColumns) + 1;
    $block = 'h-3 animate-pulse rounded bg-zinc-200 dark:bg-zinc-700';
    // Different widths per row and column, so the blocks look like text of varying length.
    $widths = ['w-32', 'w-20', 'w-24', 'w-16', 'w-28'];
@endphp

<div
    wire:key="data-table-skeleton"
    wire:init="loadTable"
    role="status"
    aria-busy="true"
    {{ $attributes->class('text-[13px]') }}
>
    <span class="sr-only">{{ __('Loading...') }}</span>

    <div class="mb-2 flex h-9 items-center gap-3 rounded-xl border border-zinc-200 bg-white px-3 shadow-xs dark:border-zinc-700 dark:bg-zinc-900" aria-hidden="true">
        <div class="{{ $block }} w-12"></div>
        <div class="{{ $block }} w-40"></div>
    </div>

    <div class="overflow-hidden" aria-hidden="true">
        <table class="w-full border-separate border-spacing-0">
            <thead>
                <tr>
                    @for ($column = 0; $column <= $columnCount; $column++)
                        <th class="bg-zinc-100 px-3 py-2.5 text-left first:w-10 first:rounded-s-lg last:rounded-e-lg dark:bg-zinc-900">
                            @if ($column > 0)
                                <div class="{{ $block }} w-14"></div>
                            @endif
                        </th>
                    @endfor
                </tr>
            </thead>

            <tbody>
                @for ($row = 0; $row < 10; $row++)
                    <tr>
                        @for ($column = 0; $column <= $columnCount; $column++)
                            <td class="h-[49px] border-b border-zinc-100 px-3 dark:border-zinc-700/60">
                                <div @class([$block, 'size-4' => $column === 0, $widths[($row + $column) % count($widths)] => $column > 0])></div>
                            </td>
                        @endfor
                    </tr>
                @endfor
            </tbody>
        </table>
    </div>
</div>
