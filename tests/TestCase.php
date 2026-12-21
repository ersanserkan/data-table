<?php

namespace ErsanSerkan\DataTable\Tests;

use ErsanSerkan\DataTable\DataTableServiceProvider;
use Flux\FluxServiceProvider;
use FluxPro\FluxProServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\Attributes\WithMigration;
use Orchestra\Testbench\TestCase as Orchestra;

#[WithMigration]
abstract class TestCase extends Orchestra
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        // In the order an app discovers them: Flux compiles its tags before Livewire looks at them.
        return [
            FluxServiceProvider::class,
            FluxProServiceProvider::class,
            LivewireServiceProvider::class,
            DataTableServiceProvider::class,
        ];
    }

    /**
     * Create the tables of the package and of the records the test tables list.
     */
    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->timestamps();
        });
    }
}
