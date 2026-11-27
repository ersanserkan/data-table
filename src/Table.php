<?php

namespace ErsanSerkan\DataTable;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Table
{
    public Column $primaryColumn;

    /** @var array<string, Column> */
    public array $columns = [];

    /** @var array<string, Column> Columns that are only written to exported files. */
    public array $exportOnlyColumns = [];

    /** @var list<string> The sort keys of columns the user may not see. */
    private array $hiddenSortKeys = [];

    /** @var array<string, Filter> */
    public array $filters = [];

    /** @var array<string, Sort> */
    public array $sorts = [];

    /** @var array<string, Group> */
    public array $groups = [];

    public string $defaultGroup = '';

    /** @var 'compact'|'default'|'comfortable' */
    public string $defaultDensity = 'default';

    /** @var array<string, Toggle> */
    public array $toggles = [];

    /** @var array<string, BulkAction> */
    public array $bulkActions = [];

    /** @var array<string, RowAction> */
    public array $rowActions = [];

    /** @var array<string, array{label: string, filters: array<string, array{operator: string, values: list<string>}>}> */
    public array $presetViews = [];

    /** @var list<string> */
    public array $searchColumns = [];

    /** @var list<int> */
    public array $perPageOptions = [50, 100, 250];

    public string $defaultSort = '';

    public string $defaultDirection = 'desc';

    public ?string $recordAction = null;

    /** @var array{heading: string, description: ?string, icon: string, actionLabel: ?string, actionUrl: ?string}|null */
    public ?array $emptyState = null;

    /** @var (Closure(Model): ?string)|null */
    private ?Closure $recordUrlUsing = null;

    public ?string $exportName = null;

    public bool $hasViewCounts = false;

    public bool $isInfinite = false;

    public bool $isLazy = false;

    /** Counting stops at this many records, and the view then shows the number followed by a plus. */
    public ?int $viewCountLimit = null;

    public string $recordLabel = 'record|records';

    public string $searchPlaceholder = 'Search';

    /**
     * @param  Builder<covariant Model>  $query
     */
    private function __construct(public readonly string $key, private readonly Builder $query)
    {
        $this->primaryColumn = Column::make($query->getModel()->getKeyName());

        // The app's configuration sets the defaults, and the table's own methods override them.
        $this->perPageOptions((array) config('data-table.per_page_options', $this->perPageOptions));

        $density = config('data-table.density');

        if (in_array($density, ['compact', 'default', 'comfortable'], true)) {
            $this->defaultDensity = $density;
        }
    }

    /**
     * Describe a table. The key identifies it when views are saved.
     *
     * @param  Builder<covariant Model>  $query
     */
    public static function make(string $key, Builder $query): self
    {
        return new self($key, $query);
    }

    /**
     * Set the first column, which is always visible and opens the record.
     */
    public function primaryColumn(Column $column): self
    {
        $this->primaryColumn = $column;

        return $this;
    }

    /**
     * @param  list<Column>  $columns
     */
    public function columns(array $columns): self
    {
        [$visible, $hidden] = collect($columns)->keyBy('key')->partition(fn (Column $column): bool => $column->isVisible());
        [$exportOnly, $shown] = $visible->partition(fn (Column $column): bool => $column->isExportOnly);

        $this->columns = $shown->all();
        $this->exportOnlyColumns = $exportOnly->all();

        // A column the user may not see cannot be sorted by either.
        $this->hiddenSortKeys = array_values(array_filter($hidden->map(fn (Column $column): ?string => $column->sortKey)->all()));
        $this->sorts = array_diff_key($this->sorts, array_flip($this->hiddenSortKeys));

        return $this;
    }

    /**
     * @param  list<Filter>  $filters
     */
    public function filters(array $filters): self
    {
        $this->filters = collect($filters)->filter(fn (Filter $filter): bool => $filter->isVisible())->keyBy('key')->all();

        return $this;
    }

    /**
     * @param  list<Sort>  $sorts
     */
    public function sorts(array $sorts): self
    {
        $this->sorts = collect($sorts)
            ->filter(fn (Sort $sort): bool => $sort->isVisible() && ! in_array($sort->key, $this->hiddenSortKeys, true))
            ->keyBy('key')
            ->all();
        $this->defaultSort = $this->defaultSort ?: (string) array_key_first($this->sorts);

        return $this;
    }

    public function defaultSort(string $key, string $direction = 'asc'): self
    {
        $this->defaultSort = $key;
        $this->defaultDirection = $direction === 'asc' ? 'asc' : 'desc';

        return $this;
    }

    /**
     * Set the ways the user can group the records under headings.
     *
     * @param  list<Group>  $groups
     */
    public function groups(array $groups): self
    {
        $this->groups = collect($groups)->keyBy('key')->all();

        return $this;
    }

    /**
     * Group the records by the group with the given key until the user picks another.
     */
    public function defaultGroup(string $key): self
    {
        $this->defaultGroup = $key;

        return $this;
    }

    /**
     * Set how tall the rows are until the user picks another density.
     *
     * @param  'compact'|'default'|'comfortable'  $density
     */
    public function defaultDensity(string $density): self
    {
        $this->defaultDensity = $density;

        return $this;
    }

    /**
     * @param  list<Toggle>  $toggles
     */
    public function toggles(array $toggles): self
    {
        $this->toggles = collect($toggles)->keyBy('key')->all();

        return $this;
    }

    /**
     * @param  list<BulkAction>  $bulkActions
     */
    public function bulkActions(array $bulkActions): self
    {
        $this->bulkActions = collect($bulkActions)->filter(fn (BulkAction $action): bool => $action->isVisible())->keyBy('key')->all();

        return $this;
    }

    /**
     * Set the actions offered for a single record, at the end of its row.
     *
     * @param  list<RowAction>  $rowActions
     */
    public function rowActions(array $rowActions): self
    {
        $this->rowActions = collect($rowActions)->keyBy('key')->all();

        return $this;
    }

    /**
     * Add a built-in view next to "All" that applies the given filters.
     *
     * @param  array<string, list<string>>  $filters  Values keyed by filter key.
     */
    public function presetView(string $key, string $label, array $filters): self
    {
        $this->presetViews[$key] = [
            'label' => $label,
            'filters' => array_map(fn (array $values): array => ['operator' => 'is', 'values' => $values], $filters),
        ];

        return $this;
    }

    /**
     * Set the columns matched by the free text search.
     *
     * @param  list<string>  $columns
     */
    public function searchable(array $columns, ?string $placeholder = null): self
    {
        $this->searchColumns = $columns;
        $this->searchPlaceholder = $placeholder ?? $this->searchPlaceholder;

        return $this;
    }

    /**
     * @param  array<array-key, mixed>  $options  Positive page sizes; anything else is ignored.
     */
    public function perPageOptions(array $options): self
    {
        $this->perPageOptions = array_values(array_filter(
            array_map(fn (mixed $option): int => is_numeric($option) ? (int) $option : 0, $options),
            fn (int $option): bool => $option > 0,
        )) ?: [50];

        return $this;
    }

    /**
     * Draw a skeleton first and load the table right after, so a page with a slow query opens at once.
     */
    public function lazy(): self
    {
        $this->isLazy = true;

        return $this;
    }

    /**
     * Load more records as the user scrolls down, instead of splitting them over pages.
     * Everything loaded stays on the page, so this suits lists of a few hundred records.
     */
    public function infiniteScroll(): self
    {
        $this->isInfinite = true;

        return $this;
    }

    /**
     * Show how many records each view holds, counted when the views menu opens.
     * On a large table, give a limit so that counting stops there, e.g. "10,000+".
     */
    public function viewCounts(?int $limit = null): self
    {
        $limit ??= config('data-table.view_counts.limit');

        $this->hasViewCounts = true;
        $this->viewCountLimit = is_numeric($limit) && $limit > 0 ? (int) $limit : null;

        return $this;
    }

    /**
     * Let the user download the records as a CSV file named after the table, or after the given name.
     * The callback can limit this to some users, e.g. with a permission check.
     *
     * @param  (Closure(): bool)|null  $visible
     */
    public function exportable(?string $name = null, ?Closure $visible = null): self
    {
        $this->exportName = $visible === null || $visible() ? $name ?? $this->key : null;

        return $this;
    }

    /**
     * Get the columns written to an exported file: the primary column, the given
     * visible columns in their order, then the export only columns.
     *
     * @param  list<string>  $visibleColumns
     * @return list<Column>
     */
    public function exportColumns(array $visibleColumns): array
    {
        return array_values(array_filter(
            [
                $this->primaryColumn,
                ...array_map(fn (string $key): Column => $this->columns[$key], $visibleColumns),
                ...array_values($this->exportOnlyColumns),
            ],
            fn (Column $column): bool => $column->isExported,
        ));
    }

    /**
     * Set what the table shows while it holds no records at all, e.g. an invitation to add the first one.
     * A search or filter without results keeps the table's own "Nothing found" message.
     */
    public function emptyState(
        string $heading,
        ?string $description = null,
        string $icon = 'inbox',
        ?string $actionLabel = null,
        ?string $actionUrl = null,
    ): self {
        $this->emptyState = [
            'heading' => $heading,
            'description' => $description,
            'icon' => $icon,
            'actionLabel' => $actionLabel,
            'actionUrl' => $actionUrl,
        ];

        return $this;
    }

    /**
     * Link each record to a page of its own. The whole row then opens that page when clicked,
     * and the record's title is a real link that can be opened in a new tab.
     *
     * @param  Closure(Model): ?string  $url
     */
    public function recordUrl(Closure $url): self
    {
        $this->recordUrlUsing = $url;

        return $this;
    }

    /**
     * Get the page of a record, or null when records have none.
     */
    public function recordUrlFor(Model $record): ?string
    {
        return $this->recordUrlUsing ? ($this->recordUrlUsing)($record) : null;
    }

    /**
     * Call this method of the Livewire component, with the record key, when a record is opened.
     */
    public function recordAction(string $method): self
    {
        $this->recordAction = $method;

        return $this;
    }

    /**
     * Set the noun used when counting records, as a `trans_choice` line, e.g. "product|products".
     */
    public function recordLabel(string $label): self
    {
        $this->recordLabel = $label;

        return $this;
    }

    /**
     * Get the text for a number of records, shown in the summary row, e.g. "200 products".
     */
    public function recordCount(int $count): string
    {
        return number_format($count).' '.trans_choice($this->recordLabel, $count);
    }

    /**
     * Get a fresh copy of the base query.
     *
     * @return Builder<covariant Model>
     */
    public function query(): Builder
    {
        return $this->query->clone();
    }

    /**
     * Get the options of a filter keyed by value.
     *
     * @return array<string, string>
     */
    public function filterOptions(string $key): array
    {
        return isset($this->filters[$key]) ? $this->filters[$key]->resolveOptions($this->query()) : [];
    }

    /**
     * Get the columns shown before the user customises them.
     *
     * @return list<string>
     */
    public function defaultColumns(): array
    {
        return array_keys(array_filter($this->columns, fn (Column $column): bool => $column->isVisibleByDefault));
    }

    /**
     * Get the widths the columns start at, keyed by column. Columns that fit their content are left out.
     *
     * @return array<string, int>
     */
    public function defaultWidths(): array
    {
        return array_filter(array_map(fn (Column $column): ?int => $column->width, $this->columns));
    }

    public function defaultPerPage(): int
    {
        return $this->perPageOptions[0];
    }

    /**
     * Narrow the query to records matching the search term.
     *
     * @param  Builder<covariant Model>  $query
     */
    public function applySearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '' || $this->searchColumns === []) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $query) use ($like): void {
            foreach ($this->searchColumns as $column) {
                $query->orWhereLike($column, $like);
            }
        });
    }

    /**
     * Order the query by a known sort, falling back to the default one.
     *
     * @param  Builder<covariant Model>  $query
     */
    public function applySort(Builder $query, string $sort, string $direction): void
    {
        $sort = $this->sorts[$sort] ?? $this->sorts[$this->defaultSort] ?? null;
        $direction = $direction === 'asc' ? 'asc' : 'desc';

        if ($sort) {
            $query->orderBy($sort->column, $direction);
        }

        $query->orderBy($query->getModel()->getQualifiedKeyName(), $direction);
    }
}
