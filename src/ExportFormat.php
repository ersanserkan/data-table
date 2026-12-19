<?php

namespace ErsanSerkan\DataTable;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A file the user can download the table's records as, passed to `exportable(formats: [...])`.
 */
final class ExportFormat
{
    use HasVisibility;

    public ?string $label;

    /**
     * @param  (Closure(Builder<covariant Model>, list<Column>, string): Response)|null  $using
     */
    private function __construct(public readonly string $key, private readonly ?Closure $using)
    {
        $this->label = Str::upper($key);
    }

    /**
     * The package's own CSV file.
     */
    public static function csv(): self
    {
        return new self('csv', null);
    }

    /**
     * Create a format whose callback builds the download, e.g. an Excel file. It gets the query of the
     * exported records in the table's order, the exported columns and the file name without an extension,
     * and returns the response to download: a StreamedResponse or a BinaryFileResponse, which are what
     * Livewire downloads. The label is the key in capitals until `label()` sets another.
     *
     * @param  Closure(Builder<covariant Model>, list<Column>, string): Response  $using
     */
    public static function make(string $key, Closure $using): self
    {
        if ($key === 'csv') {
            throw new InvalidArgumentException('The key "csv" belongs to ExportFormat::csv(): give the format another key.');
        }

        return new self($key, $using);
    }

    /**
     * The format of `exportable(using:)`, which names no format.
     *
     * @internal
     *
     * @param  Closure(Builder<covariant Model>, list<Column>, string): Response  $using
     */
    public static function unnamed(Closure $using): self
    {
        $format = new self('file', $using);
        $format->label = null;

        return $format;
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Whether this is the package's own CSV file, which the table streams itself.
     */
    public function isCsv(): bool
    {
        return $this->using === null;
    }

    /**
     * Build the download with the format's callback.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<Column>  $columns
     */
    public function download(Builder $query, array $columns, string $fileName): Response
    {
        if ($this->using === null) {
            throw new LogicException('The CSV format is streamed by the table, not by a callback.');
        }

        return ($this->using)($query, $columns, $fileName);
    }
}
