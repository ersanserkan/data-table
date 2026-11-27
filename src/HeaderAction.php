<?php

namespace ErsanSerkan\DataTable;

use Closure;

final class HeaderAction
{
    use HasVisibility;

    public string $label;

    public ?string $icon = null;

    public bool $isPrimary = false;

    public bool $isDanger = false;

    public bool $hasSeparatorBefore = false;

    public ?string $url = null;

    public ?string $modal = null;

    public ?string $confirmTitle = null;

    public ?string $confirmMessage = null;

    /** @var (Closure(): mixed)|null */
    private ?Closure $action = null;

    private function __construct(public readonly string $key)
    {
        $this->label = Table::defaultLabel($key);
    }

    /**
     * Create an action for the table as a whole, shown at the end of its toolbar.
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

    /**
     * Show the action as a filled button in the toolbar instead of in the overflow menu.
     */
    public function primary(): self
    {
        $this->isPrimary = true;

        return $this;
    }

    public function danger(): self
    {
        $this->isDanger = true;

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
     * Run the callback. It ignores the row selection. A returned string is shown as a toast.
     *
     * @param  Closure(): mixed  $action
     */
    public function action(Closure $action): self
    {
        $this->action = $action;

        return $this;
    }

    /**
     * Link somewhere instead of running an action.
     */
    public function url(string $url): self
    {
        $this->url = $url;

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

    public function run(): ?string
    {
        $result = $this->action ? ($this->action)() : null;

        return is_string($result) ? $result : null;
    }
}
