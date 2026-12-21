<?php

namespace ErsanSerkan\DataTable;

use Closure;
use Illuminate\Database\Eloquent\Model;

final class RowAction
{
    public string $label;

    public ?string $icon = null;

    public bool $isDanger = false;

    public bool $isInline = false;

    public bool $hasSeparatorBefore = false;

    /** The Flux colour of the inline button, e.g. "green" or "red". */
    public ?string $color = null;

    public bool $showsLabel = false;

    public ?string $confirmTitle = null;

    public ?string $confirmMessage = null;

    /** @var array<string, Field> */
    public array $fields = [];

    /** @var (Closure(Model, array<string, mixed>): mixed)|null */
    private ?Closure $action = null;

    /** @var (Closure(Model): string)|null */
    private ?Closure $urlUsing = null;

    /** @var (Closure(Model): bool)|null */
    private ?Closure $visibleUsing = null;

    /** @var (Closure(Model, array<string, mixed>): mixed)|null */
    private ?Closure $undoUsing = null;

    private function __construct(public readonly string $key)
    {
        $this->label = Table::defaultLabel($key);
    }

    /**
     * Create an action that runs on a single record, from the menu at the end of its row.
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
     * Show the action as an icon button in the row instead of in the menu.
     */
    public function inline(): self
    {
        $this->isInline = true;

        return $this;
    }

    /**
     * Fill the inline button with a Flux colour, such as green, red, amber, blue or zinc. The
     * button is then always shown, not only while the row is hovered. Ignored in the menu.
     */
    public function color(string $color): self
    {
        $this->color = $color;

        return $this;
    }

    /**
     * Write the label beside the icon of the inline button. The button is then always shown,
     * not only while the row is hovered.
     */
    public function showLabel(): self
    {
        $this->showsLabel = true;

        return $this;
    }

    /**
     * Whether the inline button has a colour or a label, which keeps it shown on every row.
     */
    public function hasProminentButton(): bool
    {
        return $this->color !== null || $this->showsLabel;
    }

    /**
     * The Flux variant of the inline button. A plain icon button stays a ghost button, also for
     * a dangerous action, so that only a colour or a label changes how an action looks.
     */
    public function inlineVariant(): string
    {
        return match (true) {
            $this->color !== null => 'primary',
            $this->isDanger && $this->showsLabel => 'danger',
            default => 'ghost',
        };
    }

    /**
     * Start a new group in the menu.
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
     * Run the callback with the record. A returned string is shown as a toast.
     *
     * @param  Closure(Model, array<string, mixed>): mixed  $action  The second argument holds the values of the action's form.
     */
    public function action(Closure $action): self
    {
        $this->action = $action;

        return $this;
    }

    /**
     * Link to a page of the record instead of running an action.
     *
     * @param  Closure(Model): string  $url
     */
    public function url(Closure $url): self
    {
        $this->urlUsing = $url;

        return $this;
    }

    /**
     * Only offer the action for the records the callback accepts.
     *
     * @param  Closure(Model): bool  $visible
     */
    public function visible(Closure $visible): self
    {
        $this->visibleUsing = $visible;

        return $this;
    }

    /**
     * Offer to undo the action right after it ran. The callback receives the record and the
     * attributes it had before the action, and puts the record back.
     *
     * @param  Closure(Model, array<string, mixed>): mixed  $undo
     */
    public function undo(Closure $undo): self
    {
        $this->undoUsing = $undo;

        return $this;
    }

    public function hasUndo(): bool
    {
        return $this->undoUsing !== null;
    }

    /**
     * @param  array<string, mixed>  $before
     */
    public function runUndo(Model $record, array $before): void
    {
        if ($this->undoUsing) {
            ($this->undoUsing)($record, $before);
        }
    }

    public function isVisibleFor(Model $record): bool
    {
        return $this->visibleUsing === null || ($this->visibleUsing)($record);
    }

    public function urlFor(Model $record): ?string
    {
        return $this->urlUsing ? ($this->urlUsing)($record) : null;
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
     * @param  array<string, mixed>  $data
     */
    public function run(Model $record, array $data = []): ?string
    {
        $result = $this->action ? ($this->action)($record, $data) : null;

        return is_string($result) ? $result : null;
    }
}
