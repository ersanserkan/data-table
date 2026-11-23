<?php

namespace SerkanErsan\DataTable;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class DataTableServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap the package: views, the `<x-data-table>` component and the saved views table.
     */
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views/components', 'data-table');

        // The two Lucide icons the table uses that Flux does not ship with.
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/flux', 'flux');

        Blade::component('data-table::index', 'data-table');
        Blade::component('data-table::toolbar', 'data-table.toolbar');
        Blade::component('data-table::dialogs', 'data-table.dialogs');

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->publishes([
            __DIR__.'/../resources/views/components' => resource_path('views/vendor/data-table'),
        ], 'data-table-views');
    }
}
