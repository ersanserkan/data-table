<?php

namespace ErsanSerkan\DataTable;

use ErsanSerkan\DataTable\Models\DataTableView;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\WithPagination;

/**
 * Gives a Livewire component the state and actions of `<x-data-table>`:
 * search, filters, sorting, column management, pagination, row selection,
 * bulk actions and saved views. The component only describes its table.
 *
 * @phpstan-type FilterState array<string, array{operator: string, values: list<string>}>
 * @phpstan-type ViewState array{search: string, filters: FilterState, sortBy: string, sortDirection: string, columns: list<string>, toggles: list<string>}
 */
trait WithDataTable
{
    use WithPagination;

    public string $view = 'all';

    public string $search = '';

    /** @var array<string, array{operator: string, values: list<string>}> */
    public array $filters = [];

    /** An empty value means the default sort of the table. */
    public string $sortBy = '';

    /** An empty value means the default direction of the table. */
    public string $sortDirection = '';

    /**
     * The visible columns in order. An empty list means the default columns.
     *
     * @var list<string>
     */
    public array $columns = [];

    /** @var list<string> */
    public array $toggles = [];

    /** Zero means the default page size of the table. */
    public int $perPage = 0;

    /**
     * The selected record keys, as sent by the browser.
     *
     * @var array<array-key, mixed>
     */
    public array $selected = [];

    public bool $selectAllResults = false;

    public bool $showOnlySelected = false;

    public string $viewName = '';

    /**
     * Describe the table: its query, columns, filters, sorts and bulk actions.
     */
    abstract protected function table(): Table;

    /**
     * Keep the table state in the query string so it can be shared and bookmarked.
     *
     * @return array<string, array<string, string|bool>>
     */
    protected function queryStringWithDataTable(): array
    {
        // `history: false` replaces the current URL instead of adding a history entry for every change.
        return array_map(fn (array $options): array => [...$options, 'history' => false], [
            'view' => [],
            'search' => ['as' => 'query'],
            'filters' => [],
            'sortBy' => ['as' => 'sort'],
            'sortDirection' => ['as' => 'direction'],
            'columns' => [],
            'toggles' => [],
            'perPage' => ['as' => 'per_page'],
        ]);
    }

    /**
     * Get the table definition, built once per request.
     */
    #[Computed]
    public function dataTable(): Table
    {
        return $this->table();
    }

    /**
     * Get the current page of records.
     *
     * @return LengthAwarePaginator<int, covariant Model>
     */
    #[Computed]
    public function records(): LengthAwarePaginator
    {
        $query = $this->filteredQuery();

        if ($this->showOnlySelected && ! $this->selectAllResults) {
            $query->whereKey($this->selectedKeys());
        }

        $this->dataTable->applySort($query, $this->currentSort, $this->currentDirection);

        return $query->paginate($this->pageSize);
    }

    /**
     * Get the applied filters, limited to known filters and string values.
     *
     * @return array<string, array{operator: string, values: list<string>}>
     */
    #[Computed]
    public function activeFilters(): array
    {
        return $this->normalizeFilters($this->filters, keepEmpty: true);
    }

    /**
     * Get the visible columns in their display order.
     *
     * @return list<string>
     */
    #[Computed]
    public function visibleColumns(): array
    {
        return $this->columns === []
            ? $this->dataTable->defaultColumns()
            : $this->normalizeColumns($this->columns);
    }

    /**
     * Get every column for the column manager: visible ones first, then hidden ones.
     *
     * @return list<string>
     */
    #[Computed]
    public function orderedColumns(): array
    {
        return [...$this->visibleColumns, ...array_diff(array_keys($this->dataTable->columns), $this->visibleColumns)];
    }

    /**
     * Get the key of the sort in use.
     */
    #[Computed]
    public function currentSort(): string
    {
        return isset($this->dataTable->sorts[$this->sortBy]) ? $this->sortBy : $this->dataTable->defaultSort;
    }

    /**
     * Get the direction of the sort in use.
     */
    #[Computed]
    public function currentDirection(): string
    {
        return in_array($this->sortDirection, ['asc', 'desc'], true)
            ? $this->sortDirection
            : $this->dataTable->defaultDirection;
    }

    /**
     * Get the number of records per page, falling back to the default for unsupported sizes.
     */
    #[Computed]
    public function pageSize(): int
    {
        return in_array($this->perPage, $this->dataTable->perPageOptions, true)
            ? $this->perPage
            : $this->dataTable->defaultPerPage();
    }

    /**
     * Get every view row of the current user: saved views and customised built-in views.
     *
     * @return Collection<int, DataTableView>
     */
    #[Computed]
    public function viewRecords(): Collection
    {
        return DataTableView::query()
            ->where('user_id', Auth::id())
            ->where('table', $this->dataTable->key)
            ->orderBy('id')
            ->get();
    }

    /**
     * Get the views saved by the current user.
     *
     * @return Collection<int, DataTableView>
     */
    #[Computed]
    public function savedViews(): Collection
    {
        return $this->viewRecords->whereNull('preset')->values();
    }

    /**
     * Get the built-in views the user has not deleted, with their label and state.
     *
     * @return array<string, array{label: string, state: array<string, mixed>}>
     */
    #[Computed]
    public function presetViews(): array
    {
        $customised = $this->viewRecords->whereNotNull('preset')->keyBy('preset');
        $views = [];

        foreach ($this->dataTable->presetViews as $key => $preset) {
            $record = $customised->get($key);

            if ($record?->is_hidden) {
                continue;
            }

            $views[$key] = [
                'label' => $record->name ?? $preset['label'],
                'state' => $this->normalizeState(
                    $record !== null && $record->state !== []
                        ? $record->state
                        : [...$this->defaultState(), 'filters' => $preset['filters']],
                ),
            ];
        }

        return $views;
    }

    /**
     * Get the labels of the built-in and saved views keyed by view key.
     *
     * @return array<array-key, string>
     */
    #[Computed]
    public function viewLabels(): array
    {
        return ['all' => __('All')]
            + array_map(fn (array $view): string => $view['label'], $this->presetViews)
            + $this->savedViews->pluck('name', 'id')->all();
    }

    /**
     * Determine whether the selected view can be updated, renamed and deleted. Only "All" cannot.
     */
    #[Computed]
    public function isEditableView(): bool
    {
        return isset($this->presetViews[$this->view]) || $this->currentSavedView() !== null;
    }

    /**
     * Determine whether the table state differs from the selected view.
     */
    #[Computed]
    public function isModified(): bool
    {
        return $this->currentState() != $this->stateForView($this->view);
    }

    /**
     * Reset pagination and selection when the result set changes.
     */
    public function updatedWithDataTable(string $property): void
    {
        $root = Str::before($property, '.');

        if (in_array($root, ['search', 'filters', 'toggles'], true)) {
            $this->clearSelection();
        }

        if (in_array($root, ['search', 'filters', 'toggles', 'showOnlySelected', 'sortBy', 'sortDirection', 'perPage'], true)) {
            $this->resetPage();
        }
    }

    /**
     * Sort by the given key, toggling the direction when it is already active.
     */
    public function sort(string $key, ?string $direction = null): void
    {
        if (! isset($this->dataTable->sorts[$key])) {
            return;
        }

        $this->sortDirection = match (true) {
            in_array($direction, ['asc', 'desc'], true) => $direction,
            $this->currentSort === $key => $this->currentDirection === 'asc' ? 'desc' : 'asc',
            default => 'asc',
        };
        $this->sortBy = $key;

        unset($this->currentSort, $this->currentDirection);

        $this->resetPage();
    }

    /**
     * Show or hide a column.
     */
    public function toggleColumn(string $column): void
    {
        if (! isset($this->dataTable->columns[$column])) {
            return;
        }

        $visible = $this->visibleColumns;

        $this->setVisibleColumns(in_array($column, $visible, true)
            ? array_values(array_diff($visible, [$column]))
            : [...$visible, $column]);
    }

    /**
     * Move a column to a new position in the column manager.
     */
    public function reorderColumn(string $column, int $position): void
    {
        $ordered = $this->orderedColumns;

        if (! in_array($column, $ordered, true)) {
            return;
        }

        $visible = $this->visibleColumns;
        $ordered = array_values(array_diff($ordered, [$column]));
        array_splice($ordered, max(0, $position), 0, [$column]);

        $this->setVisibleColumns(array_values(array_intersect($ordered, $visible)));
    }

    /**
     * Turn one of the table's switches on or off.
     */
    public function toggleSwitch(string $key): void
    {
        if (! isset($this->dataTable->toggles[$key])) {
            return;
        }

        $active = $this->normalizeToggles($this->toggles);

        $this->toggles = in_array($key, $active, true)
            ? array_values(array_diff($active, [$key]))
            : [...$active, $key];

        $this->clearSelection();
        $this->resetPage();
    }

    /**
     * Change how many records are shown per page.
     */
    public function setPerPage(int $perPage): void
    {
        if (! in_array($perPage, $this->dataTable->perPageOptions, true)) {
            return;
        }

        $this->perPage = $perPage;

        unset($this->pageSize);

        $this->resetPage();
    }

    /**
     * Add or remove a value of a filter.
     */
    public function toggleFilterValue(string $key, string $value): void
    {
        if (! array_key_exists($value, $this->dataTable->filterOptions($key))) {
            return;
        }

        $filters = $this->activeFilters;
        $values = $filters[$key]['values'] ?? [];

        $filters[$key] = [
            'operator' => $filters[$key]['operator'] ?? 'is',
            'values' => in_array($value, $values, true)
                ? array_values(array_diff($values, [$value]))
                : [...$values, $value],
        ];

        $this->applyFilters($filters);
    }

    /**
     * Switch a filter between "is" and "is not".
     */
    public function setFilterOperator(string $key, string $operator): void
    {
        $filters = $this->activeFilters;

        if (! isset($filters[$key]) || ! isset($this->dataTable->filters[$key]->operators()[$operator])) {
            return;
        }

        $filters[$key]['operator'] = $operator;

        $this->applyFilters($this->normalizeFilters($filters));
    }

    /**
     * Set the date of a date filter, optionally with its operator. An empty date removes the filter.
     * Two dates separated by a slash filter on the range between them, or on that day when they are the same.
     */
    public function setFilterDate(string $key, string $date, ?string $operator = null): void
    {
        $filter = $this->dataTable->filters[$key] ?? null;

        if ($filter === null || ! $filter->isDate()) {
            return;
        }

        $filters = $this->activeFilters;

        $isRange = str_contains($date, '/');
        $dates = array_values(array_unique(explode('/', $date)));
        $operator ??= $filters[$key]['operator'] ?? '';

        $filters[$key] = [
            'operator' => match (true) {
                $isRange => count($dates) === 1 ? 'on' : 'between',
                $operator === 'between' => '',
                default => $operator,
            },
            'values' => $dates,
        ];

        $this->applyFilters($this->normalizeFilters($filters));
    }

    /**
     * Remove a filter.
     */
    public function removeFilter(string $key): void
    {
        $filters = $this->activeFilters;
        unset($filters[$key]);

        $this->applyFilters($filters);
    }

    /**
     * Clear the search term and every filter.
     */
    public function clearFilters(): void
    {
        $this->search = '';

        $this->applyFilters([]);
    }

    /**
     * Switch to a built-in or saved view.
     */
    public function selectView(string $view): void
    {
        $state = $this->stateForView($view);

        if ($state === null) {
            return;
        }

        $this->view = $view;
        $this->applyState($state);
    }

    /**
     * Discard the changes made on top of the selected view.
     */
    public function resetView(): void
    {
        $this->applyState($this->stateForView($this->view) ?? $this->defaultState());
    }

    /**
     * Save the current table state as a new view.
     */
    public function saveViewAs(): void
    {
        $this->validateViewName();

        $view = DataTableView::query()->create([
            'user_id' => Auth::id(),
            'table' => $this->dataTable->key,
            'name' => $this->viewName,
            'state' => $this->currentState(),
        ]);

        $this->forgetViews();

        $this->view = (string) $view->id;
        $this->finishDialog(__('View saved'));
    }

    /**
     * Overwrite the selected view with the current table state.
     */
    public function updateView(): void
    {
        if (isset($this->presetViews[$this->view])) {
            $this->customisePreset($this->view, ['state' => $this->currentState()]);
        } else {
            $this->currentSavedView()?->update(['state' => $this->currentState()]);
        }

        $this->forgetViews();

        Flux::toast(__('View updated'));
    }

    /**
     * Rename the selected view.
     */
    public function renameView(): void
    {
        if (! $this->isEditableView) {
            return;
        }

        $this->validateViewName(isRenaming: true);

        if (isset($this->presetViews[$this->view])) {
            $this->customisePreset($this->view, ['name' => $this->viewName]);
        } else {
            $this->currentSavedView()?->update(['name' => $this->viewName]);
        }

        $this->forgetViews();

        $this->finishDialog(__('View renamed'));
    }

    /**
     * Delete the selected view and return to the "All" view.
     */
    public function deleteView(): void
    {
        if (! $this->isEditableView) {
            return;
        }

        if (isset($this->presetViews[$this->view])) {
            $this->customisePreset($this->view, ['is_hidden' => true, 'name' => '__hidden_'.$this->view]);
        } else {
            $this->currentSavedView()?->delete();
        }

        $this->forgetViews();

        $this->selectView('all');
        $this->finishDialog(__('View deleted'));
    }

    /**
     * Run one of the table's bulk actions on the selected records.
     */
    public function runBulkAction(string $key): void
    {
        $action = $this->dataTable->bulkActions[$key] ?? null;

        if ($action === null) {
            return;
        }

        $message = $action->run($this->selectedQuery());

        unset($this->records);

        $this->clearSelection();
        $this->resetPage();

        Flux::modals()->close();

        if ($message !== null) {
            Flux::toast($message);
        }
    }

    /**
     * Build the query for every record matching the search, filters and switches.
     *
     * @return Builder<covariant Model>
     */
    protected function filteredQuery(): Builder
    {
        $table = $this->dataTable;
        $query = $table->query();

        $table->applySearch($query, $this->search);

        foreach ($this->activeFilters as $key => $filter) {
            $table->filters[$key]->apply($query, $filter['operator'], $filter['values']);
        }

        foreach ($this->normalizeToggles($this->toggles) as $key) {
            $table->toggles[$key]->apply($query);
        }

        return $query;
    }

    /**
     * Build the query for the records targeted by a bulk action.
     *
     * @return Builder<covariant Model>
     */
    protected function selectedQuery(): Builder
    {
        return $this->selectAllResults
            ? $this->filteredQuery()
            : $this->dataTable->query()->whereKey($this->selectedKeys());
    }

    /**
     * Get the number of records targeted by a bulk action.
     */
    protected function selectedCount(): int
    {
        return $this->selectAllResults ? $this->filteredQuery()->count() : count($this->selectedKeys());
    }

    /**
     * Get the selected record keys.
     *
     * @return list<string>
     */
    protected function selectedKeys(): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn (mixed $key): string => is_scalar($key) ? (string) $key : '', $this->selected),
            fn (string $key): bool => $key !== '',
        )));
    }

    /**
     * Clear the row selection.
     */
    protected function clearSelection(): void
    {
        $this->selected = [];
        $this->selectAllResults = false;
        $this->showOnlySelected = false;
    }

    /**
     * Replace the visible columns. A marker keeps "no columns" apart from "default columns".
     *
     * @param  list<string>  $columns
     */
    protected function setVisibleColumns(array $columns): void
    {
        $this->columns = $columns === [] ? ['-'] : $columns;

        unset($this->visibleColumns, $this->orderedColumns);
    }

    /**
     * Replace the filters and reset everything that depends on the result set.
     *
     * @param  array<string, array{operator: string, values: list<string>}>  $filters
     */
    protected function applyFilters(array $filters): void
    {
        $this->filters = $filters;

        unset($this->activeFilters);

        $this->clearSelection();
        $this->resetPage();
    }

    /**
     * Get the state of the table without any customisation.
     *
     * @return ViewState
     */
    protected function defaultState(): array
    {
        return [
            'search' => '',
            'filters' => [],
            'sortBy' => $this->dataTable->defaultSort,
            'sortDirection' => $this->dataTable->defaultDirection,
            'columns' => $this->dataTable->defaultColumns(),
            'toggles' => [],
        ];
    }

    /**
     * Get the current table state in the shape stored on saved views.
     *
     * @return ViewState
     */
    protected function currentState(): array
    {
        return $this->normalizeState([
            'search' => $this->search,
            'filters' => $this->filters,
            'sortBy' => $this->currentSort,
            'sortDirection' => $this->currentDirection,
            'columns' => $this->visibleColumns,
            'toggles' => $this->toggles,
        ]);
    }

    /**
     * Get the state of a built-in or saved view, or null when it does not exist.
     *
     * @return ViewState|null
     */
    protected function stateForView(string $view): ?array
    {
        if ($view === 'all') {
            return $this->defaultState();
        }

        if (isset($this->presetViews[$view])) {
            return $this->normalizeState($this->presetViews[$view]['state']);
        }

        $savedView = ctype_digit($view) ? $this->savedViews->firstWhere('id', (int) $view) : null;

        return $savedView ? $this->normalizeState($savedView->state) : null;
    }

    /**
     * Apply a view state to the table.
     *
     * @param  array<string, mixed>  $state
     */
    protected function applyState(array $state): void
    {
        $state = $this->normalizeState($state);

        $table = $this->dataTable;
        $usesDefaultSort = $state['sortBy'] === $table->defaultSort && $state['sortDirection'] === $table->defaultDirection;

        // Defaults are stored as empty values so they stay out of the query string.
        $this->search = $state['search'];
        $this->sortBy = $usesDefaultSort ? '' : $state['sortBy'];
        $this->sortDirection = $usesDefaultSort ? '' : $state['sortDirection'];
        $this->toggles = $state['toggles'];

        unset($this->currentSort, $this->currentDirection, $this->isModified);

        if ($state['columns'] === $table->defaultColumns()) {
            $this->columns = [];

            unset($this->visibleColumns, $this->orderedColumns);
        } else {
            $this->setVisibleColumns($state['columns']);
        }
        $this->applyFilters($state['filters']);
    }

    /**
     * Reduce a view state to known, comparable values.
     *
     * @param  array<string, mixed>  $state
     * @return ViewState
     */
    protected function normalizeState(array $state): array
    {
        $table = $this->dataTable;
        $sortBy = $state['sortBy'] ?? null;
        $toggles = $this->normalizeToggles((array) ($state['toggles'] ?? []));
        sort($toggles);

        return [
            'search' => trim((string) ($state['search'] ?? '')),
            'filters' => $this->normalizeFilters((array) ($state['filters'] ?? [])),
            'sortBy' => is_string($sortBy) && isset($table->sorts[$sortBy]) ? $sortBy : $table->defaultSort,
            'sortDirection' => in_array($state['sortDirection'] ?? null, ['asc', 'desc'], true)
                ? $state['sortDirection']
                : $table->defaultDirection,
            'columns' => $this->normalizeColumns((array) ($state['columns'] ?? $table->defaultColumns())),
            'toggles' => $toggles,
        ];
    }

    /**
     * Keep only known filters, valid operators and string values.
     *
     * @param  array<array-key, mixed>  $filters
     * @return array<string, array{operator: string, values: list<string>}>
     */
    protected function normalizeFilters(array $filters, bool $keepEmpty = false): array
    {
        $normalized = [];

        foreach ($this->dataTable->filters as $key => $filter) {
            if (! is_array($filters[$key] ?? null)) {
                continue;
            }

            $values = array_values(array_unique(array_filter(
                (array) ($filters[$key]['values'] ?? []),
                fn (mixed $value): bool => is_string($value) && $value !== '',
            )));

            $operators = array_keys($filter->operators());
            $operator = $filters[$key]['operator'] ?? null;
            $operator = in_array($operator, $operators, true) ? $operator : $operators[0];

            if ($filter->isDate()) {
                $values = array_values(array_filter($values, $this->isDate(...)));
                sort($values);

                // A range keeps its first and last day, every other operator compares with one date.
                $values = match (true) {
                    $values === [] => [],
                    $operator === 'between' => [$values[0], $values[count($values) - 1]],
                    default => [$values[0]],
                };
            }

            if ($values === [] && ! $keepEmpty) {
                continue;
            }

            if (! $keepEmpty && ! $filter->isDate()) {
                sort($values);
            }

            $normalized[$key] = [
                'operator' => $operator,
                'values' => $values,
            ];
        }

        return $normalized;
    }

    /**
     * Determine whether a value is a real calendar date in Y-m-d format.
     */
    protected function isDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    /**
     * Keep only known columns, without duplicates.
     *
     * @param  array<array-key, mixed>  $columns
     * @return list<string>
     */
    protected function normalizeColumns(array $columns): array
    {
        return array_values(array_unique(array_intersect(
            array_filter($columns, is_string(...)),
            array_keys($this->dataTable->columns),
        )));
    }

    /**
     * Keep only known switches, without duplicates.
     *
     * @param  array<array-key, mixed>  $toggles
     * @return list<string>
     */
    protected function normalizeToggles(array $toggles): array
    {
        return array_values(array_unique(array_intersect(
            array_filter($toggles, is_string(...)),
            array_keys($this->dataTable->toggles),
        )));
    }

    /**
     * Store the current user's changes to a built-in view.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function customisePreset(string $key, array $attributes): void
    {
        $record = $this->viewRecords->firstWhere('preset', $key)
            ?? new DataTableView([
                'user_id' => Auth::id(),
                'table' => $this->dataTable->key,
                'preset' => $key,
                'name' => $this->presetViews[$key]['label'],
                'state' => [],
            ]);

        $record->fill($attributes)->save();
    }

    /**
     * Drop the cached view lists after a view was added, changed or removed.
     */
    protected function forgetViews(): void
    {
        unset($this->viewRecords, $this->savedViews, $this->presetViews, $this->viewLabels, $this->isEditableView, $this->isModified);
    }

    /**
     * Get the saved view that is currently selected, if any.
     */
    protected function currentSavedView(): ?DataTableView
    {
        return ctype_digit($this->view) ? $this->savedViews->firstWhere('id', (int) $this->view) : null;
    }

    /**
     * Validate the name typed in the save and rename view dialogs: it must differ from every other view.
     */
    protected function validateViewName(bool $isRenaming = false): void
    {
        $this->viewName = trim($this->viewName);

        $takenNames = collect($this->viewLabels)->except($isRenaming ? [$this->view] : [])->values()->all();

        $this->validate([
            'viewName' => ['required', 'string', 'max:40', Rule::notIn($takenNames)],
        ], attributes: ['viewName' => __('view name')]);
    }

    /**
     * Close the open dialog and show a toast message.
     */
    protected function finishDialog(string $message): void
    {
        $this->viewName = '';

        Flux::modals()->close();
        Flux::toast($message);
    }
}
