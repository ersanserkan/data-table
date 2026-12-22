<?php

namespace ErsanSerkan\DataTable\Rows;

use BackedEnum;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use PDO;
use Stringable;
use Traversable;
use UnitEnum;

/**
 * The rows given to a table instead of a query. They are put in a database in memory the first
 * time they are asked for, so that everything the table does with a query works on them too.
 */
final class RowSource
{
    /** @var Builder<Row>|null */
    private ?Builder $query = null;

    /**
     * @param  iterable<mixed>|(Closure(): mixed)  $rows
     */
    public function __construct(private readonly iterable|Closure $rows, public readonly string $recordKey) {}

    /**
     * Get a query for the rows. The given columns exist even when no row has them, as null.
     *
     * @param  list<string>  $columns
     * @return Builder<Row>
     */
    public function query(array $columns): Builder
    {
        return ($this->query ??= $this->load($columns))->clone();
    }

    /**
     * @param  list<string>  $columns
     * @return Builder<Row>
     */
    private function load(array $columns): Builder
    {
        $rows = $this->rows();
        $values = [$this->recordKey => []];

        foreach ($rows as $row) {
            $values += array_fill_keys(array_keys($row), []);
        }

        foreach (array_keys($values) as $name) {
            $values[$name] = array_map(fn (array $row): mixed => $row[$name] ?? null, $rows);
        }

        // The database does not tell "Name" from "name", and would refuse the second one.
        $known = array_change_key_case($values);

        foreach ($columns as $column) {
            if (! array_key_exists(strtolower($column), $known)) {
                $values[$column] = $known[strtolower($column)] = [];
            }
        }

        $definitions = [];
        $casts = [];

        foreach ($values as $name => $columnValues) {
            $name = (string) $name;

            [$values[$name], $definitions[$name], $cast] = $this->describe($columnValues);

            if ($cast !== null && $name !== $this->recordKey) {
                $casts[$name] = $cast;
            }
        }

        $this->checkKeys($values[$this->recordKey]);

        $connection = RowConnection::open();

        $this->insert($connection->getPdo(), $values, $definitions, count($rows));

        $keyType = $definitions[$this->recordKey] === 'integer' ? 'int' : 'string';

        return Row::prototype($connection, $this->recordKey, $keyType, $casts)->newQuery();
    }

    /**
     * Read the rows, each as an array keyed by column.
     *
     * @return list<array<array-key, mixed>>
     */
    private function rows(): array
    {
        $rows = $this->rows instanceof Closure ? ($this->rows)() : $this->rows;

        if (! is_iterable($rows)) {
            throw new LogicException('The callback that gives a table its rows must return an array or a collection, not '.get_debug_type($rows).'.');
        }

        $read = [];

        foreach ($rows as $row) {
            $read[] = match (true) {
                is_array($row) => $row,
                // Keeps the dates and enums of the model, which toArray() turns into text.
                $row instanceof Model => [
                    ...array_combine(array_keys($row->getAttributes()), array_map($row->getAttribute(...), array_keys($row->getAttributes()))),
                    ...$row->relationsToArray(),
                ],
                $row instanceof Arrayable => $row->toArray(),
                $row instanceof Traversable => iterator_to_array($row),
                is_object($row) => get_object_vars($row),
                default => throw new LogicException('Each row of a table must be an array or an object, not '.get_debug_type($row).'.'),
            };
        }

        return $read;
    }

    /**
     * Decide how the values of a column are stored, and how a record gives them back.
     *
     * @param  array<int, mixed>  $values
     * @return array{array<int, string|int|null>, string, string|null} The stored values, the type of the column and its cast.
     */
    private function describe(array $values): array
    {
        $filled = array_filter($values, fn (mixed $value): bool => $value !== null);
        $all = fn (Closure $test): bool => $filled !== [] && $this->every($filled, $test);
        $first = $filled === [] ? null : reset($filled);

        return match (true) {
            $all(is_bool(...)) => [$this->store($values, intval(...)), 'integer', 'boolean'],
            $all(is_int(...)) => [$this->store($values, intval(...)), 'integer', null],
            $all(fn (mixed $value): bool => is_int($value) || is_float($value)) => [$this->store($values, $this->text(...)), 'real', null],
            $all(fn (mixed $value): bool => $value instanceof DateTimeInterface) => [
                $this->store($values, $this->text(...)),
                'text',
                $first instanceof DateTimeImmutable ? 'immutable_datetime' : 'datetime',
            ],
            $all(fn (mixed $value): bool => $value instanceof UnitEnum && $value::class === $first::class) => [
                $this->store($values, $this->text(...)),
                $first instanceof BackedEnum && is_int($first->value) ? 'integer' : 'text collate '.RowConnection::TEXT,
                $first::class,
            ],
            $all(fn (mixed $value): bool => ! $this->isList($value)) => [
                $this->store($values, $this->text(...)),
                'text collate '.($this->areNumbers($filled) ? RowConnection::NUMBER : RowConnection::TEXT),
                null,
            ],
            $filled === [] => [$values, 'text collate '.RowConnection::TEXT, null],
            default => [
                $this->store($values, fn (mixed $value): string => json_encode($value instanceof Arrayable ? $value->toArray() : $value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
                'text',
                'array',
            ],
        };
    }

    /**
     * @param  array<int, mixed>  $values
     * @param  Closure(mixed): (string|int)  $write
     * @return array<int, string|int|null>
     */
    private function store(array $values, Closure $write): array
    {
        return array_map(fn (mixed $value): string|int|null => $value === null ? null : $write($value), $values);
    }

    /**
     * Whether a value holds other values, and is stored as JSON.
     */
    private function isList(mixed $value): bool
    {
        return is_array($value)
            || (is_object($value) && ! $value instanceof UnitEnum && ! $value instanceof DateTimeInterface && ! $value instanceof Stringable)
            || $value instanceof Arrayable;
    }

    /**
     * Whether every value is a number, some of them written as text the way databases and CSV files
     * give them. A code with leading zeros is not a number, and neither is an empty text.
     *
     * @param  array<int, mixed>  $values
     */
    private function areNumbers(array $values): bool
    {
        $values = array_filter($values, fn (mixed $value): bool => $value !== '');

        return $values !== [] && $this->every(
            $values,
            fn (mixed $value): bool => is_int($value) || is_float($value) || (is_string($value) && preg_match('/^-?(0|[1-9]\d*)(\.\d+)?$/D', $value) === 1),
        );
    }

    /**
     * @param  array<int, mixed>  $values
     * @param  Closure(mixed): bool  $test
     */
    private function every(array $values, Closure $test): bool
    {
        foreach ($values as $value) {
            if (! $test($value)) {
                return false;
            }
        }

        return true;
    }

    private function text(mixed $value): string
    {
        return match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof DateTimeInterface => (string) Row::toDate($value)?->format('Y-m-d H:i:s'),
            // Casting a float to text would cut off its last digits.
            is_float($value) => var_export($value, true),
            is_bool($value) => $value ? '1' : '0',
            default => (string) $value,
        };
    }

    /**
     * Selections and actions find a row by its key, so every row needs one of its own.
     *
     * @param  array<int, string|int|null>  $keys
     */
    private function checkKeys(array $keys): void
    {
        $seen = [];

        foreach ($keys as $key) {
            if ($key === null || $key === '') {
                throw new LogicException("Every row of a table needs a key, and a row has no \"{$this->recordKey}\". Name the column that identifies a row: Table::make(..., recordKey: 'code').");
            }

            if (isset($seen[$key])) {
                throw new LogicException("Every row of a table needs a key of its own, and more than one row has \"{$key}\" as its \"{$this->recordKey}\".");
            }

            $seen[$key] = true;
        }
    }

    /**
     * @param  array<array-key, array<int, string|int|null>>  $values  The values of each column.
     * @param  array<array-key, string>  $definitions
     */
    private function insert(PDO $pdo, array $values, array $definitions, int $count): void
    {
        $quote = fn (string|int $name): string => '"'.str_replace('"', '""', (string) $name).'"';

        $pdo->exec('create table "rows" ('.implode(', ', array_map(
            fn (string|int $name, string $definition): string => $quote($name).' '.$definition,
            array_keys($definitions),
            $definitions,
        )).')');
        $pdo->exec('create unique index "rows_key" on "rows" ('.$quote($this->recordKey).')');

        $statement = $pdo->prepare('insert into "rows" values ('.implode(', ', array_fill(0, count($definitions), '?')).')');
        $columns = array_values($values);

        $pdo->beginTransaction();

        for ($row = 0; $row < $count; $row++) {
            foreach ($columns as $index => $column) {
                $value = $column[$row] ?? null;

                $statement->bindValue($index + 1, $value, match (true) {
                    $value === null => PDO::PARAM_NULL,
                    is_int($value) => PDO::PARAM_INT,
                    default => PDO::PARAM_STR,
                });
            }

            $statement->execute();
        }

        $pdo->commit();
    }
}
