<?php

namespace ErsanSerkan\DataTable;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Group
{
    public string $label;

    public string $column;

    /** @var (Closure(Model): ?string)|null */
    private ?Closure $titleUsing = null;

    private ?string $orderRelation = null;

    private string $orderAttribute = '';

    private function __construct(public readonly string $key)
    {
        $this->label = Table::defaultLabel(str($key)->beforeLast('_id')->toString());
        $this->column = $key;
    }

    /**
     * Create a way to group the records under headings, by the column with the given key.
     */
    public static function make(string $key): self
    {
        return new self($key);
    }

    /**
     * Set the name shown in the "Group by" menu.
     */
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
     * Put the groups in the order of an attribute of a related record instead of the column's own
     * value, e.g. categories by name rather than by id.
     */
    public function orderByRelation(string $relation, string $attribute): self
    {
        $this->orderRelation = $relation;
        $this->orderAttribute = $attribute;

        return $this;
    }

    public function usesRelation(): bool
    {
        return $this->orderRelation !== null;
    }

    /**
     * Order a query so that the records of a group sit together.
     *
     * @param  Builder<covariant Model>  $query
     */
    public function applyOrder(Builder $query): void
    {
        if ($this->orderRelation !== null) {
            $query->orderBy(Sort::relatedValue($query, $this->orderRelation, $this->orderAttribute));
        }

        // Always by the column too, so that two related records with the same name stay apart.
        $query->orderBy($query->qualifyColumn($this->column));
    }

    /**
     * Compute the heading of a group from one of its records. Without this the column's value is shown.
     *
     * @param  Closure(Model): ?string  $title
     */
    public function title(Closure $title): self
    {
        $this->titleUsing = $title;

        return $this;
    }

    /**
     * Get the value that puts a record in its group, as text. Records without a value share the empty group.
     */
    public function valueFor(Model $record): string
    {
        $value = $record->getAttribute($this->column);

        return match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    public function titleFor(Model $record): string
    {
        $title = $this->titleUsing ? ($this->titleUsing)($record) : $this->valueFor($record);

        return $title === null || $title === '' ? '—' : $title;
    }
}
