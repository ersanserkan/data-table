<?php

namespace ErsanSerkan\DataTable;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Model;

final class Group
{
    public string $label;

    public string $column;

    /** @var (Closure(Model): ?string)|null */
    private ?Closure $titleUsing = null;

    private function __construct(public readonly string $key)
    {
        $this->label = str($key)->beforeLast('_id')->headline()->lower()->ucfirst()->toString();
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
