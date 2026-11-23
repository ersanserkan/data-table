<?php

namespace ErsanSerkan\DataTable;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Table
{
    public Column $primaryColumn;

    /** @var array<string, Column> */
    public array $columns = [];

    /** @var array<string, Filter> */
    public array $filters = [];

    /** @var array<string, Sort> */
    public array $sorts = [];

    /** @var array<string, Toggle> */
    public array $toggles = [];

    /** @var array<string, BulkAction> */
    public array $bulkActions = [];

    /** @var array<string, array{label: string, filters: array<string, array{operator: string, values: list<string>}>}> */
    public array $presetViews = [];

    /** @var list<string> */
    public array $searchColumns = [];

    /** @var list<int> */
    public array $perPageOptions = [50, 100, 250];

    public string $defaultSort = '';

    public string $defaultDirection = 'desc';

    public ?string $recordAction = null;

    public string $recordLabel = 'record|records';

    public string $searchPlaceholder = 'Search';

    /**
     * @param  Builder<covariant Model>  $query
     */
    private function __construct(public readonly string $key, private readonly Builder $query)
    {
        $this->primaryColumn = Column::make($query->getModel()->getKeyName());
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
        $this->columns = collect($columns)->keyBy('key')->all();

        return $this;
    }

    /**
     * @param  list<Filter>  $filters
     */
    public function filters(array $filters): self
    {
        $this->filters = collect($filters)->keyBy('key')->all();

        return $this;
    }

    /**
     * @param  list<Sort>  $sorts
     */
    public function sorts(array $sorts): self
    {
        $this->sorts = collect($sorts)->keyBy('key')->all();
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
        $this->bulkActions = collect($bulkActions)->keyBy('key')->all();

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
     * @param  list<int>  $options
     */
    public function perPageOptions(array $options): self
    {
        $this->perPageOptions = array_values(array_filter($options, fn (int $option): bool => $option > 0)) ?: [50];

        return $this;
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
     * Set the noun used in the footer as a `trans_choice` line, e.g. "product|products".
     */
    public function recordLabel(string $label): self
    {
        $this->recordLabel = $label;

        return $this;
    }

    /**
     * Get the footer text for a number of records, e.g. "200 products".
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
