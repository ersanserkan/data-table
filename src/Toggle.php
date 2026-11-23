<?php

namespace ErsanSerkan\DataTable;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Toggle
{
    public string $label;

    /**
     * @param  Closure(Builder<covariant Model>): mixed  $query
     */
    private function __construct(public readonly string $key, private readonly Closure $query)
    {
        $this->label = str($key)->headline()->lower()->ucfirst()->toString();
    }

    /**
     * Create an on/off switch that narrows the query while it is on.
     *
     * @param  Closure(Builder<covariant Model>): mixed  $query
     */
    public static function make(string $key, Closure $query): self
    {
        return new self($key, $query);
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * @param  Builder<covariant Model>  $query
     */
    public function apply(Builder $query): void
    {
        ($this->query)($query);
    }
}
