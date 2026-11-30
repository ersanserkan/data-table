<?php

namespace ErsanSerkan\DataTable;

use ErsanSerkan\DataTable\Console\InstallCommand;
use ErsanSerkan\DataTable\Http\ScriptController;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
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

        // The table's script is served by the package and added to the page by the table itself.
        Route::get('data-table/data-table.js', ScriptController::class)->name('data-table.script');

        if ($this->app->runningInConsole()) {
            $this->publishesMigrations($this->unpublishedMigrations(), 'data-table-migrations');
            $this->commands([InstallCommand::class]);
        }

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

    /**
     * Get the package's migrations the app does not have yet, each with the path it is published
     * to. Laravel dates a published migration with the moment of publishing, so it runs after the
     * migrations the app already has. One that was published before is known by its name without
     * the date, and left out, so publishing again after an update only brings the new ones.
     *
     * @return array<string, string>
     */
    protected function unpublishedMigrations(): array
    {
        $migrations = [];

        foreach (glob(__DIR__.'/../database/migrations/*.php') ?: [] as $migration) {
            $name = (string) preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($migration));

            if ((glob($this->app->databasePath('migrations/*_'.$name)) ?: []) === []) {
                $migrations[$migration] = $this->app->databasePath('migrations/'.basename($migration));
            }
        }

        return $migrations;
    }
}
