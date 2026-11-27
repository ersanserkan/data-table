<?php

namespace ErsanSerkan\DataTable;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class BulkAction
{
    use HasVisibility;

    public string $label;

    public ?string $icon = null;

    public bool $isDanger = false;

    public bool $isInline = false;

    public bool $hasSeparatorBefore = false;

    public ?string $modal = null;

    public ?string $confirmTitle = null;

    public ?string $confirmMessage = null;

    /** @var array<string, Field> */
    public array $fields = [];

    /** @var (Closure(Builder<covariant Model>, array<string, mixed>): ?string)|null */
    private ?Closure $action = null;

    private function __construct(public readonly string $key)
    {
        $this->label = Table::defaultLabel($key);
    }

    /**
     * Create an action that runs on the selected records.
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

    public function icon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function danger(): self
    {
        $this->isDanger = true;

        return $this;
    }

    /**
     * Show the action as a button in the bulk bar instead of in the overflow menu.
     */
    public function inline(): self
    {
        $this->isInline = true;

        return $this;
    }

    /**
     * Start a new group in the overflow menu.
     */
    public function separator(): self
    {
        $this->hasSeparatorBefore = true;

        return $this;
    }

    /**
     * Ask for confirmation before running the action.
     */
    public function confirm(string $title, string $message): self
    {
        $this->confirmTitle = $title;
        $this->confirmMessage = $message;

        return $this;
    }

    /**
     * Run the callback with a query for the selected records. A returned string is shown as a toast.
     *
     * @param  Closure(Builder<covariant Model>, array<string, mixed>): ?string  $action  The second argument holds the values of the action's form.
     */
    public function action(Closure $action): self
    {
        $this->action = $action;

        return $this;
    }

    /**
     * Open a Flux modal owned by the page instead of running an action.
     */
    public function modal(string $name): self
    {
        $this->modal = $name;

        return $this;
    }

    /**
     * Ask the user to fill in a form before the action runs. The action then also receives the
     * validated values, keyed by field.
     *
     * @param  list<Field>  $fields
     */
    public function form(array $fields): self
    {
        $this->fields = collect($fields)->keyBy('key')->all();

        return $this;
    }

    public function hasForm(): bool
    {
        return $this->fields !== [];
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @param  array<string, mixed>  $data
     */
    public function run(Builder $query, array $data = []): ?string
    {
        return $this->action ? ($this->action)($query, $data) : null;
    }
}
