<?php

namespace ErsanSerkan\DataTable;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Filter
{
    public string $label;

    public string $column;

    public ?string $icon = null;

    /** @var 'scalar'|'list'|'boolean'|'date' */
    public string $type = 'scalar';

    /** @var array<string, string>|Closure(): array<string, string>|null */
    private array|Closure|null $options = null;

    /** @var array<string, string>|null */
    private ?array $resolvedOptions = null;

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

    public function isDate(): bool
    {
        return $this->type === 'date';
    }

    /**
     * Get the operators the filter supports keyed by operator, default first.
     *
     * @return array<string, string>
     */
    public function operators(): array
    {
        return $this->isDate()
            ? ['after' => __('is after'), 'before' => __('is before'), 'on' => __('is on'), 'between' => __('is between')]
            : ['is' => __('is'), 'is_not' => __('is not')];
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
            $this->type === 'date' => [],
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
        if ($values === []) {
            return;
        }

        $column = $this->column;
        $isNegated = $operator === 'is_not';

        match ($this->type) {
            'date' => $operator === 'between'
                ? $query->whereDate($column, '>=', min($values))->whereDate($column, '<=', max($values))
                : $query->whereDate($column, ['after' => '>', 'before' => '<'][$operator] ?? '=', $values[0]),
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
}
