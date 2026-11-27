<?php

namespace ErsanSerkan\DataTable\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A view of a data table saved by a user, or a user's changes to one of its built-in views.
 *
 * @property int $id
 * @property int $user_id
 * @property string $table
 * @property string $name
 * @property array<string, mixed> $state
 * @property string|null $preset
 * @property bool $is_hidden
 * @property bool $is_default
 * @property int|null $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'table', 'name', 'state', 'preset', 'is_hidden', 'is_default', 'position'])]
class DataTableView extends Model
{
    /**
     * Get the table that holds the saved views, which the app can rename in its configuration.
     */
    public function getTable(): string
    {
        $table = config('data-table.views.table');

        return is_string($table) && $table !== '' ? $table : 'data_table_views';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => 'array',
            'is_hidden' => 'boolean',
            'is_default' => 'boolean',
            'position' => 'integer',
        ];
    }

    /**
     * Get the user that saved the view.
     *
     * @return BelongsTo<Model, $this>
     */
    public function user(): BelongsTo
    {
        /** @var class-string<Model> $model */
        $model = config('auth.providers.users.model');

        return $this->belongsTo($model);
    }
}
