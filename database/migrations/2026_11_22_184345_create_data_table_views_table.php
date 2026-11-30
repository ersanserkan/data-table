<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // An app that ran this migration from the package itself, before it was published, already has the table.
        if (Schema::hasTable(config('data-table.views.table', 'data_table_views'))) {
            return;
        }

        Schema::create(config('data-table.views.table', 'data_table_views'), function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('table');
            $table->string('name');
            $table->json('state');
            // A row with a preset key customises one of the table's built-in views for the user:
            // it can rename it, change what it shows, or hide it.
            $table->string('preset')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'table', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('data-table.views.table', 'data_table_views'));
    }
};
