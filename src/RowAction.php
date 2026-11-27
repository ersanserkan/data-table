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

    public ?string $confirmTitle = null;

    public ?string $confirmMessage = null;

    /** @var (Closure(Model): mixed)|null */
    private ?Closure $action = null;

    /** @var (Closure(Model): string)|null */
    private ?Closure $urlUsing = null;

    /** @var (Closure(Model): bool)|null */
    private ?Closure $visibleUsing = null;

    private function __construct(public readonly string $key)
    {
        $this->label = str($key)->headline()->lower()->ucfirst()->toString();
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
     * @param  Closure(Model): mixed  $action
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

    public function isVisibleFor(Model $record): bool
    {
        return $this->visibleUsing === null || ($this->visibleUsing)($record);
    }

    public function urlFor(Model $record): ?string
    {
        return $this->urlUsing ? ($this->urlUsing)($record) : null;
    }

    public function run(Model $record): ?string
    {
        $result = $this->action ? ($this->action)($record) : null;

        return is_string($result) ? $result : null;
    }
}
