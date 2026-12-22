<?php

namespace ErsanSerkan\DataTable\Tests\Fixtures;

use Closure;
use ErsanSerkan\DataTable\DataTableComponent;
use ErsanSerkan\DataTable\Table;

/**
 * A table of given rows that each test describes.
 */
class RowTable extends DataTableComponent
{
    /** @var (Closure(): Table)|null */
    public static ?Closure $tableUsing = null;

    protected function table(): Table
    {
        return (static::$tableUsing)();
    }

    public function render(): string
    {
        return '<div><x-data-table /></div>';
    }
}
