<?php

namespace ErsanSerkan\DataTable;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

final class Sort
{
    use HasVisibility;

    public string $label;

    public string $column;

    public string $ascendingLabel;

    public string $descendingLabel;

    private ?string $relation = null;

    private string $relationAttribute = '';

    /** @var (Closure(Builder<covariant Model>, string): mixed)|null */
    private ?Closure $orderUsing = null;

    private function __construct(public readonly string $key)
    {
        $this->label = Table::defaultLabel($key);
        $this->column = $key;
        $this->ascendingLabel = __('A-Z');
        $this->descendingLabel = __('Z-A');
    }

    /**
     * Create a sort option for the column with the given key.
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

    public function column(string $column): self
    {
        $this->column = $column;

        return $this;
    }

    /**
     * Sort by an attribute of a related record, e.g. the name of the category a product belongs to.
     * The relationship must lead to one record: `belongsTo` or `hasOne`.
     */
    public function relation(string $relation, string $attribute): self
    {
        $this->relation = $relation;
        $this->relationAttribute = $attribute;

        return $this;
    }

    public function usesRelation(): bool
    {
        return $this->relation !== null && $this->orderUsing === null;
    }

    /**
     * Order the query yourself. The callback receives the query and the direction, "asc" or "desc".
     *
     * @param  Closure(Builder<covariant Model>, string): mixed  $order
     */
    public function using(Closure $order): self
    {
        $this->orderUsing = $order;

        return $this;
    }

    /**
     * Order a query by this sort.
     *
     * @param  Builder<covariant Model>  $query
     * @param  'asc'|'desc'  $direction
     */
    public function apply(Builder $query, string $direction): void
    {
        match (true) {
            $this->orderUsing !== null => ($this->orderUsing)($query, $direction),
            $this->relation !== null => $query->orderBy(self::relatedValue($query, $this->relation, $this->relationAttribute), $direction),
            default => $query->orderBy($this->column, $direction),
        };
    }

    /**
     * Build the subquery that reads an attribute of the record a relationship leads to. Ordering by a
     * subquery, unlike a join, leaves the rows of the query as they are.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public static function relatedValue(Builder $query, string $relation, string $attribute): Builder
    {
        $relation = Relation::noConstraints(fn () => $query->getModel()->{$relation}());

        return $relation->getRelationExistenceQuery($relation->getRelated()->newQuery(), $query, [$attribute])->limit(1);
    }

    /**
     * Name the two directions, e.g. "Oldest first" and "Newest first".
     */
    public function directions(string $ascending, string $descending): self
    {
        $this->ascendingLabel = $ascending;
        $this->descendingLabel = $descending;

        return $this;
    }

    public function directionLabel(string $direction): string
    {
        return $direction === 'asc' ? $this->ascendingLabel : $this->descendingLabel;
    }
}
