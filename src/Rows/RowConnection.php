<?php

namespace ErsanSerkan\DataTable\Rows;

use Collator;
use Illuminate\Database\SQLiteConnection;
use LogicException;
use PDO;
use Pdo\Sqlite;

/**
 * An SQLite database in memory that holds the rows of one table for the length of a request.
 * SQLite only knows the case and order of plain ASCII letters, so the comparisons are replaced
 * by ones that know the letters of every language and the order of the app's locale.
 */
final class RowConnection extends SQLiteConnection
{
    public const string TEXT = 'data_table_text';

    public const string NUMBER = 'data_table_number';

    public static function open(): self
    {
        if (! extension_loaded('pdo_sqlite')) {
            throw new LogicException('A table of given rows needs the pdo_sqlite PHP extension.');
        }

        $pdo = self::createPdo();
        $like = self::like(...);
        $date = self::formatDate(...);
        $collator = class_exists(Collator::class) ? new Collator(app()->getLocale()) : null;
        $compareText = static fn (string $a, string $b): int => self::compareText($a, $b, $collator);
        $compareNumbers = self::compareNumbers(...);

        // PHP 8.4 moved these to a class of their own, and 8.5 deprecated the old names.
        if ($pdo instanceof Sqlite) {
            $pdo->createFunction('like', $like, 2);
            $pdo->createFunction('like', $like, 3);
            $pdo->createFunction('strftime', $date, 2);
            $pdo->createCollation(self::TEXT, $compareText);
            $pdo->createCollation(self::NUMBER, $compareNumbers);
        } else {
            $pdo->sqliteCreateFunction('like', $like, 2);
            $pdo->sqliteCreateFunction('like', $like, 3);
            $pdo->sqliteCreateFunction('strftime', $date, 2);
            $pdo->sqliteCreateCollation(self::TEXT, $compareText);
            $pdo->sqliteCreateCollation(self::NUMBER, $compareNumbers);
        }

        return new self($pdo, ':memory:', '', ['driver' => 'sqlite', 'name' => 'data-table-rows']);
    }

    /**
     * Refuse to write, which would look like it worked and be gone with the request.
     *
     * @param  string  $query
     * @param  array<array-key, mixed>  $bindings
     */
    public function statement($query, $bindings = []): never
    {
        $this->refuse();
    }

    /**
     * @param  string  $query
     * @param  array<array-key, mixed>  $bindings
     */
    public function affectingStatement($query, $bindings = []): never
    {
        $this->refuse();
    }

    private function refuse(): never
    {
        throw new LogicException('The records of this table are given rows, not database records, so a change to them would be lost. Write the change to where the rows come from; the table reads them again after an action or an edit.');
    }

    private static function createPdo(): PDO
    {
        return class_exists(Sqlite::class) ? new Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
    }

    /**
     * Match text with a LIKE pattern, ignoring case. A backslash makes a wildcard literal.
     */
    private static function like(?string $pattern, string|int|float|null $value, ?string $escape = '\\'): ?bool
    {
        /** @var array<string, string> $expressions */
        static $expressions = [];

        if ($pattern === null || $value === null) {
            return null;
        }

        if (! isset($expressions[$pattern])) {
            $expression = '';
            $isEscaped = false;

            foreach (mb_str_split(self::fold($pattern)) as $character) {
                if (! $isEscaped && $character === $escape) {
                    $isEscaped = true;

                    continue;
                }

                $expression .= match (true) {
                    ! $isEscaped && $character === '%' => '.*',
                    ! $isEscaped && $character === '_' => '.',
                    default => preg_quote($character, '/'),
                };

                $isEscaped = false;
            }

            // Only the last few patterns are kept, for a worker that lives longer than a request.
            $expressions = [...array_slice($expressions, -20, preserve_keys: true), $pattern => '/^'.$expression.'$/Dsu'];
        }

        return preg_match($expressions[$pattern], self::fold((string) $value)) === 1;
    }

    /**
     * Write text in lower case. The dotted and the dotless i of Turkish count as one letter, so that
     * "istanbul", "İstanbul" and "ISTANBUL" find each other whatever the locale is.
     */
    private static function fold(string $text): string
    {
        return mb_strtolower(strtr($text, ['İ' => 'i', 'I' => 'i', 'ı' => 'i']));
    }

    /**
     * Format a date for a date filter, on the day the table shows it on.
     */
    private static function formatDate(string $format, string|int|float|null $value): ?string
    {
        return Row::toDate($value)?->format(strtr($format, ['%Y' => 'Y', '%m' => 'm', '%d' => 'd', '%H' => 'H', '%M' => 'i', '%S' => 's']));
    }

    /**
     * Put text in the order of the app's locale. Only the very same text is equal.
     */
    private static function compareText(string $a, string $b, ?Collator $collator): int
    {
        $order = $collator ? (int) $collator->compare($a, $b) : self::fold($a) <=> self::fold($b);

        return $order ?: strcmp($a, $b);
    }

    /**
     * Put numbers that are written as text in the order of their value, after what is not a number.
     */
    private static function compareNumbers(string $a, string $b): int
    {
        return match (true) {
            is_numeric($a) && is_numeric($b) => ($a + 0 <=> $b + 0) ?: (max(strlen($a), strlen($b)) > 15 ? strcmp($a, $b) : 0),
            is_numeric($a) => 1,
            is_numeric($b) => -1,
            default => strcmp($a, $b),
        };
    }
}
