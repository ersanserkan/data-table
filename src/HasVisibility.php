<?php

namespace ErsanSerkan\DataTable;

use Closure;

/**
 * Lets a part of a table be left out for the current user. A part that is not visible
 * is dropped from the table definition, so it cannot be used from the browser either.
 */
trait HasVisibility
{
    /** @var (Closure(): bool)|null */
    private ?Closure $visibleWhen = null;

    /**
     * Only include this in the table when the callback returns true, e.g. a permission check.
     *
     * @param  Closure(): bool  $visible
     */
    public function visible(Closure $visible): static
    {
        $this->visibleWhen = $visible;

        return $this;
    }

    public function isVisible(): bool
    {
        return $this->visibleWhen === null || ($this->visibleWhen)();
    }
}
