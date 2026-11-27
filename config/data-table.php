<?php

use ErsanSerkan\DataTable\Models\DataTableView;

return [

    /*
    |--------------------------------------------------------------------------
    | Table Defaults
    |--------------------------------------------------------------------------
    |
    | Every table starts with these, and a table can still set its own with
    | perPageOptions() and defaultDensity(). The first page size is the one
    | used until the user picks another. The density is "compact",
    | "default" or "comfortable".
    |
    */

    'per_page_options' => [50, 100, 250],

    'density' => 'default',

    /*
    |--------------------------------------------------------------------------
    | View Counts
    |--------------------------------------------------------------------------
    |
    | Tables that call viewCounts() count the records of each view when the
    | views menu opens. A count is kept for this many seconds. On large
    | tables, set a limit so that counting stops there: "10,000+".
    |
    */

    'view_counts' => [
        'cache_seconds' => 30,
        'limit' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Export
    |--------------------------------------------------------------------------
    |
    | Records are read in chunks of this size while a CSV file is written.
    | The byte order mark makes spreadsheet programs read the file as
    | UTF-8, which keeps accented letters intact.
    |
    */

    'export' => [
        'chunk' => 500,
        'bom' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Saved Views
    |--------------------------------------------------------------------------
    |
    | The model and table that hold the views users save. A model of your own
    | must extend the package's model. The table name is read when the table
    | is created, so change it before you run the package's migration:
    | changing it afterwards does not rename an existing table.
    |
    */

    'views' => [
        'model' => DataTableView::class,
        'table' => 'data_table_views',
    ],

];
