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
        // An app that ran this migration from the package itself, before it was published, already has the columns.
        if (Schema::hasColumn(config('data-table.views.table', 'data_table_views'), 'is_default')) {
            return;
        }

        Schema::table(config('data-table.views.table', 'data_table_views'), function (Blueprint $table) {
            // The view a user's table opens with, and where the user dragged each view to.
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('position')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table(config('data-table.views.table', 'data_table_views'), function (Blueprint $table) {
            $table->dropColumn(['is_default', 'position']);
        });
    }
};
