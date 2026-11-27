<?php

namespace ErsanSerkan\DataTable;

use Closure;
use Illuminate\Validation\Rule;

final class Field
{
    public string $label;

    /** @var 'text'|'number'|'textarea'|'select'|'checkbox'|'date' */
    public string $type = 'text';

    public ?string $placeholder = null;

    public mixed $default = null;

    /** @var list<mixed> */
    private array $rules = [];

    /** @var array<array-key, string>|(Closure(): array<array-key, string>)|null */
    private array|Closure|null $options = null;

    private function __construct(public readonly string $key)
    {
        $this->label = Table::defaultLabel($key);
    }

    /**
     * Create a field of the form an action asks the user to fill in before it runs.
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

    public function placeholder(string $placeholder): self
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    /**
     * Set the value the field starts with.
     */
    public function default(mixed $default): self
    {
        $this->default = $default;

        return $this;
    }

    public function number(): self
    {
        $this->type = 'number';

        return $this;
    }

    public function textarea(): self
    {
        $this->type = 'textarea';

        return $this;
    }

    public function date(): self
    {
        $this->type = 'date';

        return $this;
    }

    public function checkbox(): self
    {
        $this->type = 'checkbox';
        $this->default ??= false;

        return $this;
    }

    /**
     * Offer a list to pick from, keyed by value.
     *
     * @param  array<array-key, string>|Closure(): array<array-key, string>  $options
     */
    public function select(array|Closure $options): self
    {
        $this->type = 'select';
        $this->options = $options;

        return $this;
    }

    /**
     * Set the validation rules of the field.
     *
     * @param  list<mixed>  $rules
     */
    public function rules(array $rules): self
    {
        $this->rules = $rules;

        return $this;
    }

    /**
     * Get the options of a select field, keyed by value.
     *
     * @return array<array-key, string>
     */
    public function resolveOptions(): array
    {
        return $this->options instanceof Closure ? ($this->options)() : ($this->options ?? []);
    }

    /**
     * Get the validation rules. A value picked from a list must be one of its options.
     *
     * @return list<mixed>
     */
    public function resolveRules(): array
    {
        return match ($this->type) {
            'select' => [...$this->rules, Rule::in(array_map(strval(...), array_keys($this->resolveOptions())))],
            'checkbox' => [...$this->rules, 'boolean'],
            default => $this->rules,
        };
    }
}
