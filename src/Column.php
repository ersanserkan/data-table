<?php

namespace ErsanSerkan\DataTable;

use BackedEnum;
use Closure;
use DateTimeInterface;
use ErsanSerkan\DataTable\Rows\Row;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;

final class Column
{
    use HasVisibility;

    public string $label;

    public string $align = 'start';

    public ?string $description = null;

    public ?string $sortKey = null;

    public bool $isVisibleByDefault = true;

    public bool $isMuted = false;

    public bool $isBoolean = false;

    public bool $isExported = true;

    public bool $isEditable = false;

    /** Whether an editable cell shows its field at all times, instead of after a click. */
    public bool $isEditFieldAlwaysVisible = false;

    /** Whether saving a cell says so in a toast, which also offers to undo it. */
    public bool $showsEditToast = true;

    /** @var array<string, string>|null The choices offered while editing, keyed by value. */
    public ?array $editOptions = null;

    /** @var list<mixed> */
    private array $editRules = [];

    /** @var (Closure(Model, mixed): mixed)|null */
    private ?Closure $editUsing = null;

    /** @var (Closure(Model): bool)|null */
    private ?Closure $editableWhen = null;

    /** The width in pixels until the user drags the column, or null to fit the content. */
    public ?int $width = null;

    public int $minWidth = 60;

    /** @var 'sum'|'avg'|'min'|'max'|'count'|null */
    public ?string $summary = null;

    public bool $isExportOnly = false;

    private bool $exportsRawValue = false;

    public bool $opensInNewTab = false;

    public ?string $view = null;

    public bool $isCopyable = false;

    /** @var (Closure(Model): mixed)|null */
    private ?Closure $copyUsing = null;

    private ?Closure $formatUsing = null;

    private ?Closure $badgeColorUsing = null;

    private ?Closure $imageUsing = null;

    private ?Closure $colorUsing = null;

    private ?Closure $iconUsing = null;

    private ?Closure $urlUsing = null;

    private function __construct(public readonly string $key)
    {
        $this->label = Table::defaultLabel($key);
    }

    /**
     * Create a column that shows the attribute with the given key.
     */
    public static function make(string $key): self
    {
        return new self($key);
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Explain the column in a tooltip on its heading.
     */
    public function description(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Align the column to the end, as is usual for numbers.
     */
    public function alignEnd(): self
    {
        $this->align = 'end';

        return $this;
    }

    /**
     * Start the column at a width in pixels. Text that does not fit is cut off with an ellipsis.
     */
    public function width(int $pixels): self
    {
        $this->width = max($pixels, $this->minWidth);

        return $this;
    }

    /**
     * Set the narrowest the user can drag the column to, in pixels.
     */
    public function minWidth(int $pixels): self
    {
        $this->minWidth = max($pixels, 24);

        return $this;
    }

    /**
     * Let the header sort the table using the sort with the given key.
     */
    public function sortable(?string $sortKey = null): self
    {
        $this->sortKey = $sortKey ?? $this->key;

        return $this;
    }

    /**
     * Hide the column until the user turns it on.
     */
    public function hiddenByDefault(): self
    {
        $this->isVisibleByDefault = false;

        return $this;
    }

    /**
     * Render the value in a subdued colour.
     */
    public function muted(): self
    {
        $this->isMuted = true;

        return $this;
    }

    /**
     * Compute the displayed text from the record.
     *
     * @param  Closure(Model): (string|int|float|null)  $callback
     */
    public function format(Closure $callback): self
    {
        $this->formatUsing = $callback;

        return $this;
    }

    /**
     * Format the attribute as a date. Without a format of your own, the configured date format is used,
     * and without that the app's locale decides: "Nov 3, 2026" in English, "3 Kas 2026" in Turkish.
     */
    public function date(?string $format = null): self
    {
        return $this->format(function (Model $record) use ($format): ?string {
            $value = $record->getAttribute($this->key);

            // Given rows often hold their dates as text, e.g. those of a JSON API.
            if ($record instanceof Row) {
                $value = Row::toDate($value);
            }

            return $value instanceof DateTimeInterface ? self::formatDate($value, $format) : null;
        });
    }

    /**
     * Write a date the way the table shows dates: in the given format, else the configured one, else
     * the short date of the app's locale. Month and day names are translated.
     */
    public static function formatDate(DateTimeInterface $date, ?string $format = null): string
    {
        $format ??= config('data-table.date_format');
        $date = Carbon::instance($date);

        return is_string($format) && $format !== '' ? $date->translatedFormat($format) : $date->isoFormat('ll');
    }

    /**
     * Format the attribute as a number in the app's locale, aligned to the end.
     */
    public function number(int $decimals = 0): self
    {
        $this->exportsRawValue = true;

        return $this->alignEnd()->format(function (Model $record) use ($decimals): ?string {
            $value = $record->getAttribute($this->key);

            return is_numeric($value) ? $this->text(Number::format((float) $value, $decimals, locale: app()->getLocale())) : null;
        });
    }

    /**
     * Format the attribute as an amount of money in the app's locale, aligned to the end.
     * Without a currency of your own, the configured one is used.
     */
    public function money(?string $currency = null): self
    {
        $configured = config('data-table.currency');
        $currency ??= is_string($configured) && $configured !== '' ? $configured : 'USD';

        $this->exportsRawValue = true;

        return $this->alignEnd()->format(function (Model $record) use ($currency): ?string {
            $value = $record->getAttribute($this->key);

            return is_numeric($value) ? $this->text(Number::currency((float) $value, $currency, app()->getLocale())) : null;
        });
    }

    /**
     * Render the attribute as a check mark when it is true and a dash when it is false.
     */
    public function boolean(): self
    {
        $this->isBoolean = true;

        return $this;
    }

    /**
     * Link the value to a page of the record.
     *
     * @param  Closure(Model): ?string  $url
     */
    public function url(Closure $url): self
    {
        $this->urlUsing = $url;

        return $this;
    }

    /**
     * Open the column's link in a new tab.
     */
    public function openInNewTab(): self
    {
        $this->opensInNewTab = true;

        return $this;
    }

    /**
     * Show the sum, average, lowest, highest or count of the column over every result, below the table.
     * The column must be a real database column.
     *
     * @param  'sum'|'avg'|'min'|'max'|'count'  $function
     */
    public function summarize(string $function): self
    {
        $this->summary = $function;

        return $this;
    }

    /**
     * Let the user change the value in place by clicking the cell. The column must be a real database column.
     * Give options, keyed by value, to pick from a list instead of typing.
     *
     * @param  list<mixed>  $rules  Validation rules for the new value.
     * @param  array<string, string>|null  $options
     * @param  (Closure(Model, mixed): mixed)|null  $using  Saves the value itself instead of updating the attribute.
     * @param  (Closure(Model): bool)|null  $when  Limits editing to the records it accepts.
     * @param  bool  $alwaysVisible  Shows the field in every cell that can be edited, without a click.
     * @param  bool  $toast  Says that a cell was saved in a toast, which also offers to undo it.
     */
    public function editable(
        array $rules = [],
        ?array $options = null,
        ?Closure $using = null,
        ?Closure $when = null,
        bool $alwaysVisible = false,
        bool $toast = true,
    ): self {
        $this->isEditable = true;
        $this->editRules = $rules;
        $this->editOptions = $options;
        $this->editUsing = $using;
        $this->editableWhen = $when;
        $this->isEditFieldAlwaysVisible = $alwaysVisible;
        $this->showsEditToast = $toast;

        return $this;
    }

    public function isEditableFor(Model $record): bool
    {
        return $this->isEditable && ($this->editableWhen === null || ($this->editableWhen)($record));
    }

    /**
     * Get the validation rules for an edited value. A value picked from options must be one of them.
     *
     * @return list<mixed>
     */
    public function editRules(): array
    {
        return $this->editOptions === null
            ? $this->editRules
            : [...$this->editRules, Rule::in(array_map(strval(...), array_keys($this->editOptions)))];
    }

    /**
     * Determine whether the edited value is typed as a number.
     */
    public function editsNumber(): bool
    {
        return array_intersect(['integer', 'numeric', 'decimal'], array_filter($this->editRules, is_string(...))) !== [];
    }

    /**
     * Get the stored value of the attribute as text, the starting point of an edit.
     */
    public function editValue(Model $record): string
    {
        $value = $record->getAttribute($this->key);

        return match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    /**
     * Whether an edited value is saved by the callback of `editable(using:)`.
     */
    public function savesWithCallback(): bool
    {
        return $this->editUsing !== null;
    }

    /**
     * Save an edited value on the record.
     */
    public function save(Model $record, mixed $value): void
    {
        $this->editUsing ? ($this->editUsing)($record, $value) : $record->update([$this->key => $value]);
    }

    /**
     * Leave the column out of exported files.
     */
    public function withoutExport(): self
    {
        $this->isExported = false;

        return $this;
    }

    /**
     * Keep the column out of the table and only write it to exported files.
     */
    public function exportOnly(): self
    {
        $this->isExportOnly = true;

        return $this;
    }

    /**
     * Render the value as a badge whose colour comes from the record:
     * zinc, lime, green, sky, amber, red or violet.
     *
     * @param  Closure(Model): string  $color
     */
    public function badge(Closure $color): self
    {
        $this->badgeColorUsing = $color;

        return $this;
    }

    /**
     * Colour the value by the record: zinc, lime, green, sky, amber, red or violet. Null, or any
     * other name, leaves the value as it is.
     *
     * @param  Closure(Model): ?string  $color
     */
    public function color(Closure $color): self
    {
        $this->colorUsing = $color;

        return $this;
    }

    /**
     * Show a small Flux icon before the value, chosen by the record. Null shows none.
     *
     * @param  Closure(Model): ?string  $icon
     */
    public function icon(Closure $icon): self
    {
        $this->iconUsing = $icon;

        return $this;
    }

    /**
     * Render the cell with a Blade view that receives `$record` and `$column`.
     */
    public function view(string $view): self
    {
        $this->view = $view;

        return $this;
    }

    /**
     * Put a button beside the value that copies it to the clipboard: the shown text, or what the
     * callback returns for the record, e.g. the full value of a shortened one. A cell without a
     * value has no button, and neither has one with a view of its own or one that can be edited.
     *
     * @param  (Closure(Model): mixed)|null  $value
     */
    public function copyable(?Closure $value = null): self
    {
        $this->isCopyable = true;
        $this->copyUsing = $value;

        return $this;
    }

    /**
     * Get the text the copy button of a record's cell writes to the clipboard.
     */
    public function copyValue(Model $record): string
    {
        if ($this->copyUsing === null) {
            return $this->value($record);
        }

        $value = ($this->copyUsing)($record);

        return match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    /**
     * Show a thumbnail before the value. Only used by the primary column.
     *
     * @param  Closure(Model): ?string  $url
     */
    public function image(Closure $url): self
    {
        $this->imageUsing = $url;

        return $this;
    }

    public function isBadge(): bool
    {
        return $this->badgeColorUsing !== null;
    }

    public function hasImage(): bool
    {
        return $this->imageUsing !== null;
    }

    /**
     * Get the text shown for a record.
     */
    public function value(Model $record): string
    {
        $value = $this->formatUsing
            ? ($this->formatUsing)($record)
            : $record->getAttribute($this->key);

        return match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    /**
     * Get the value written to an exported file: the shown text, except that numbers
     * and money stay plain numbers so a spreadsheet can calculate with them.
     */
    public function exportValue(Model $record): string
    {
        if ($this->isBoolean) {
            return match ($this->booleanValue($record)) {
                true => __('Yes'),
                false => __('No'),
                null => '',
            };
        }

        $value = $this->exportsRawValue ? $record->getAttribute($this->key) : null;

        return is_scalar($value) ? (string) $value : $this->value($record);
    }

    /**
     * Get the short name of the column's summary, e.g. "Avg".
     */
    public function summaryLabel(): string
    {
        return match ($this->summary) {
            'sum' => __('Sum'),
            'avg' => __('Avg'),
            'min' => __('Min'),
            'max' => __('Max'),
            'count' => __('Count'),
            default => '',
        };
    }

    /**
     * Write a summary the way the column writes its values. A count is always a plain number.
     */
    public function formatSummary(Model $model, int|float|string|null $value): string
    {
        if ($value === null) {
            return '';
        }

        if ($this->summary === 'count') {
            return $this->text(Number::format((float) $value, locale: app()->getLocale())) ?? '';
        }

        return $this->value($model->newInstance()->setRawAttributes([$this->key => $value]));
    }

    public function colorFor(Model $record): ?string
    {
        return $this->colorUsing ? ($this->colorUsing)($record) : null;
    }

    public function iconFor(Model $record): ?string
    {
        return $this->iconUsing ? ($this->iconUsing)($record) : null;
    }

    public function badgeColor(Model $record): string
    {
        return $this->badgeColorUsing ? ($this->badgeColorUsing)($record) : 'zinc';
    }

    /**
     * Get the state of a boolean column for a record, or null when the attribute is empty.
     */
    public function booleanValue(Model $record): ?bool
    {
        $value = $this->formatUsing
            ? ($this->formatUsing)($record)
            : $record->getAttribute($this->key);

        return $value === null || $value === '' ? null : (bool) $value;
    }

    public function urlFor(Model $record): ?string
    {
        return $this->urlUsing ? ($this->urlUsing)($record) : null;
    }

    public function imageUrl(Model $record): ?string
    {
        return $this->imageUsing ? ($this->imageUsing)($record) : null;
    }

    /**
     * Keep formatted text, including "0", and turn a failed format into null.
     */
    private function text(string|false $formatted): ?string
    {
        return $formatted === false ? null : $formatted;
    }
}
