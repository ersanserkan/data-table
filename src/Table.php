<?php

namespace ErsanSerkan\DataTable;

use Closure;
use ErsanSerkan\DataTable\Rows\RowSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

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

    public bool $hasDensity = false;

    public bool $hasResizableColumns = false;

    public bool $isSelectable = true;

    public bool $showsPaginationTotal = true;

    /** @var array<string, Toggle> */
    public array $toggles = [];

    /** @var array<string, BulkAction> */
    public array $bulkActions = [];

    /** @var array<string, HeaderAction> */
    public array $headerActions = [];

    /** @var array<string, RowAction> */
    public array $rowActions = [];

    /** @var array<string, array{label: string, filters: array<string, array{operator: string, values: list<string>}>, perPage: int|null}> */
    public array $presetViews = [];

    /** @var list<string> */
    public array $searchColumns = [];

    /** @var (Closure(Builder<covariant Model>, string): mixed)|null */
    private ?Closure $searchUsing = null;

    /** @var list<int> */
    public array $perPageOptions = [50, 100, 250];

    public string $defaultSort = '';

    public string $defaultDirection = 'desc';

    public ?string $recordAction = null;

    /** @var array{heading: string, description: ?string, icon: string, actionLabel: ?string, actionUrl: ?string}|null */
    public ?array $emptyState = null;

    /** @var (Closure(Model): ?string)|null */
    private ?Closure $recordUrlUsing = null;

    /** @var (Closure(Model): ?string)|null */
    private ?Closure $rowColorUsing = null;

    public ?string $exportName = null;

    public bool $exportsSelectedInline = false;

    /** @var array<string, ExportFormat> */
    public array $exportFormats = [];

    public bool $hasViewCounts = false;

    public bool $defersSummaries = false;

    public bool $hasViewTabs = false;

    public string $defaultView = '';

    public bool $isInfinite = false;

    public bool $isLazy = false;

    public bool $hasTrash = false;

    /** The Blade view shown under an expanded row, which receives `$record`. */
    public ?string $expandView = null;

    /** @var (Closure(Model): bool)|null */
    private ?Closure $expandWhen = null;

    private bool $hasBulkEdit = false;

    /** @var list<string>|null The columns offered for bulk editing, or null for every editable one. */
    private ?array $bulkEditKeys = null;

    /** The column that holds when a record was deleted, for a table with a trash. */
    public string $deletedAtColumn = 'deleted_at';

    /** @var (Closure(): bool)|null */
    private ?Closure $forceDeleteWhen = null;

    /** Counting stops at this many records, and the view then shows the number followed by a plus. */
    public ?int $viewCountLimit = null;

    public string $recordLabel = 'record|records';

    public string $searchPlaceholder = 'Search';

    /**
     * @param  Builder<covariant Model>|RowSource  $source
     */
    private function __construct(public readonly string $key, private readonly Builder|RowSource $source)
    {
        $this->primaryColumn = Column::make($source instanceof RowSource ? $source->recordKey : $source->getModel()->getKeyName());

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
     * Its records come from a query, or from rows of your own: an array, a collection or a callback
     * that returns one, each row an array or an object. Rows are told apart by their `id`, or by the
     * column named with `recordKey`, which a query does not need.
     *
     * @param  Builder<covariant Model>|iterable<mixed>|(Closure(): mixed)  $query
     */
    public static function make(string $key, Builder|iterable|Closure $query, string $recordKey = 'id'): self
    {
        return new self($key, $query instanceof Builder ? $query : new RowSource($query, $recordKey));
    }

    /**
     * Whether the records are given rows instead of the results of a query.
     */
    public function hasRows(): bool
    {
        return $this->source instanceof RowSource;
    }

    /**
     * Refuse a feature that only works with a query.
     */
    private function needsQuery(bool $isUsed, string $feature, string $instead): void
    {
        if ($isUsed && $this->hasRows()) {
            throw new LogicException("{$feature} does not work in a table of given rows. {$instead}");
        }
    }

    /**
     * Get the columns the table reads from its records, for rows that may lack some or all of them.
     *
     * @return list<string>
     */
    private function columnNames(): array
    {
        return array_values(array_unique([
            $this->primaryColumn->key,
            ...array_map(strval(...), array_keys([...$this->columns, ...$this->exportOnlyColumns])),
            ...array_values(array_map(fn (Filter $filter): string => $filter->column, $this->filters)),
            ...array_values(array_map(fn (Sort $sort): string => $sort->column, $this->sorts)),
            ...array_values(array_map(fn (Group $group): string => $group->column, $this->groups)),
            ...$this->searchColumns,
        ]));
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

        foreach ($shown as $column) {
            $this->needsQuery($column->isEditable && ! $column->savesWithCallback(), "Editing the column \"{$column->key}\" without a callback", 'Save the value yourself with editable(using: ...).');
        }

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

        foreach ($this->filters as $filter) {
            $this->needsQuery($filter->type === 'relation', "The relation() of the filter \"{$filter->key}\"", 'Give the rows a column with the related value and filter on that.');
        }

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

        foreach ($this->sorts as $sort) {
            $this->needsQuery($sort->usesRelation(), "The relation() of the sort \"{$sort->key}\"", 'Give the rows a column with the related value and sort by that.');
        }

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

        foreach ($this->groups as $group) {
            $this->needsQuery($group->usesRelation(), "The orderByRelation() of the group \"{$group->key}\"", 'Give the rows a column with the related value and group by that.');
        }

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
     * Let the user choose how tall the rows are. Without it the rows keep the default density,
     * whatever a saved view asks for.
     */
    public function density(bool $enabled = true): self
    {
        $this->hasDensity = $enabled;

        return $this;
    }

    /**
     * Let the user drag the columns wider and narrower. Without it the columns keep the widths
     * the table gives them, whatever a saved view asks for.
     */
    public function resizableColumns(bool $enabled = true): self
    {
        $this->hasResizableColumns = $enabled;

        return $this;
    }

    /**
     * Show how many records there are in all after the rows on the page: "1-50 / 198". With `false`
     * the page navigation only shows the rows on the page.
     */
    public function paginationTotal(bool $enabled = true): self
    {
        $this->showsPaginationTotal = $enabled;

        return $this;
    }

    /**
     * Let the user select rows. With `false` the table has no checkboxes, and so nothing that
     * works on a selection: no bulk actions, no bulk editing and no "Export selected".
     */
    public function selectable(bool $enabled = true): self
    {
        $this->isSelectable = $enabled;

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
     * Set the actions for the table as a whole, shown at the end of its toolbar.
     *
     * @param  list<HeaderAction>  $headerActions
     */
    public function headerActions(array $headerActions): self
    {
        $this->headerActions = collect($headerActions)->filter(fn (HeaderAction $action): bool => $action->isVisible())->keyBy('key')->all();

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
     * @param  int|null  $perPage  One of the table's page sizes, for a view that opens with its own.
     */
    public function presetView(string $key, string $label, array $filters, ?int $perPage = null): self
    {
        $this->presetViews[$key] = [
            'label' => $label,
            'filters' => array_map(fn (array $values): array => ['operator' => 'is', 'values' => $values], $filters),
            'perPage' => $perPage,
        ];

        return $this;
    }

    /**
     * Set the columns matched by the free text search. A dotted name such as "category.name"
     * searches an attribute of a related record.
     *
     * @param  list<string>  $columns
     */
    public function searchable(array $columns, ?string $placeholder = null): self
    {
        foreach ($columns as $column) {
            $this->needsQuery(str_contains($column, '.'), "Searching the related \"{$column}\"", 'Give the rows a column with the related value and search that.');
        }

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
     * Let the user open a row to see more of its record underneath, drawn by a Blade view that
     * receives `$record`. The view is only rendered for the rows that are open. The callback
     * can limit this to the records it accepts.
     *
     * @param  (Closure(Model): bool)|null  $when
     */
    public function expandable(string $view, ?Closure $when = null): self
    {
        $this->expandView = $view;
        $this->expandWhen = $when;

        return $this;
    }

    public function canExpand(Model $record): bool
    {
        return $this->expandView !== null && ($this->expandWhen === null || ($this->expandWhen)($record));
    }

    /**
     * Let the user change one editable column of all selected records at once. Without a list of
     * column keys every editable column is offered. The callback can limit this to some users.
     *
     * @param  list<string>|null  $columns
     * @param  (Closure(): bool)|null  $visible
     */
    public function bulkEdit(?array $columns = null, ?Closure $visible = null): self
    {
        $this->hasBulkEdit = $visible === null || $visible();
        $this->bulkEditKeys = $columns;

        return $this;
    }

    /**
     * Get the columns the user can edit for all selected records at once, keyed by column.
     *
     * @return array<string, Column>
     */
    public function bulkEditColumns(): array
    {
        if (! $this->hasBulkEdit) {
            return [];
        }

        return array_filter(
            $this->columns,
            fn (Column $column): bool => $column->isEditable && ($this->bulkEditKeys === null || in_array($column->key, $this->bulkEditKeys, true)),
        );
    }

    /**
     * Let the user see, restore and, when the callback allows it, permanently delete the records
     * that were soft deleted. The table's model must use the `SoftDeletes` trait.
     *
     * @param  (Closure(): bool)|null  $forceDelete  Without it, records cannot be deleted for good.
     */
    public function withTrash(?Closure $forceDelete = null): self
    {
        $this->needsQuery(true, 'withTrash()', 'Use a filter or a toggle on a column of the rows.');

        $model = $this->query()->getModel();

        if (! method_exists($model, 'getDeletedAtColumn')) {
            throw new LogicException('withTrash() needs a model that uses the SoftDeletes trait, and '.$model::class.' does not.');
        }

        $this->hasTrash = true;
        $this->deletedAtColumn = $model->getDeletedAtColumn();
        $this->forceDeleteWhen = $forceDelete;

        return $this;
    }

    public function canForceDelete(): bool
    {
        return $this->hasTrash && $this->forceDeleteWhen !== null && ($this->forceDeleteWhen)();
    }

    /**
     * Determine whether a record sits in the trash.
     */
    public function isTrashed(Model $record): bool
    {
        return $this->hasTrash && $record->getAttribute($this->deletedAtColumn) !== null;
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
     * Get the label of a column, filter, sort, group, toggle, action or field that was not given
     * one: its key as words, e.g. "Created at", passed through the translator.
     */
    public static function defaultLabel(string $key): string
    {
        $label = str($key)->headline()->lower()->ucfirst()->toString();
        $translated = __($label);

        return is_string($translated) ? $translated : $label;
    }

    /**
     * Load the column summaries and the group counts in a request of their own, right after the
     * records. They are then only worked out again when the results change, not on every page or
     * sort. Worth it on a large table, where they would hold the records up.
     */
    public function deferSummaries(bool $defer = true): self
    {
        $this->defersSummaries = $defer;

        return $this;
    }

    /**
     * Open the table with this built-in view, for users who have not chosen a default of their
     * own. An address that already says what to show is left alone.
     */
    public function defaultView(string $key): self
    {
        $this->defaultView = $key;

        return $this;
    }

    /**
     * Show the views as tabs above the toolbar instead of in a menu. On a narrow screen the menu
     * is used all the same. With viewCounts() the counts load right after the page, on their own.
     */
    public function viewTabs(): self
    {
        $this->hasViewTabs = true;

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
     * The callback can limit this to some users, e.g. with a permission check. With `inlineSelected`
     * "Export selected" is a button on the bulk actions bar instead of an item in its "More actions" menu.
     * With `formats` the user picks the file from a menu, in the given order, e.g. the CSV file and an
     * Excel file: see `ExportFormat`. With `using` the callback builds the download instead of the CSV
     * file, as one format that the buttons do not name; it cannot be combined with `formats`.
     *
     * @param  (Closure(): bool)|null  $visible
     * @param  list<ExportFormat>|null  $formats
     * @param  (Closure(Builder<covariant Model>, list<Column>, string): Response)|null  $using
     */
    public function exportable(
        ?string $name = null,
        ?Closure $visible = null,
        ?bool $inlineSelected = null,
        ?Closure $using = null,
        ?array $formats = null,
    ): self {
        if ($formats !== null && $using !== null) {
            throw new LogicException('Pass either the export formats or one callback to exportable(), not both: make the callback an ExportFormat.');
        }

        if ($formats !== null) {
            $this->exportFormats = collect($formats)->filter(fn (ExportFormat $format): bool => $format->isVisible())->keyBy('key')->all();
        } elseif ($using !== null) {
            $this->exportFormats = ['file' => ExportFormat::unnamed($using)];
        } elseif ($this->exportFormats === []) {
            $this->exportFormats = ['csv' => ExportFormat::csv()];
        }

        $isVisible = ($visible === null || $visible()) && $this->exportFormats !== [];

        $this->exportName = $isVisible ? $name ?? $this->key : null;
        $this->exportsSelectedInline = $inlineSelected ?? $this->exportsSelectedInline;

        return $this;
    }

    /**
     * Get the export format with the given key, or the first one when no key is given.
     */
    public function exportFormat(?string $key = null): ?ExportFormat
    {
        return $key === null ? array_values($this->exportFormats)[0] ?? null : $this->exportFormats[$key] ?? null;
    }

    /**
     * Whether the user picks the exported file from a menu of formats.
     */
    public function hasExportFormatMenu(): bool
    {
        return count($this->exportFormats) > 1;
    }

    /**
     * Whether a callback of `exportable(using:)` builds the download instead of the CSV file.
     *
     * @deprecated since 1.12.0, use `exportFormat()?->isCsv()` instead.
     */
    public function exportsWithCallback(): bool
    {
        return $this->exportFormat()?->isCsv() === false;
    }

    /**
     * Build the download with the callback of `exportable(using:)`.
     *
     * @deprecated since 1.12.0, use `exportFormat()->download()` instead.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<Column>  $columns
     */
    public function exportWithCallback(Builder $query, array $columns, string $fileName): Response
    {
        $format = $this->exportFormat();

        if ($format === null || $format->isCsv()) {
            throw new LogicException('The table has no export callback: pass one with exportable(using: ...).');
        }

        return $format->download($query, $columns, $fileName);
    }

    /**
     * Show "Export selected" as a button on the bulk actions bar.
     *
     * @deprecated since 1.2.0, use `exportable(inlineSelected: true)` instead.
     */
    public function inlineExportSelected(bool $enabled = true): self
    {
        $this->exportsSelectedInline = $enabled;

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
     * Mark whole rows by their record: "muted" fades a row, and zinc, lime, green, sky, amber, red
     * or violet tints it and draws a stripe along its start. Null leaves the row as it is.
     *
     * @param  Closure(Model): ?string  $color
     */
    public function rowColor(Closure $color): self
    {
        $this->rowColorUsing = $color;

        return $this;
    }

    public function rowColorFor(Model $record): ?string
    {
        return $this->rowColorUsing ? ($this->rowColorUsing)($record) : null;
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
        return $this->source instanceof RowSource ? $this->source->query($this->columnNames()) : $this->source->clone();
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

    /**
     * Search with a callback of your own instead of the `searchable()` columns, e.g. to look the term
     * up in a search engine or to search related records with a subquery. The callback receives the
     * query and the trimmed term and narrows the query; what it returns is not used. It is not called
     * for an empty term. Its conditions are kept in brackets of their own, so an `orWhere` in it never
     * loosens the table's query or the filters. With both given, this wins over `searchable()`.
     *
     * @param  Closure(Builder<covariant Model>, string): mixed  $search
     */
    public function searchUsing(Closure $search, ?string $placeholder = null): self
    {
        $this->searchUsing = $search;
        $this->searchPlaceholder = $placeholder ?? $this->searchPlaceholder;

        return $this;
    }

    public function defaultPerPage(): int
    {
        return $this->perPageOptions[0];
    }

    /**
     * Narrow the query to records matching the search term: with the `searchUsing()` callback
     * when the table has one, or else in the `searchable()` columns.
     *
     * @param  Builder<covariant Model>  $query
     */
    public function applySearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        if ($this->searchUsing !== null) {
            $query->where(fn (Builder $query) => ($this->searchUsing)($query, $term));

            return;
        }

        if ($this->searchColumns === []) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $query) use ($like): void {
            foreach ($this->searchColumns as $column) {
                // "category.name" searches the name of the related category.
                if (str_contains($column, '.')) {
                    $relation = Str::beforeLast($column, '.');
                    $attribute = Str::afterLast($column, '.');

                    $query->orWhereHas($relation, fn (Builder $related) => $related->whereLike($related->qualifyColumn($attribute), $like));
                } else {
                    $query->orWhereLike($column, $like);
                }
            }
        });
    }

    /**
     * Order the query by a known sort, falling back to the default one. Given rows that are not
     * sorted, or that a sort leaves equal, keep the order they were given in.
     *
     * @param  Builder<covariant Model>  $query
     */
    public function applySort(Builder $query, string $sort, string $direction): void
    {
        $sort = $this->sorts[$sort] ?? $this->sorts[$this->defaultSort] ?? null;
        $direction = $direction === 'asc' ? 'asc' : 'desc';

        $sort?->apply($query, $direction);

        if ($this->hasRows()) {
            $query->orderBy('_rowid_');

            return;
        }

        $query->orderBy($query->getModel()->getQualifiedKeyName(), $direction);
    }
}
