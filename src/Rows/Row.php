<?php

namespace ErsanSerkan\DataTable\Rows;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;
use Throwable;

/**
 * One of the rows given to a table instead of a query. It reads like any other record, as
 * `$record->name` or `$record['name']`, but it cannot be saved: the row belongs to its own source.
 */
final class Row extends Model
{
    public $timestamps = false;

    protected $table = 'rows';

    /** @var list<string> */
    protected $guarded = [];

    private ?RowConnection $rows = null;

    /**
     * Create the record that every row of a source is made from.
     *
     * @param  'int'|'string'  $keyType
     * @param  array<string, string>  $casts
     */
    public static function prototype(RowConnection $rows, string $keyName, string $keyType, array $casts): self
    {
        $row = (new self)->mergeCasts($casts);
        $row->rows = $rows;
        $row->primaryKey = $keyName;
        $row->keyType = $keyType;
        $row->incrementing = $keyType === 'int';

        return $row;
    }

    public function getConnection(): RowConnection
    {
        return $this->rows ?? throw new LogicException('A row only exists as part of the table it was given to.');
    }

    /**
     * Pass the source on, which Eloquent does not know of.
     *
     * @param  array<string, mixed>  $attributes
     * @param  bool  $exists
     */
    public function newInstance($attributes = [], $exists = false): static
    {
        $row = parent::newInstance($attributes, $exists);
        $row->rows = $this->rows;
        $row->primaryKey = $this->primaryKey;
        $row->keyType = $this->keyType;
        $row->incrementing = $this->incrementing;

        return $row;
    }

    /**
     * Read a value as a date in the app's timezone: a date object, a timestamp, or text such as
     * the dates of a JSON API. Null when it is none of these.
     */
    public static function toDate(mixed $value): ?CarbonInterface
    {
        if ($value === null || $value === '' || is_bool($value)) {
            return null;
        }

        try {
            $date = match (true) {
                $value instanceof DateTimeInterface => Carbon::instance($value),
                is_int($value) => Carbon::createFromTimestamp($value),
                is_string($value) => Carbon::parse($value),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }

        return $date?->setTimezone(date_default_timezone_get());
    }
}
