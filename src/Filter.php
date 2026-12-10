<?php

namespace ErsanSerkan\DataTable;

use BackedEnum;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;

final class Filter
{
    use HasVisibility;

    public string $label;

    public string $column;

    public ?string $icon = null;

    /** @var 'scalar'|'list'|'boolean'|'date'|'number'|'relation'|'text' */
    public string $type = 'scalar';

    /** @var array<string, string>|Closure(): array<string, string>|null */
    private array|Closure|null $options = null;

    /** @var array<string, string>|null */
    private ?array $resolvedOptions = null;

    /** How many options a search of the filter's options returns at most. */
    public int $searchLimit = 20;

    private bool $searchesOptions = false;

    private bool $hasEmptyOperators = true;

    private string $relation = '';

    private string $relationTitle = '';

    /** @var (Closure(Builder<covariant Model>): mixed)|null */
    private ?Closure $relationQuery = null;

    /** @var (Closure(Builder<covariant Model>, string, list<string>): mixed)|null */
    private ?Closure $applyUsing = null;

    private function __construct(public readonly string $key)
    {
        $this->label = Table::defaultLabel($key);
        $this->column = $key;
    }

    /**
     * Create a filter that picks one or more values of a column.
     */
    public static function make(string $key): self
    {
        return new self($key);
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Show a Flux icon next to the filter's name.
     */
    public function icon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function column(string $column): self
    {
        $this->column = $column;

        return $this;
    }

    /**
     * Treat the column as a JSON list and match records containing any chosen value.
     */
    public function list(): self
    {
        $this->type = 'list';

        return $this;
    }

    /**
     * Treat the column as a boolean with a "yes" and a "no" option.
     */
    public function boolean(): self
    {
        $this->type = 'boolean';

        return $this;
    }

    /**
     * Compare the column with a date the user picks: on, after or before it, or between two dates.
     */
    public function date(): self
    {
        $this->type = 'date';

        return $this;
    }

    /**
     * Compare the column with a number the user types: equal to, greater or less than it, or between two numbers.
     */
    public function number(): self
    {
        $this->type = 'number';

        return $this;
    }

    /**
     * Match records through a relationship. The options are the related records in use,
     * labelled by the given attribute, and the callback can narrow or reorder them.
     *
     * @param  (Closure(Builder<covariant Model>): mixed)|null  $query
     */
    public function relation(string $relation, string $titleAttribute, ?Closure $query = null): self
    {
        $this->type = 'relation';
        $this->relation = $relation;
        $this->relationTitle = $titleAttribute;
        $this->relationQuery = $query;

        return $this;
    }

    /**
     * Match the column against text the user types, or on whether it is empty.
     */
    public function text(): self
    {
        $this->type = 'text';

        return $this;
    }

    public function isText(): bool
    {
        return $this->type === 'text';
    }

    /**
     * Narrow the query with a callback of your own instead of by the filter's column or relationship,
     * e.g. for a value that is not a column. The callback receives the query, the operator as it is
     * ("is", "is_not", "empty", "after", "between", ...) and the chosen values. It is called with no
     * values for "empty" and "not_empty", and not at all while another operator has no value. The
     * type still decides what the filter offers: its operators, options and fields.
     *
     * @param  Closure(Builder<covariant Model>, string, list<string>): mixed  $apply
     */
    public function using(Closure $apply): self
    {
        $this->applyUsing = $apply;

        return $this;
    }

    /**
     * Determine whether the operator filters on its own, without a value.
     */
    public function isValueless(string $operator): bool
    {
        return in_array($operator, ['empty', 'not_empty'], true) && isset($this->operators()[$operator]);
    }

    /**
     * Leave out "is empty" and "is not empty", for a column or relationship that always has a value.
     */
    public function withoutEmptyOperators(): self
    {
        $this->hasEmptyOperators = false;

        return $this;
    }

    /**
     * Load the options from the server as the user types instead of all at once, for a relationship
     * or a column with more values than fit a list. It has no effect on options you set yourself.
     */
    public function searchable(int $limit = 20): self
    {
        $this->searchesOptions = true;
        $this->searchLimit = max(1, $limit);

        return $this;
    }

    /**
     * Determine whether the filter's options are searched on the server.
     */
    public function isSearchable(): bool
    {
        return $this->searchesOptions && $this->options === null && in_array($this->type, ['scalar', 'relation'], true);
    }

    /**
     * Find the options that contain a term, at most the given number of them. Wildcards are matched literally.
     *
     * @param  Builder<covariant Model>  $query
     * @return array<string, string>
     */
    public function searchOptions(Builder $query, string $term, int $limit): array
    {
        $term = trim($term);
        $like = '%'.addcslashes($term, '%_\\').'%';

        if ($this->type === 'relation') {
            $related = $this->relatedQuery($query);

            return $this->titlesOf($related->when($term !== '', fn (Builder $related) => $related->whereLike($related->qualifyColumn($this->relationTitle), $like))->limit($limit));
        }

        return $this->valuesOf($this->columnQuery($query)->when($term !== '', fn (Builder $values) => $values->whereLike($this->column, $like))->limit($limit));
    }

    /**
     * Get the labels of the given values, leaving out any the filter does not offer.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $values
     * @return array<string, string>
     */
    public function labelsFor(Builder $query, array $values): array
    {
        if ($values === []) {
            return [];
        }

        return $this->type === 'relation'
            ? $this->titlesOf($this->relatedQuery($query)->whereKey($values))
            : $this->valuesOf($this->columnQuery($query)->whereIn($this->column, $values));
    }

    public function isDate(): bool
    {
        return $this->type === 'date';
    }

    public function isNumber(): bool
    {
        return $this->type === 'number';
    }

    /**
     * Determine whether the filter compares the column with a typed value instead of offering options.
     */
    public function isComparison(): bool
    {
        return $this->isDate() || $this->isNumber() || $this->isText();
    }

    /**
     * Get the operators the filter supports keyed by operator, default first.
     *
     * @return array<string, string>
     */
    public function operators(): array
    {
        $operators = match ($this->type) {
            'date' => ['after' => __('is after'), 'before' => __('is before'), 'on' => __('is on'), 'between' => __('is between')],
            'number' => ['greater' => __('is greater than'), 'less' => __('is less than'), 'is' => __('is'), 'between' => __('is between')],
            'text' => ['contains' => __('contains'), 'not_contains' => __('does not contain'), 'starts' => __('starts with'), 'ends' => __('ends with')],
            default => ['is' => __('is'), 'is_not' => __('is not')],
        };

        // A yes or no column is never empty, so the boolean filter has no use for these.
        return $this->hasEmptyOperators && $this->type !== 'boolean'
            ? [...$operators, 'empty' => __('is empty'), 'not_empty' => __('is not empty')]
            : $operators;
    }

    /**
     * Get the ready-made ranges a date filter offers, as "start/end" keyed by their name. Both
     * days belong to the range, and a range of one day starts and ends on it.
     *
     * @return array<string, string>
     */
    public static function datePresets(): array
    {
        $today = today();
        $range = fn (CarbonInterface $start, CarbonInterface $end): string => $start->toDateString().'/'.$end->toDateString();

        return [
            __('Today') => $range($today, $today),
            __('Yesterday') => $range($today->copy()->subDay(), $today->copy()->subDay()),
            __('Last 7 days') => $range($today->copy()->subDays(6), $today),
            __('Last 30 days') => $range($today->copy()->subDays(29), $today),
            __('This month') => $range($today->copy()->startOfMonth(), $today->copy()->endOfMonth()),
            __('Last month') => $range($today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()),
            __('This year') => $range($today->copy()->startOfYear(), $today->copy()->endOfYear()),
        ];
    }

    /**
     * Set the offered values keyed by value. Without this they are read from the column.
     *
     * @param  array<string, string>|Closure(): array<string, string>  $options
     */
    public function options(array|Closure $options): self
    {
        $this->options = $options;

        return $this;
    }

    /**
     * Get the offered values keyed by value.
     *
     * @param  Builder<covariant Model>  $query
     * @return array<string, string>
     */
    public function resolveOptions(Builder $query): array
    {
        return $this->resolvedOptions ??= match (true) {
            $this->options instanceof Closure => ($this->options)(),
            is_array($this->options) => $this->options,
            $this->isComparison() => [],
            $this->type === 'relation' => $this->relatedOptions($query),
            $this->type === 'boolean' => ['yes' => __('Yes'), 'no' => __('No')],
            $this->type === 'list' => $query->pluck($this->column)
                ->flatten()
                ->filter(fn (mixed $value): bool => is_string($value) && $value !== '')
                ->unique()
                ->sort()
                ->mapWithKeys(fn (string $value): array => [$value => $value])
                ->all(),
            default => $query->whereNotNull($this->column)
                ->distinct()
                ->orderBy($this->column)
                ->pluck($this->column, $this->column)
                ->map(fn (mixed $value): string => $value instanceof BackedEnum ? (string) $value->value : (string) $value)
                ->all(),
        };
    }

    /**
     * Narrow the query to records matching the chosen values: with the `using()` callback when
     * the filter has one, or else by its column or relationship.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $values
     */
    public function apply(Builder $query, string $operator, array $values): void
    {
        $isValueless = $this->isValueless($operator);

        if ($this->applyUsing !== null) {
            if ($isValueless || $values !== []) {
                ($this->applyUsing)($query, $operator, $isValueless ? [] : $values);
            }

            return;
        }

        if ($isValueless) {
            $this->applyEmpty($query, $operator === 'empty');

            return;
        }

        if ($values === []) {
            return;
        }

        if ($this->isText()) {
            $this->applyText($query, $operator, $values[0]);

            return;
        }

        $column = $this->column;
        $isNegated = $operator === 'is_not';

        match ($this->type) {
            'date' => $operator === 'between'
                ? $query->whereDate($column, '>=', min($values))->whereDate($column, '<=', max($values))
                : $query->whereDate($column, ['after' => '>', 'before' => '<'][$operator] ?? '=', $values[0]),
            'number' => $operator === 'between'
                ? $query->whereBetween($column, [min(array_map(floatval(...), $values)), max(array_map(floatval(...), $values))])
                : $query->where($column, ['greater' => '>', 'less' => '<'][$operator] ?? '=', (float) $values[0]),
            'relation' => $isNegated
                ? $query->whereDoesntHave($this->relation, fn (Builder $related) => $related->whereKey($values))
                : $query->whereHas($this->relation, fn (Builder $related) => $related->whereKey($values)),
            'list' => $query->where(function (Builder $query) use ($column, $values, $isNegated): void {
                foreach ($values as $value) {
                    $isNegated
                        ? $query->whereJsonDoesntContain($column, $value)
                        : $query->orWhereJsonContains($column, $value);
                }
            }),
            'boolean' => $query->whereIn(
                $column,
                array_map(fn (string $value): bool => ($value === 'yes') !== $isNegated, $values),
            ),
            default => $isNegated
                ? $query->where(fn (Builder $query) => $query->whereNotIn($column, $values)->orWhereNull($column))
                : $query->whereIn($column, $values),
        };
    }

    /**
     * Narrow the query to the records without a value, or to those with one. A relationship is empty
     * when it leads to no record, a list when it holds nothing, text when it is null or blank, and
     * a number or date when it is null.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function applyEmpty(Builder $query, bool $isEmpty): void
    {
        $column = $this->column;

        match ($this->type) {
            'relation' => $isEmpty ? $query->whereDoesntHave($this->relation) : $query->whereHas($this->relation),
            'list' => $isEmpty
                ? $query->where(fn (Builder $query) => $query->whereNull($column)->orWhereJsonLength($column, 0))
                : $query->whereNotNull($column)->whereJsonLength($column, '>', 0),
            'number', 'date' => $isEmpty ? $query->whereNull($column) : $query->whereNotNull($column),
            default => $isEmpty
                ? $query->where(fn (Builder $query) => $query->whereNull($column)->orWhere($column, ''))
                : $query->whereNotNull($column)->where($column, '!=', ''),
        };
    }

    /**
     * Narrow the query by text. Wildcards in the text are matched literally and case is ignored.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function applyText(Builder $query, string $operator, string $text): void
    {
        $column = $this->column;
        $escaped = addcslashes($text, '%_\\');

        match ($operator) {
            'not_contains' => $query->where(fn (Builder $query) => $query->whereNotLike($column, "%{$escaped}%")->orWhereNull($column)),
            'starts' => $query->whereLike($column, "{$escaped}%"),
            'ends' => $query->whereLike($column, "%{$escaped}"),
            default => $query->whereLike($column, "%{$escaped}%"),
        };
    }

    /**
     * Get the related records that the table's records point at, keyed by their key.
     *
     * @param  Builder<covariant Model>  $query
     * @return array<string, string>
     */
    private function relatedOptions(Builder $query): array
    {
        return $this->titlesOf($this->relatedQuery($query));
    }

    /**
     * Build the query for the related records the filter offers: those in use, in the order of
     * their title, narrowed by the filter's own callback.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private function relatedQuery(Builder $query): Builder
    {
        $relation = $query->getModel()->{$this->relation}();
        $records = $query->clone()->setEagerLoads([])->reorder();
        $related = $relation->getRelated();
        $options = $related->newQuery()->orderBy($this->relationTitle);

        // Only offer related records that at least one record of the table uses.
        match (true) {
            $relation instanceof BelongsTo => $options->whereIn(
                $relation->getQualifiedOwnerKeyName(),
                $records->select($relation->getQualifiedForeignKeyName()),
            ),
            $relation instanceof BelongsToMany => $options->whereIn(
                $related->getQualifiedKeyName(),
                $related->getConnection()->table($relation->getTable())
                    ->select($relation->getQualifiedRelatedPivotKeyName())
                    ->whereIn($relation->getQualifiedForeignPivotKeyName(), $records->select($relation->getQualifiedParentKeyName())),
            ),
            $relation instanceof HasOneOrMany => $options->whereIn(
                $relation->getQualifiedForeignKeyName(),
                $records->select($relation->getQualifiedParentKeyName()),
            ),
            default => null,
        };

        if ($this->relationQuery) {
            ($this->relationQuery)($options);
        }

        return $options;
    }

    /**
     * Read the titles of related records, keyed by their key.
     *
     * @param  Builder<covariant Model>  $related
     * @return array<string, string>
     */
    private function titlesOf(Builder $related): array
    {
        return $related->pluck($this->relationTitle, $related->getModel()->getKeyName())
            ->mapWithKeys(fn (mixed $title, int|string $key): array => [(string) $key => (string) $title])
            ->all();
    }

    /**
     * Build the query for the distinct values of the filter's column.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private function columnQuery(Builder $query): Builder
    {
        return $query->clone()->setEagerLoads([])->reorder()->whereNotNull($this->column)->distinct()->orderBy($this->column);
    }

    /**
     * Read the values of the filter's column, keyed by themselves.
     *
     * @param  Builder<covariant Model>  $values
     * @return array<string, string>
     */
    private function valuesOf(Builder $values): array
    {
        return $values->pluck($this->column)
            ->map(fn (mixed $value): string => $value instanceof BackedEnum ? (string) $value->value : (string) $value)
            ->mapWithKeys(fn (string $value): array => [$value => $value])
            ->all();
    }
}
