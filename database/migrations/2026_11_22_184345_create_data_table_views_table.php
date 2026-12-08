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
            // The view a user's table opens with, and where the user dragged each view to.
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('position')->nullable();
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
