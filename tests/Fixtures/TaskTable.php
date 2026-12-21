<?php

namespace ErsanSerkan\DataTable\Tests\Fixtures;

use Closure;
use ErsanSerkan\DataTable\Column;
use ErsanSerkan\DataTable\DataTableComponent;
use ErsanSerkan\DataTable\RowAction;
use ErsanSerkan\DataTable\Table;

/**
 * A table of tasks whose row actions each test sets.
 */
class TaskTable extends DataTableComponent
{
    /** @var (Closure(): list<RowAction>)|null */
    public static ?Closure $rowActionsUsing = null;

    protected function table(): Table
    {
        return Table::make('tasks', Task::query())
            ->primaryColumn(Column::make('title'))
            ->rowActions(static::$rowActionsUsing ? (static::$rowActionsUsing)() : []);
    }

    public function render(): string
    {
        return '<div><x-data-table /></div>';
    }
}
