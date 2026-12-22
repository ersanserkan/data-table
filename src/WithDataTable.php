<?php

namespace ErsanSerkan\DataTable;

use ErsanSerkan\DataTable\Models\DataTableView;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gives a Livewire component the state and actions of `<x-data-table>`:
 * search, filters, sorting, column management, pagination, row selection,
 * grouping, inline editing, rows that open, header, row and bulk actions, a trash, CSV export
 * and saved views. The component only describes its table.
 *
 * @phpstan-type FilterState array<string, array{operator: string, values: list<string>}>
 * @phpstan-type ViewState array{search: string, filters: FilterState, match: string, trash: string, sortBy: string, sortDirection: string, group: string, density: string, widths: array<string, int>, columns: list<string>, toggles: list<string>, perPage: int}
 */
trait WithDataTable
{
    use WithPagination;

    public string $view = 'all';

    public string $search = '';

    /** @var array<string, array{operator: string, values: list<string>}> */
    public array $filters = [];

    /** An empty value means records must match all filters, and "any" means at least one. */
    public string $match = '';

    /** For a table with a trash: empty hides deleted records, "with" shows them too, "only" shows nothing else. */
    public string $trash = '';

    /** An empty value means the default sort of the table. */
    public string $sortBy = '';

    /** An empty value means the default direction of the table. */
    public string $sortDirection = '';

    /** An empty value means the default group of the table, and "none" turns grouping off. */
    public string $group = '';

    /** An empty value means the default density of the table. */
    public string $density = '';

    /**
     * The widths the user dragged columns to, in pixels and keyed by column.
     *
     * @var array<string, int>
     */
    public array $widths = [];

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

    /** Whether a lazy table has moved on from its skeleton to the real table. */
    public bool $isReady = false;

    /**
     * The keys of the rows that are open to show their details.
     *
     * @var list<string>
     */
    public array $expanded = [];

    /**
     * The action whose form is open: whether it is a bulk or a row action, its key and, for a
     * row action, the key of its record.
     *
     * @var array{scope: string, key: string, record: ?string}
     */
    public array $actionForm = ['scope' => '', 'key' => '', 'record' => null];

    /**
     * What the user typed into the open form, keyed by field.
     *
     * @var array<string, mixed>
     */
    public array $actionData = [];

    /** How many records infinite scrolling has loaded. Zero means the first page size. */
    public int $loaded = 0;

    /**
     * The number of records in each view, ready to show. Filled when the views menu opens.
     *
     * @var array<string, string>
     */
    public array $viewCounts = [];

    /**
     * The summaries and group counts of a table that defers them, as they were last loaded.
     *
     * @var array{summaries: array<string, string>, groupCounts: array<array-key, int>}
     */
    public array $totals = ['summaries' => [], 'groupCounts' => []];

    /** The results the loaded totals belong to. Empty while they are waiting to be loaded. */
    public string $totalsFor = '';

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
            'match' => [],
            'trash' => [],
            'sortBy' => ['as' => 'sort'],
            'sortDirection' => ['as' => 'direction'],
            'group' => [],
            'density' => [],
            'widths' => [],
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

        if ($this->showsOnlySelected() && ! $this->selectsAllResults()) {
            $query->whereKey($this->selectedKeys());
        }

        $this->applyOrder($query);

        // Infinite scrolling shows everything loaded so far as one long first page.
        return $this->dataTable->isInfinite
            ? $query->paginate(max($this->pageSize, $this->loaded), page: 1)
            : $query->paginate($this->pageSize);
    }

    /**
     * Replace the skeleton of a lazy table with the table itself.
     */
    public function loadTable(): void
    {
        $this->isReady = true;
    }

    /**
     * Open a row to show its details, or close it again.
     */
    public function toggleExpanded(string $recordKey): void
    {
        if ($this->dataTable->expandView === null) {
            return;
        }

        $expanded = array_values(array_filter($this->expanded, is_string(...)));

        // Only the last hundred opened rows are kept, so the state cannot grow without end.
        $this->expanded = in_array($recordKey, $expanded, true)
            ? array_values(array_diff($expanded, [$recordKey]))
            : array_slice([...$expanded, $recordKey], -100);
    }

    /**
     * Load the next batch of records, for a table that scrolls infinitely.
     */
    public function loadMore(): void
    {
        if (! $this->dataTable->isInfinite || ! $this->records->hasMorePages()) {
            return;
        }

        $this->loaded = $this->records->count() + $this->pageSize;

        unset($this->records);
    }

    /**
     * Get the keys of every result in a group, also those not loaded yet, for its heading to select.
     *
     * @return list<string>
     */
    #[Renderless]
    public function groupKeys(string $value): array
    {
        $group = $this->dataTable->groups[$this->currentGroup] ?? null;

        if ($group === null || ! $this->dataTable->isSelectable) {
            return [];
        }

        $query = $this->filteredQuery();

        if ($this->showsOnlySelected() && ! $this->selectsAllResults()) {
            $query->whereKey($this->selectedKeys());
        }

        $column = $query->qualifyColumn($group->column);

        // Records without a value share the empty group, as in the group counts.
        $value === ''
            ? $query->where(fn (Builder $query) => $query->whereNull($column)->orWhere($column, ''))
            : $query->where($column, $value);

        return $query->toBase()->reorder()->pluck($query->getModel()->getQualifiedKeyName())
            ->map(fn (mixed $key): string => (string) $key)
            ->values()
            ->all();
    }

    /**
     * Go back to the first page, or to the first batch of an infinitely scrolling table.
     */
    protected function backToStart(): void
    {
        $this->loaded = 0;
        $this->expanded = [];

        $this->resetPage();
    }

    /**
     * Get the key of the group in use, or an empty string when the records are not grouped.
     */
    #[Computed]
    public function currentGroup(): string
    {
        $group = $this->group === '' ? $this->dataTable->defaultGroup : $this->group;

        return isset($this->dataTable->groups[$group]) ? $group : '';
    }

    /**
     * Get how the filters combine: "all" of them must match a record, or "any" one of them.
     */
    #[Computed]
    public function currentMatch(): string
    {
        return $this->match === 'any' ? 'any' : 'all';
    }

    /**
     * Get how deleted records are treated: "hide", "with" the others, or "only" them.
     */
    #[Computed]
    public function currentTrash(): string
    {
        return $this->dataTable->hasTrash && in_array($this->trash, ['with', 'only'], true) ? $this->trash : 'hide';
    }

    /**
     * Get the row density in use: compact, default or comfortable. A table without the density
     * choice always uses its default.
     */
    #[Computed]
    public function currentDensity(): string
    {
        return $this->dataTable->hasDensity && in_array($this->density, ['compact', 'default', 'comfortable'], true)
            ? $this->density
            : $this->dataTable->defaultDensity;
    }

    /**
     * Get the width of every column that has one, in pixels: the table's widths with the user's on
     * top. A table whose columns cannot be resized only uses its own.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function currentWidths(): array
    {
        return $this->normalizeWidths([
            ...$this->dataTable->defaultWidths(),
            ...($this->dataTable->hasResizableColumns ? $this->widths : []),
        ]);
    }

    /**
     * Get the number of results in each group, keyed by the group's value.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function groupCounts(): array
    {
        $group = $this->dataTable->groups[$this->currentGroup] ?? null;

        if ($group === null) {
            return [];
        }

        $query = $this->filteredQuery();

        if ($this->showsOnlySelected() && ! $this->selectsAllResults()) {
            $query->whereKey($this->selectedKeys());
        }

        $column = $query->qualifyColumn($group->column);
        $counts = [];

        foreach ($query->toBase()->reorder()->select($column)->selectRaw('count(*) as aggregate')->groupBy($column)->get() as $row) {
            $value = array_values((array) $row)[0];

            $counts[is_scalar($value) ? (string) $value : ''] = (int) $row->aggregate;
        }

        return $counts;
    }

    /**
     * Get the visible columns that have a summary.
     *
     * @return list<string>
     */
    public function summaryColumns(): array
    {
        return array_values(array_filter(
            $this->visibleColumns,
            fn (string $key): bool => $this->dataTable->columns[$key]->summary !== null,
        ));
    }

    /**
     * Get the loaded totals of a table that defers them, or null while they are still to be
     * loaded for the results now shown. The browser asks for them as soon as it sees that.
     *
     * @return array{summaries: array<string, string>, groupCounts: array<array-key, int>}|null
     */
    #[Computed]
    public function deferredTotals(): ?array
    {
        if ($this->totalsFor !== '' && $this->totalsFor === $this->totalsSignature()) {
            return $this->totals;
        }

        $this->totalsFor = '';

        return null;
    }

    /**
     * Work out the summaries and group counts of a table that defers them.
     */
    public function loadTotals(): void
    {
        if (! $this->dataTable->defersSummaries) {
            return;
        }

        $this->totals = ['summaries' => $this->summaries, 'groupCounts' => $this->groupCounts];
        $this->totalsFor = $this->totalsSignature();

        unset($this->deferredTotals);
    }

    /**
     * Describe what the totals depend on: the results, the group and the summarised columns, but
     * not the page or the sort.
     */
    protected function totalsSignature(): string
    {
        return md5(serialize([
            $this->search,
            $this->filters,
            $this->currentMatch,
            $this->currentTrash,
            $this->toggles,
            $this->currentGroup,
            $this->summaryColumns(),
            $this->showsOnlySelected() ? [$this->selectsAllResults(), $this->selectedKeys()] : null,
        ]));
    }

    /**
     * Get the summaries of the visible columns over every result, keyed by column and ready to show.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function summaries(): array
    {
        $columns = array_filter(
            array_map(fn (string $key): Column => $this->dataTable->columns[$key], $this->visibleColumns),
            fn (Column $column): bool => $column->summary !== null,
        );

        if ($columns === []) {
            return [];
        }

        $query = $this->filteredQuery();

        if ($this->showsOnlySelected() && ! $this->selectsAllResults()) {
            $query->whereKey($this->selectedKeys());
        }

        $base = $query->toBase()->reorder();
        $summaries = [];

        foreach ($columns as $column) {
            $value = $base->clone()->aggregate((string) $column->summary, [$column->key]);

            $summaries[$column->key] = $column->formatSummary($query->getModel(), is_scalar($value) ? (string) $value : null);
        }

        return $summaries;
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
        return $this->viewModel()::query()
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
                        : [...$this->defaultState(), 'filters' => $preset['filters'], 'perPage' => $preset['perPage']],
                ),
            ];
        }

        return $views;
    }

    /**
     * Get the labels of the built-in and saved views keyed by view key: "All" first, then the
     * others where the user dragged them, and the ones never dragged in their own order.
     *
     * @return array<array-key, string>
     */
    #[Computed]
    public function viewLabels(): array
    {
        $labels = array_map(fn (array $view): string => $view['label'], $this->presetViews)
            + $this->savedViews->pluck('name', 'id')->all();

        $positions = [];
        $index = 0;

        foreach ($labels as $key => $label) {
            $record = is_int($key)
                ? $this->savedViews->firstWhere('id', $key)
                : $this->viewRecords->firstWhere('preset', $key);

            // A view that was never dragged keeps its place behind the ones that were.
            $positions[$key] = [$record->position ?? PHP_INT_MAX, $index++];
        }

        uksort($labels, fn (int|string $a, int|string $b): int => $positions[$a] <=> $positions[$b]);

        return ['all' => __('All')] + $labels;
    }

    /**
     * Get the key of the view the table opens with for this user: the one the user chose, else
     * the table's own default, else none.
     */
    #[Computed]
    public function defaultViewKey(): string
    {
        $record = $this->viewRecords->firstWhere('is_default', true);
        $key = $record === null ? $this->dataTable->defaultView : (string) ($record->preset ?? $record->id);

        return $key !== 'all' && array_key_exists($key, $this->viewLabels) ? $key : '';
    }

    /**
     * Open the table with the default view, unless the address already says what to show.
     */
    public function mountWithDataTable(): void
    {
        $names = array_map(fn (array $options, string $property): string => (string) ($options['as'] ?? $property), $this->queryStringWithDataTable(), array_keys($this->queryStringWithDataTable()));

        if (array_intersect([...$names, 'page'], array_keys(request()->query())) !== [] || $this->defaultViewKey === '') {
            return;
        }

        $this->selectView($this->defaultViewKey);
    }

    /**
     * Whether the selected view is the one this user chose to open the table with.
     */
    public function isOwnDefaultView(): bool
    {
        $record = $this->viewRecords->firstWhere('is_default', true);

        return $record !== null && (string) ($record->preset ?? $record->id) === $this->view;
    }

    /**
     * Make the selected view the one the table opens with for this user, or stop it being that.
     */
    public function toggleDefaultView(): void
    {
        $wasDefault = $this->isOwnDefaultView();

        $this->viewModel()::query()
            ->where('user_id', Auth::id())
            ->where('table', $this->dataTable->key)
            ->update(['is_default' => false]);

        unset($this->viewRecords);

        if (! $wasDefault && isset($this->presetViews[$this->view])) {
            $this->customisePreset($this->view, ['is_default' => true]);
        } elseif (! $wasDefault) {
            $this->currentSavedView()?->update(['is_default' => true]);
        }

        $this->forgetViews();
    }

    /**
     * Move a view to a new place among the views, counting from zero. "All" holds the first place
     * and stays there.
     */
    public function reorderView(string $view, int $position): void
    {
        $keys = array_map(strval(...), array_values(array_diff(array_keys($this->viewLabels), ['all'])));

        if (! in_array($view, $keys, true)) {
            return;
        }

        $keys = array_values(array_diff($keys, [$view]));

        array_splice($keys, max(0, min($position - 1, count($keys))), 0, [$view]);

        foreach ($keys as $index => $key) {
            if (isset($this->presetViews[$key])) {
                $this->customisePreset($key, ['position' => $index]);
            } else {
                $this->savedViews->firstWhere('id', (int) $key)?->update(['position' => $index]);
            }
        }

        $this->forgetViews();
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
            $this->backToStart();
        }
    }

    /**
     * Group the records by the group with the given key. An empty key turns grouping off.
     */
    public function setGroup(string $key): void
    {
        $table = $this->dataTable;

        if ($key !== '' && ! isset($table->groups[$key])) {
            return;
        }

        // The table's default is stored as an empty value so it stays out of the query string.
        $this->group = match (true) {
            $key === $table->defaultGroup => '',
            $key === '' => 'none',
            default => $key,
        };

        unset($this->currentGroup, $this->groupCounts, $this->records, $this->isModified);

        $this->backToStart();
    }

    /**
     * Set the width of a column in pixels. No width puts the column back to the table's own width.
     */
    public function setColumnWidth(string $column, ?int $width = null): void
    {
        if (! $this->dataTable->hasResizableColumns || ! isset($this->dataTable->columns[$column])) {
            return;
        }

        $widths = $this->normalizeWidths($this->widths);

        if ($width === null) {
            unset($widths[$column]);
        } else {
            $widths[$column] = $width;
        }

        $this->widths = $this->normalizeWidths($widths);

        unset($this->currentWidths, $this->isModified);
    }

    /**
     * Show the records matching all filters, or those matching any one of them.
     */
    public function setMatch(string $match): void
    {
        if (! in_array($match, ['all', 'any'], true)) {
            return;
        }

        $this->match = $match === 'any' ? 'any' : '';

        unset($this->currentMatch, $this->records, $this->summaries, $this->groupCounts, $this->isModified);

        $this->clearSelection();
        $this->backToStart();
    }

    /**
     * Hide deleted records, show them with the others, or show only them.
     */
    public function setTrash(string $trash): void
    {
        if (! $this->dataTable->hasTrash || ! in_array($trash, ['hide', 'with', 'only'], true)) {
            return;
        }

        $this->trash = $trash === 'hide' ? '' : $trash;

        unset($this->currentTrash, $this->records, $this->summaries, $this->groupCounts, $this->isModified);

        $this->clearSelection();
        $this->backToStart();
    }

    /**
     * Restore deleted records, or delete them for good: the given one, or else the selected ones.
     * Only records in the trash are touched, and deleting for good must be allowed by the table.
     */
    public function runTrashAction(string $action, ?string $recordKey = null): void
    {
        $table = $this->dataTable;

        if (! $table->hasTrash || ! in_array($action, ['restore', 'forceDelete'], true)) {
            return;
        }

        if ($action === 'forceDelete' && ! $table->canForceDelete()) {
            return;
        }

        $query = $recordKey === null
            ? $this->selectedQuery(trashed: true)
            : $this->trashAwareQuery()->whereKey($recordKey)->whereNotNull($table->deletedAtColumn);

        $count = 0;
        $restored = [];

        // One at a time, so that the model's own events and cleanup run for every record.
        foreach ($query->lazyById(200) as $record) {
            if ($action === 'forceDelete') {
                $record->forceDelete();
            } elseif (method_exists($record, 'restore')) {
                $record->restore();
                $restored[(string) $record->getKey()] = true;
            }

            $count++;
        }

        unset($this->records, $this->summaries, $this->groupCounts, $this->deferredTotals);

        $this->totalsFor = '';

        $this->forgetViewCounts();
        $this->clearSelection();

        if ($this->records->isEmpty()) {
            $this->backToStart();

            unset($this->records);
        }

        Flux::modals()->close();

        if ($count > 0 && $action === 'forceDelete') {
            Flux::toast(trans_choice(':count record deleted forever|:count records deleted forever', $count));
        } elseif ($count > 0) {
            Flux::toast(
                trans_choice(':count record restored|:count records restored', $count),
                duration: 8000,
                action: $count <= 1000 ? $this->offerUndo(['type' => 'restore', 'changes' => $restored]) : null,
            );
        }
    }

    /**
     * Make the rows compact, default or comfortable.
     */
    public function setDensity(string $density): void
    {
        if (! $this->dataTable->hasDensity || ! in_array($density, ['compact', 'default', 'comfortable'], true)) {
            return;
        }

        $this->density = $density === $this->dataTable->defaultDensity ? '' : $density;

        unset($this->currentDensity, $this->isModified);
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

        $this->backToStart();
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
     * Show every column, or hide them all when every one is already shown.
     */
    public function toggleAllColumns(): void
    {
        $this->setVisibleColumns(array_diff($this->orderedColumns, $this->visibleColumns) === []
            ? []
            : $this->orderedColumns);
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
        $this->backToStart();
    }

    /**
     * Change how many records are shown per page.
     */
    public function setPerPage(int $perPage): void
    {
        if (! in_array($perPage, $this->dataTable->perPageOptions, true)) {
            return;
        }

        $this->perPage = $perPage === $this->dataTable->defaultPerPage() ? 0 : $perPage;

        unset($this->pageSize, $this->isModified);

        $this->backToStart();
    }

    /**
     * Add or remove a value of a filter.
     */
    public function toggleFilterValue(string $key, string $value): void
    {
        $filter = $this->dataTable->filters[$key] ?? null;

        // A filter whose options are searched on the server only looks up the one value.
        $offered = $filter?->isSearchable()
            ? $filter->labelsFor($this->dataTable->query(), [$value])
            : $this->dataTable->filterOptions($key);

        if (! array_key_exists($value, $offered)) {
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
     * Search the options of a filter that loads them from the server. One more than the limit is
     * read, to tell whether there is more to find.
     *
     * @return array{options: list<array{value: string, label: string}>, hasMore: bool}
     */
    #[Renderless]
    public function searchFilterOptions(string $key, string $term = ''): array
    {
        $filter = $this->dataTable->filters[$key] ?? null;

        if (! $filter?->isSearchable()) {
            return ['options' => [], 'hasMore' => false];
        }

        $found = $filter->searchOptions($this->dataTable->query(), $term, $filter->searchLimit + 1);
        $options = [];

        foreach (array_slice($found, 0, $filter->searchLimit, preserve_keys: true) as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        return ['options' => $options, 'hasMore' => count($found) > $filter->searchLimit];
    }

    /**
     * Change the operator of an applied filter, e.g. from "is" to "is not".
     */
    public function setFilterOperator(string $key, string $operator): void
    {
        $filters = $this->activeFilters;

        if (! isset($filters[$key]) || ! isset($this->dataTable->filters[$key]->operators()[$operator])) {
            return;
        }

        $filters[$key]['operator'] = $operator;

        $normalized = $this->normalizeFilters($filters);

        // Coming from "is empty" there is no value yet. The operator is remembered, unapplied,
        // until the user picks one in the filter's panel.
        $normalized[$key] ??= ['operator' => $operator, 'values' => []];

        $this->applyFilters($normalized);
    }

    /**
     * Filter on the records without a value, or on those with one.
     */
    public function setFilterEmpty(string $key, string $operator): void
    {
        $filter = $this->dataTable->filters[$key] ?? null;

        if (! $filter?->isValueless($operator)) {
            return;
        }

        $filters = $this->activeFilters;

        $filters[$key] = ['operator' => $operator, 'values' => []];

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
     * Set the number, or the two ends of the range, of a number filter. No number removes the filter.
     * A range whose ends are the same number filters on that number.
     */
    public function setFilterNumber(string $key, string $operator, string $number, string $otherNumber = ''): void
    {
        $filter = $this->dataTable->filters[$key] ?? null;

        if ($filter === null || ! $filter->isNumber()) {
            return;
        }

        $numbers = array_values(array_unique(array_map(
            $this->formatNumber(...),
            array_filter($operator === 'between' ? [$number, $otherNumber] : [$number], $this->isNumber(...)),
        )));

        $filters = $this->activeFilters;

        $filters[$key] = [
            'operator' => $operator === 'between' && count($numbers) === 1 ? 'is' : $operator,
            'values' => $numbers,
        ];

        $this->applyFilters($this->normalizeFilters($filters));
    }

    /**
     * Set the operator and text of a text filter. No text removes the filter, unless the operator needs none.
     */
    public function setFilterText(string $key, string $operator, string $text = ''): void
    {
        $filter = $this->dataTable->filters[$key] ?? null;

        if ($filter === null || ! $filter->isText()) {
            return;
        }

        $filters = $this->activeFilters;

        $filters[$key] = ['operator' => $operator, 'values' => [trim($text)]];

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

        $view = $this->viewModel()::query()->create([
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
            $this->customisePreset($this->view, ['is_hidden' => true, 'is_default' => false, 'name' => '__hidden_'.$this->view]);
        } else {
            $this->currentSavedView()?->delete();
        }

        $this->forgetViews();

        $this->selectView('all');
        $this->finishDialog(__('View deleted'));
    }

    /**
     * Count the records of every view, for the views menu. A count is kept for half a minute,
     * so opening the menu again does not count again.
     */
    public function loadViewCounts(): void
    {
        $table = $this->dataTable;

        if (! $table->hasViewCounts) {
            return;
        }

        $version = Cache::get($this->viewCountVersionKey(), 0);
        $limit = $table->viewCountLimit;
        $counts = [];

        foreach (array_keys($this->viewLabels) as $view) {
            $state = $this->stateForView((string) $view);

            if ($state === null) {
                continue;
            }

            $key = implode(':', ['data-table', $table->key, 'count', $version, Auth::id(), $limit, md5(serialize([$state['search'], $state['filters'], $state['match'], $state['trash'], $state['toggles']]))]);

            $count = Cache::remember($key, max(0, (int) config('data-table.view_counts.cache_seconds', 30)), function () use ($state, $limit): int {
                $records = $this->filteredQuery($state);
                $query = $records->toBase()->reorder();

                // With a limit the database stops reading once it has seen one record more than the limit.
                return $limit === null
                    ? $query->count()
                    : $query->newQuery()
                        ->fromSub($query->select($records->getModel()->getQualifiedKeyName())->limit($limit + 1), 'counted')
                        ->count();
            });

            $counts[(string) $view] = $limit !== null && $count > $limit
                ? number_format($limit).'+'
                : number_format($count);
        }

        $this->viewCounts = $counts;
    }

    /**
     * Run one of the table's bulk actions on the selected records.
     */
    public function runBulkAction(string $key): void
    {
        $action = $this->dataTable->bulkActions[$key] ?? null;

        // An action with a form only runs through its form, once what was typed is valid.
        if ($action === null || $action->hasForm()) {
            return;
        }

        $this->performBulkAction($action);
    }

    /**
     * Open the form of a bulk or row action, with its fields at their starting values.
     */
    public function openActionForm(string $scope, string $key, ?string $recordKey = null): void
    {
        $action = $this->actionWithForm($scope, $key, $recordKey);

        if ($action === null) {
            return;
        }

        $this->actionForm = ['scope' => $scope, 'key' => $key, 'record' => $scope === 'row' ? $recordKey : null];
        $this->actionData = array_map(fn (Field $field): mixed => $field->default, $action->fields);

        $this->resetErrorBag();

        Flux::modal('data-table-action-form')->show();
    }

    /**
     * Check the open form against its fields' rules, then run its action with the values.
     */
    public function submitActionForm(): void
    {
        ['scope' => $scope, 'key' => $key, 'record' => $recordKey] = $this->actionForm;

        $action = $this->actionWithForm($scope, $key, $recordKey);

        if ($action === null) {
            return;
        }

        $rules = [];
        $labels = [];

        foreach ($action->fields as $fieldKey => $field) {
            $rules["actionData.{$fieldKey}"] = $field->resolveRules();
            $labels["actionData.{$fieldKey}"] = Str::lower($field->label);
        }

        $data = $this->validate($rules, attributes: $labels)['actionData'] ?? [];

        $this->actionForm = ['scope' => '', 'key' => '', 'record' => null];
        $this->actionData = [];

        if ($action instanceof BulkAction) {
            $this->performBulkAction($action, $data);
        } elseif ($record = $this->dataTable->query()->whereKey($recordKey)->first()) {
            $this->performRowAction($action, $record, $data);
        }

        Flux::modals()->close();
    }

    /**
     * Find a bulk or row action that has a form. A row action must also be offered for its record.
     */
    protected function actionWithForm(string $scope, string $key, ?string $recordKey): BulkAction|RowAction|null
    {
        $table = $this->dataTable;

        $action = match ($scope) {
            'bulk' => $table->bulkActions[$key] ?? null,
            'row' => $table->rowActions[$key] ?? null,
            default => null,
        };

        if ($action === null || ! $action->hasForm()) {
            return null;
        }

        if ($action instanceof RowAction) {
            $record = $recordKey === null ? null : $table->query()->whereKey($recordKey)->first();

            return $record !== null && $action->isVisibleFor($record) ? $action : null;
        }

        return $action;
    }

    /**
     * Run a bulk action on the selected records, then clear the selection.
     *
     * @param  array<string, mixed>  $data  The values of the action's form.
     */
    protected function performBulkAction(BulkAction $action, array $data = []): void
    {
        // The table's own actions leave the trash alone; it has its own actions.
        $message = $action->run($this->selectedQuery(), $data);

        $this->reloadRows();

        unset($this->records);

        $this->forgetViewCounts();

        $this->clearSelection();
        $this->backToStart();

        Flux::modals()->close();

        if ($message !== null) {
            Flux::toast($message);
        }
    }

    /**
     * Run one of the table's header actions, which act on the table as a whole.
     */
    public function runHeaderAction(string $key): void
    {
        $action = $this->dataTable->headerActions[$key] ?? null;

        if ($action === null || $action->url !== null || $action->modal !== null) {
            return;
        }

        $message = $action->run();

        $this->reloadRows();

        unset($this->records, $this->summaries, $this->groupCounts, $this->deferredTotals);

        $this->totalsFor = '';

        $this->forgetViewCounts();

        if ($message !== null) {
            Flux::toast($message);
        }
    }

    /**
     * Run one of the table's row actions on a single record. The record is read from the table's
     * own query and the action must be offered for it, so a hidden action cannot be called by hand.
     */
    public function runRowAction(string $key, string $recordKey): void
    {
        $action = $this->dataTable->rowActions[$key] ?? null;
        $record = $action ? $this->dataTable->query()->whereKey($recordKey)->first() : null;

        // An action with a form only runs through its form, once what was typed is valid.
        if ($action === null || $record === null || ! $action->isVisibleFor($record) || $action->hasForm()) {
            return;
        }

        $this->performRowAction($action, $record);
    }

    /**
     * Run a row action on its record, and offer to undo it when the action knows how.
     *
     * @param  array<string, mixed>  $data  The values of the action's form.
     */
    protected function performRowAction(RowAction $action, Model $record, array $data = []): void
    {
        $key = $action->key;
        $recordKey = (string) $record->getKey();

        $before = $action->hasUndo() ? $record->getRawOriginal() : null;

        $message = $action->run($record, $data);

        $this->reloadRows();

        unset($this->records);

        $this->forgetViewCounts();

        // A given row that was deleted does not know so itself: it is no longer among the rows.
        if (! $record->exists || ($this->dataTable->hasRows() && $this->dataTable->query()->whereKey($recordKey)->doesntExist())) {
            $this->selected = array_values(array_diff($this->selectedKeys(), [$recordKey]));
        }

        // Removing the last record of the last page would leave an empty page behind.
        if ($this->records->isEmpty() && $this->getPage() > 1) {
            $this->previousPage();

            unset($this->records);
        }

        if ($before !== null) {
            Flux::toast($message ?? __('Done'), duration: 8000, action: $this->offerUndo([
                'type' => 'row',
                'action' => $key,
                'changes' => [$recordKey => $before],
            ]));
        } elseif ($message !== null) {
            Flux::toast($message);
        }
    }

    /**
     * Undo the last change the table made, while its notification still offers to. Every record is
     * checked again: one that was changed since, or may no longer be changed, is left alone.
     */
    public function undoLast(string $token): void
    {
        $entry = session()->pull($this->undoKey());

        if (! is_array($entry) || ! hash_equals((string) ($entry['token'] ?? ''), $token) || ($entry['expires'] ?? 0) < now()->getTimestamp()) {
            Flux::toast(__('This can no longer be undone.'), variant: 'warning');

            return;
        }

        $undone = 0;
        $skipped = 0;
        $table = $this->dataTable;

        foreach ((array) ($entry['changes'] ?? []) as $recordKey => $change) {
            $done = match ($entry['type'] ?? null) {
                'cells' => $this->undoCell($table->columns[$entry['column']] ?? null, (string) $recordKey, (array) $change),
                'restore' => $this->undoRestore((string) $recordKey),
                'row' => $this->undoRowAction($table->rowActions[$entry['action']] ?? null, (string) $recordKey, (array) $change),
                default => false,
            };

            $done ? $undone++ : $skipped++;
        }

        $this->reloadRows();

        unset($this->records, $this->summaries, $this->groupCounts, $this->deferredTotals);

        $this->totalsFor = '';

        $this->forgetViewCounts();

        Flux::toast(
            trans_choice(':count change undone|:count changes undone', $undone)
            .($skipped > 0 ? __(', :count changed since', ['count' => $skipped]) : ''),
        );
    }

    /**
     * Remember a change so that it can be undone for a short while, and get the button that
     * offers it on the change's notification. What changed stays on the server, in the session.
     *
     * @param  array<string, mixed>  $entry
     * @return array{label: string, event: string, params: array{table: string, token: string}}
     */
    protected function offerUndo(array $entry): array
    {
        $token = (string) Str::uuid();

        session()->put($this->undoKey(), [...$entry, 'token' => $token, 'expires' => now()->addSeconds(15)->getTimestamp()]);

        return [
            'label' => __('Undo'),
            'event' => 'data-table-undo',
            'params' => ['table' => $this->dataTable->key, 'token' => $token],
        ];
    }

    protected function undoKey(): string
    {
        return 'data-table.undo.'.$this->dataTable->key;
    }

    /**
     * Put a cell back to what it held, unless the record was changed since or may not be edited.
     *
     * @param  array<array-key, mixed>  $change
     */
    protected function undoCell(?Column $column, string $recordKey, array $change): bool
    {
        $record = $column?->isEditable ? $this->dataTable->query()->whereKey($recordKey)->first() : null;

        if ($column === null || $record === null || ! $column->isEditableFor($record) || $column->editValue($record) !== ($change['after'] ?? null)) {
            return false;
        }

        $before = $change['before'] ?? '';

        $column->save($record, $before === '' ? null : $before);

        return true;
    }

    /**
     * Put a restored record back in the trash, unless it was deleted again or is gone.
     */
    protected function undoRestore(string $recordKey): bool
    {
        $table = $this->dataTable;
        $record = $table->hasTrash ? $this->trashAwareQuery()->whereKey($recordKey)->whereNull($table->deletedAtColumn)->first() : null;

        return $record !== null && $record->delete() !== false;
    }

    /**
     * Let a row action put its record back, when the action knows how.
     *
     * @param  array<array-key, mixed>  $before
     */
    protected function undoRowAction(?RowAction $action, string $recordKey, array $before): bool
    {
        $record = $action?->hasUndo() ? $this->trashAwareQuery()->whereKey($recordKey)->first() : null;

        if ($action === null || $record === null) {
            return false;
        }

        $action->runUndo($record, array_filter($before, is_string(...), ARRAY_FILTER_USE_KEY));

        return true;
    }

    /**
     * Download every record matching the search, filters and switches in the export format with
     * the given key, or in the table's first format: the CSV file unless `exportable()` set others.
     */
    public function export(?string $format = null): ?Response
    {
        return $this->streamExport($this->filteredQuery(), $format);
    }

    /**
     * Download the selected records in the export format with the given key, or in the table's first format.
     */
    public function exportSelected(?string $format = null): ?Response
    {
        if (! $this->dataTable->isSelectable) {
            return null;
        }

        return $this->streamExport($this->selectedQuery(), $format);
    }

    /**
     * Download the records of a query in an export format of the table: the CSV file, or the file the
     * format's callback builds from the query in the current sort order and the exported columns.
     * A key the table has no format for downloads nothing.
     *
     * @param  Builder<covariant Model>  $query
     */
    protected function streamExport(Builder $query, ?string $formatKey = null): ?Response
    {
        $table = $this->dataTable;
        $format = $table->exportFormat($formatKey);

        if ($table->exportName === null || $format === null) {
            return null;
        }

        if ($format->isCsv()) {
            return $this->streamCsv($query);
        }

        $this->applyOrder($query);

        return $format->download(
            $query,
            $table->exportColumns($this->visibleColumns),
            $table->exportName.'-'.now()->toDateString(),
        );
    }

    /**
     * Stream the records of a query as a CSV file, with the visible columns in the current sort order.
     *
     * @param  Builder<covariant Model>  $query
     */
    protected function streamCsv(Builder $query): ?StreamedResponse
    {
        $table = $this->dataTable;

        if ($table->exportName === null) {
            return null;
        }

        $columns = $table->exportColumns($this->visibleColumns);

        $this->applyOrder($query);

        return response()->streamDownload(function () use ($query, $columns): void {
            $file = fopen('php://output', 'w');

            if ($file === false) {
                return;
            }

            // The byte order mark makes spreadsheets read the file as UTF-8.
            if (config('data-table.export.bom', true)) {
                fwrite($file, "\xEF\xBB\xBF");
            }
            fputcsv($file, array_map(fn (Column $column): string => $column->label, $columns), escape: '');

            foreach ($query->lazy(max(1, (int) config('data-table.export.chunk', 500))) as $record) {
                fputcsv($file, array_map(
                    fn (Column $column): string => $this->csvCell($column->exportValue($record)),
                    $columns,
                ), escape: '');
            }

            fclose($file);
        }, $table->exportName.'-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Keep a spreadsheet from running a cell as a formula: text starting with a formula character is quoted.
     */
    protected function csvCell(string $value): string
    {
        return $value !== '' && ! is_numeric($value) && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }

    /**
     * Order a query the way the table shows it: by group first, then by the current sort.
     *
     * @param  Builder<covariant Model>  $query
     */
    protected function applyOrder(Builder $query): void
    {
        $group = $this->dataTable->groups[$this->currentGroup] ?? null;

        $group?->applyOrder($query);

        $this->dataTable->applySort($query, $this->currentSort, $this->currentDirection);
    }

    /**
     * Save a value the user typed into a cell. Only editable columns of records the table
     * shows can be written, and the value must pass the column's rules. A saved value comes
     * back as the record now holds it, which a cast may have written differently.
     *
     * @return array{error: ?string, value?: string}
     */
    public function updateCell(string $recordKey, string $columnKey, ?string $value): array
    {
        $column = $this->dataTable->columns[$columnKey] ?? null;
        $record = $column?->isEditable ? $this->dataTable->query()->whereKey($recordKey)->first() : null;

        if ($column === null || $record === null || ! $column->isEditableFor($record)) {
            return ['error' => __('This value cannot be changed.')];
        }

        $value = $value === '' ? null : $value;
        $error = $this->validateCellValue($column, $value);

        if ($error !== null) {
            return ['error' => $error];
        }

        $before = $column->editValue($record);

        $column->save($record, $value);

        $this->reloadRows();

        // The list stays where it is: the edited row is redrawn in place, with fresh summaries and counts.
        unset($this->records, $this->summaries, $this->groupCounts, $this->deferredTotals);

        $this->totalsFor = '';

        $this->forgetViewCounts();

        $record = $this->dataTable->hasRows()
            ? $this->dataTable->query()->whereKey($recordKey)->first() ?? $record
            : $record->refresh();
        $after = $column->editValue($record);

        if ($column->showsEditToast) {
            Flux::toast(__(':column updated', ['column' => $column->label]), duration: 8000, action: $this->offerUndo([
                'type' => 'cells',
                'column' => $column->key,
                'changes' => [$recordKey => ['before' => $before, 'after' => $after]],
            ]));
        }

        return ['error' => null, 'value' => $after];
    }

    /**
     * Set one column of every selected record to the same value. The value must pass the column's
     * rules, or nothing is changed. Records the column does not let be edited are skipped, and so
     * are those in the trash.
     *
     * @return array{error: ?string}
     */
    public function bulkEditRecords(string $columnKey, ?string $value): array
    {
        $column = $this->dataTable->bulkEditColumns()[$columnKey] ?? null;

        if ($column === null) {
            return ['error' => __('This value cannot be changed.')];
        }

        $value = $value === '' ? null : $value;
        $error = $this->validateCellValue($column, $value);

        if ($error !== null) {
            return ['error' => $error];
        }

        $updated = 0;
        $skipped = 0;

        // One at a time, so that the column's own rules and way of saving apply to every record.
        $changes = [];

        foreach ($this->selectedQuery()->lazyById(200) as $record) {
            if (! $column->isEditableFor($record)) {
                $skipped++;

                continue;
            }

            $before = $column->editValue($record);

            $column->save($record, $value);
            $updated++;

            // What a record held is only remembered for the first thousand, the most that can be undone.
            if ($updated <= 1000) {
                $changes[(string) $record->getKey()] = [
                    'before' => $before,
                    'after' => $this->dataTable->hasRows() ? '' : $column->editValue($record->refresh()),
                ];
            }
        }

        // Given rows are read again once for all of them, to see what each one holds now.
        if ($this->dataTable->hasRows()) {
            $this->reloadRows();

            $edited = $this->dataTable->query()->whereKey(array_map(strval(...), array_keys($changes)))->get()->keyBy(fn (Model $record): string => (string) $record->getKey());
            $changes = array_intersect_key($changes, $edited->all());

            foreach ($changes as $recordKey => $change) {
                $changes[$recordKey]['after'] = $column->editValue($edited[$recordKey]);
            }
        }

        unset($this->records, $this->summaries, $this->groupCounts, $this->deferredTotals);

        $this->totalsFor = '';

        $this->forgetViewCounts();
        $this->clearSelection();

        Flux::modals()->close();
        Flux::toast(
            trans_choice(':count record updated|:count records updated', $updated)
            .($skipped > 0 ? __(', :count skipped', ['count' => $skipped]) : ''),
            duration: 8000,
            action: $updated > 0 && $updated <= 1000
                ? $this->offerUndo(['type' => 'cells', 'column' => $column->key, 'changes' => $changes])
                : null,
        );

        return ['error' => null];
    }

    /**
     * Check a value against the rules of an editable column, and get the message when it fails.
     */
    protected function validateCellValue(Column $column, ?string $value): ?string
    {
        $validator = Validator::make(
            ['value' => $value],
            ['value' => $column->editRules()],
            attributes: ['value' => Str::lower($column->label)],
        );

        return $validator->fails() ? $validator->errors()->first('value') : null;
    }

    /**
     * Build the query for every record matching the search, filters and switches:
     * the ones in use, or those of the given view state.
     *
     * @param  ViewState|null  $state
     * @return Builder<covariant Model>
     */
    protected function filteredQuery(?array $state = null): Builder
    {
        $table = $this->dataTable;
        $query = $table->query();

        match ($state['trash'] ?? $this->currentTrash) {
            'with' => $query->withoutGlobalScope(SoftDeletingScope::class),
            'only' => $query->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull($query->qualifyColumn($table->deletedAtColumn)),
            default => null,
        };

        $table->applySearch($query, $state['search'] ?? $this->search);

        $filters = $state['filters'] ?? $this->activeFilters;
        $joinsWith = ($state['match'] ?? $this->currentMatch) === 'any' ? 'or' : 'and';

        // Each filter gets its own brackets so that its conditions stay together, and the filters as a
        // whole get theirs so that "any" never loosens the search or the switches. A filter that adds
        // no condition leaves no brackets behind.
        $query->where(function (Builder $query) use ($table, $filters, $joinsWith): void {
            foreach ($filters as $key => $filter) {
                $query->where(
                    fn (Builder $query) => $table->filters[$key]->apply($query, $filter['operator'], $filter['values']),
                    boolean: $joinsWith,
                );
            }
        });

        foreach ($state['toggles'] ?? $this->normalizeToggles($this->toggles) as $key) {
            $table->toggles[$key]->apply($query);
        }

        return $query;
    }

    /**
     * Describe the table again after a change, so that given rows are read again from their source.
     * A query always reads the records as they are now.
     */
    protected function reloadRows(): void
    {
        if ($this->dataTable->hasRows()) {
            unset($this->dataTable);
        }
    }

    /**
     * Throw away the counts of the views after records changed, for every user of the table.
     */
    protected function forgetViewCounts(): void
    {
        if (! $this->dataTable->hasViewCounts) {
            return;
        }

        Cache::forever($this->viewCountVersionKey(), (int) Cache::get($this->viewCountVersionKey(), 0) + 1);

        $this->viewCounts = [];
    }

    protected function viewCountVersionKey(): string
    {
        return 'data-table:'.$this->dataTable->key.':count-version';
    }

    /**
     * Build the query for the records targeted by a bulk action: the selected ones that are not
     * in the trash, or with `$trashed` the selected ones that are.
     *
     * @return Builder<covariant Model>
     */
    protected function selectedQuery(bool $trashed = false): Builder
    {
        $table = $this->dataTable;
        $query = $this->selectsAllResults()
            ? $this->filteredQuery()
            : $this->trashAwareQuery()->whereKey($this->selectedKeys());

        if (! $table->hasTrash) {
            return $query;
        }

        $deletedAt = $query->qualifyColumn($table->deletedAtColumn);

        return $trashed ? $query->whereNotNull($deletedAt) : $query->whereNull($deletedAt);
    }

    /**
     * Get the table's base query, reaching deleted records too when the table has a trash.
     *
     * @return Builder<covariant Model>
     */
    protected function trashAwareQuery(): Builder
    {
        $query = $this->dataTable->query();

        return $this->dataTable->hasTrash ? $query->withoutGlobalScope(SoftDeletingScope::class) : $query;
    }

    /**
     * Get the selected record keys.
     *
     * @return list<string>
     */
    protected function selectedKeys(): array
    {
        if (! $this->dataTable->isSelectable) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(fn (mixed $key): string => is_scalar($key) ? (string) $key : '', $this->selected),
            fn (string $key): bool => $key !== '',
        )));
    }

    /**
     * Whether every result is selected. Never on a table whose rows cannot be selected,
     * whatever the browser sends.
     */
    protected function selectsAllResults(): bool
    {
        return $this->dataTable->isSelectable && $this->selectAllResults;
    }

    /**
     * Whether only the selected records are shown.
     */
    protected function showsOnlySelected(): bool
    {
        return $this->dataTable->isSelectable && $this->showOnlySelected;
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
        $this->backToStart();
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
            'match' => 'all',
            'trash' => 'hide',
            'sortBy' => $this->dataTable->defaultSort,
            'sortDirection' => $this->dataTable->defaultDirection,
            'group' => isset($this->dataTable->groups[$this->dataTable->defaultGroup]) ? $this->dataTable->defaultGroup : '',
            'density' => $this->dataTable->defaultDensity,
            'widths' => $this->normalizeWidths($this->dataTable->defaultWidths()),
            'columns' => $this->dataTable->defaultColumns(),
            'toggles' => [],
            'perPage' => $this->dataTable->defaultPerPage(),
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
            'match' => $this->currentMatch,
            'trash' => $this->currentTrash,
            'sortBy' => $this->currentSort,
            'sortDirection' => $this->currentDirection,
            'group' => $this->currentGroup,
            'density' => $this->currentDensity,
            'widths' => $this->currentWidths,
            'columns' => $this->visibleColumns,
            'toggles' => $this->toggles,
            'perPage' => $this->pageSize,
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
        $this->match = $state['match'] === 'any' ? 'any' : '';
        $this->trash = $state['trash'] === 'hide' ? '' : $state['trash'];
        $this->sortBy = $usesDefaultSort ? '' : $state['sortBy'];
        $this->sortDirection = $usesDefaultSort ? '' : $state['sortDirection'];
        $this->toggles = $state['toggles'];
        $this->group = match (true) {
            $state['group'] === $table->defaultGroup => '',
            $state['group'] === '' => 'none',
            default => $state['group'],
        };

        $this->density = $state['density'] === $table->defaultDensity ? '' : $state['density'];
        $this->widths = array_diff_assoc($state['widths'], $table->defaultWidths());
        $this->perPage = $state['perPage'] === $table->defaultPerPage() ? 0 : $state['perPage'];

        unset($this->currentSort, $this->currentDirection, $this->currentMatch, $this->currentTrash, $this->currentGroup, $this->currentDensity, $this->currentWidths, $this->pageSize, $this->groupCounts, $this->isModified);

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
        $group = $state['group'] ?? null;
        $toggles = $this->normalizeToggles((array) ($state['toggles'] ?? []));
        sort($toggles);

        return [
            'search' => trim((string) ($state['search'] ?? '')),
            'filters' => $this->normalizeFilters((array) ($state['filters'] ?? [])),
            'match' => ($state['match'] ?? null) === 'any' ? 'any' : 'all',
            // Views saved before the trash existed hide deleted records.
            'trash' => $table->hasTrash && in_array($state['trash'] ?? null, ['with', 'only'], true) ? $state['trash'] : 'hide',
            'sortBy' => is_string($sortBy) && isset($table->sorts[$sortBy]) ? $sortBy : $table->defaultSort,
            'sortDirection' => in_array($state['sortDirection'] ?? null, ['asc', 'desc'], true)
                ? $state['sortDirection']
                : $table->defaultDirection,
            // Views saved before grouping existed have no group and stay ungrouped.
            'group' => is_string($group) && isset($table->groups[$group]) ? $group : '',
            'density' => $table->hasDensity && in_array($state['density'] ?? null, ['compact', 'default', 'comfortable'], true)
                ? $state['density']
                : $table->defaultDensity,
            // Views saved before widths existed use the table's own widths.
            'widths' => $this->normalizeWidths($table->hasResizableColumns
                ? (array) ($state['widths'] ?? $table->defaultWidths())
                : $table->defaultWidths()),
            'columns' => $this->normalizeColumns((array) ($state['columns'] ?? $table->defaultColumns())),
            'toggles' => $toggles,
            // Views saved before the page size was part of them use the table's own.
            'perPage' => in_array($state['perPage'] ?? null, $table->perPageOptions, true)
                ? $state['perPage']
                : $table->defaultPerPage(),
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

            if ($filter->isNumber()) {
                $values = array_values(array_unique(array_map(
                    $this->formatNumber(...),
                    array_filter($values, $this->isNumber(...)),
                )));
                sort($values, SORT_NUMERIC);
            }

            if ($filter->isDate()) {
                $values = array_values(array_filter($values, $this->isDate(...)));
                sort($values);
            }

            if ($filter->isComparison()) {
                // A range keeps its first and last value, every other operator compares with one.
                $values = match (true) {
                    $values === [] => [],
                    $operator === 'between' => [$values[0], $values[count($values) - 1]],
                    default => [$values[0]],
                };
            }

            if ($filter->isValueless($operator)) {
                $values = [];
            } elseif ($values === [] && ! $keepEmpty) {
                continue;
            }

            if (! $keepEmpty && ! $filter->isComparison()) {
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
     * Determine whether a value is a finite number.
     */
    protected function isNumber(string $value): bool
    {
        return is_numeric($value) && is_finite((float) $value);
    }

    /**
     * Write a number the shortest way, so "010" and "10.0" are both "10".
     */
    protected function formatNumber(string $value): string
    {
        $number = (float) $value;

        return floor($number) === $number && abs($number) < PHP_INT_MAX
            ? (string) (int) $number
            : (string) $number;
    }

    /**
     * Keep only the widths of known columns, as whole pixels no narrower than the column allows.
     *
     * @param  array<array-key, mixed>  $widths
     * @return array<string, int>
     */
    protected function normalizeWidths(array $widths): array
    {
        $normalized = [];

        foreach ($this->dataTable->columns as $key => $column) {
            if (is_numeric($widths[$key] ?? null)) {
                $normalized[$key] = min(max((int) $widths[$key], $column->minWidth), 1200);
            }
        }

        return $normalized;
    }

    /**
     * Get the model that holds saved views: the package's, or the app's own that extends it.
     *
     * @return class-string<DataTableView>
     */
    protected function viewModel(): string
    {
        $model = config('data-table.views.model');

        return is_string($model) && is_a($model, DataTableView::class, true) ? $model : DataTableView::class;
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
            ?? new ($this->viewModel())([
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
        unset($this->viewRecords, $this->savedViews, $this->presetViews, $this->viewLabels, $this->defaultViewKey, $this->isEditableView, $this->isModified);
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
