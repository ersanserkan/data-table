<?php

namespace ErsanSerkan\DataTable;

use ErsanSerkan\DataTable\Models\DataTableView;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;

/**
 * Base class for pages built around `<x-data-table>`. Extend it and describe the
 * table in `table()`, or add the WithDataTable trait to a component of your own.
 *
 * The properties below are the computed properties provided by the trait.
 *
 * @property Table $dataTable
 * @property LengthAwarePaginator<int, Model> $records
 * @property array<string, array{operator: string, values: list<string>}> $activeFilters
 * @property list<string> $visibleColumns
 * @property list<string> $orderedColumns
 * @property string $currentSort
 * @property string $currentDirection
 * @property string $currentMatch
 * @property string $currentTrash
 * @property string $currentGroup
 * @property string $currentDensity
 * @property array<string, int> $currentWidths
 * @property array<string, int> $groupCounts
 * @property array<string, string> $summaries
 * @property int $pageSize
 * @property Collection<int, DataTableView> $viewRecords
 * @property Collection<int, DataTableView> $savedViews
 * @property array<string, array{label: string, state: array<string, mixed>}> $presetViews
 * @property array<array-key, string> $viewLabels
 * @property string $defaultViewKey
 * @property array{summaries: array<string, string>, groupCounts: array<array-key, int>}|null $deferredTotals
 * @property bool $isEditableView
 * @property bool $isModified
 */
abstract class DataTableComponent extends Component
{
    use WithDataTable;
}
