<?php

namespace ErsanSerkan\DataTable;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class DataTableServiceProvider extends ServiceProvider
{
    /**
     * Register the package's configuration, which the app can override in config/data-table.php.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/data-table.php', 'data-table');
    }

    /**
     * Bootstrap the package: views, translations, the `<x-data-table>` component and the saved views table.
     */
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views/components', 'data-table');

        // The two Lucide icons the table uses that Flux does not ship with.
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/flux', 'flux');

        Blade::component('data-table::index', 'data-table');
        Blade::component('data-table::table', 'data-table.table');
        Blade::component('data-table::skeleton', 'data-table.skeleton');
        Blade::component('data-table::toolbar', 'data-table.toolbar');
        Blade::component('data-table::dialogs', 'data-table.dialogs');

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        // Published translations are loaded after the package's own, so they win. The app's own lang files win over both.
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');
        $this->loadJsonTranslationsFrom($this->app->langPath('vendor/data-table'));

        $this->publishes([
            __DIR__.'/../resources/views/components' => resource_path('views/vendor/data-table'),
        ], 'data-table-views');

        $this->publishes([
            __DIR__.'/../config/data-table.php' => config_path('data-table.php'),
        ], 'data-table-config');

        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/data-table'),
        ], 'data-table-lang');
    }
}
