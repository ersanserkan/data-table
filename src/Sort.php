<?php

namespace ErsanSerkan\DataTable;

final class Sort
{
    use HasVisibility;

    public string $label;

    public string $column;

    public string $ascendingLabel;

    public string $descendingLabel;

    private function __construct(public readonly string $key)
    {
        $this->label = str($key)->headline()->lower()->ucfirst()->toString();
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
