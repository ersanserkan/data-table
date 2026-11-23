<?php

namespace SerkanErsan\DataTable;

use BackedEnum;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

final class Column
{
    public string $label;

    public string $align = 'start';

    public ?string $sortKey = null;

    public bool $isVisibleByDefault = true;

    public bool $isMuted = false;

    public ?string $view = null;

    private ?Closure $formatUsing = null;

    private ?Closure $badgeColorUsing = null;

    private ?Closure $imageUsing = null;

    private function __construct(public readonly string $key)
    {
        $this->label = str($key)->headline()->lower()->ucfirst()->toString();
    }

    /**
     * Create a column that shows the attribute with the given key.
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
     * Align the column to the end, as is usual for numbers.
     */
    public function alignEnd(): self
    {
        $this->align = 'end';

        return $this;
    }

    /**
     * Let the header sort the table using the sort with the given key.
     */
    public function sortable(?string $sortKey = null): self
    {
        $this->sortKey = $sortKey ?? $this->key;

        return $this;
    }

    /**
     * Hide the column until the user turns it on.
     */
    public function hiddenByDefault(): self
    {
        $this->isVisibleByDefault = false;

        return $this;
    }

    /**
     * Render the value in a subdued colour.
     */
    public function muted(): self
    {
        $this->isMuted = true;

        return $this;
    }

    /**
     * Compute the displayed text from the record.
     *
     * @param  Closure(Model): (string|int|float|null)  $callback
     */
    public function format(Closure $callback): self
    {
        $this->formatUsing = $callback;

        return $this;
    }

    /**
     * Format the attribute as a date.
     */
    public function date(string $format = 'M j, Y'): self
    {
        return $this->format(function (Model $record) use ($format): ?string {
            $value = $record->getAttribute($this->key);

            return $value instanceof DateTimeInterface ? $value->format($format) : null;
        });
    }

    /**
     * Render the value as a badge whose colour comes from the record:
     * zinc, lime, green, sky, amber, red or violet.
     *
     * @param  Closure(Model): string  $color
     */
    public function badge(Closure $color): self
    {
        $this->badgeColorUsing = $color;

        return $this;
    }

    /**
     * Render the cell with a Blade view that receives `$record` and `$column`.
     */
    public function view(string $view): self
    {
        $this->view = $view;

        return $this;
    }

    /**
     * Show a thumbnail before the value. Only used by the primary column.
     *
     * @param  Closure(Model): ?string  $url
     */
    public function image(Closure $url): self
    {
        $this->imageUsing = $url;

        return $this;
    }

    public function isBadge(): bool
    {
        return $this->badgeColorUsing !== null;
    }

    public function hasImage(): bool
    {
        return $this->imageUsing !== null;
    }

    /**
     * Get the text shown for a record.
     */
    public function value(Model $record): string
    {
        $value = $this->formatUsing
            ? ($this->formatUsing)($record)
            : $record->getAttribute($this->key);

        return match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    public function badgeColor(Model $record): string
    {
        return $this->badgeColorUsing ? ($this->badgeColorUsing)($record) : 'zinc';
    }

    public function imageUrl(Model $record): ?string
    {
        return $this->imageUsing ? ($this->imageUsing)($record) : null;
    }
}
