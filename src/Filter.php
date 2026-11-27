<?php

namespace ErsanSerkan\DataTable;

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

    private string $relation = '';

    private string $relationTitle = '';

    /** @var (Closure(Builder<covariant Model>): mixed)|null */
    private ?Closure $relationQuery = null;

    private function __construct(public readonly string $key)
    {
        $this->label = str($key)->headline()->lower()->ucfirst()->toString();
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
     * Determine whether the operator filters on its own, without a value.
     */
    public function isValueless(string $operator): bool
    {
        return $this->isText() && in_array($operator, ['empty', 'not_empty'], true);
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
        return match ($this->type) {
            'date' => ['after' => __('is after'), 'before' => __('is before'), 'on' => __('is on'), 'between' => __('is between')],
            'number' => ['greater' => __('is greater than'), 'less' => __('is less than'), 'is' => __('is'), 'between' => __('is between')],
            'text' => [
                'contains' => __('contains'),
                'not_contains' => __('does not contain'),
                'starts' => __('starts with'),
                'ends' => __('ends with'),
                'empty' => __('is empty'),
                'not_empty' => __('is not empty'),
            ],
            default => ['is' => __('is'), 'is_not' => __('is not')],
        };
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
                ->map(fn (mixed $value): string => $value instanceof \BackedEnum ? (string) $value->value : (string) $value)
                ->all(),
        };
    }

    /**
     * Narrow the query to records matching the chosen values.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $values
     */
    public function apply(Builder $query, string $operator, array $values): void
    {
        if ($this->isText()) {
            if ($values !== [] || $this->isValueless($operator)) {
                $this->applyText($query, $operator, $values[0] ?? '');
            }

            return;
        }

        if ($values === []) {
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
     * Narrow the query by text. Wildcards in the text are matched literally and case is ignored.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function applyText(Builder $query, string $operator, string $text): void
    {
        $column = $this->column;
        $escaped = addcslashes($text, '%_\\');

        match ($operator) {
            'empty' => $query->where(fn (Builder $query) => $query->whereNull($column)->orWhere($column, '')),
            'not_empty' => $query->whereNotNull($column)->where($column, '!=', ''),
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

        return $options->pluck($this->relationTitle, $related->getKeyName())
            ->mapWithKeys(fn (mixed $title, int|string $key): array => [(string) $key => (string) $title])
            ->all();
    }
}
