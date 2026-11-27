# Data Table

A data table for Livewire and Flux. You describe a table in PHP — its query, columns, filters and actions — and `<x-data-table />` renders it with search, filters, sorting, grouping, column management, inline editing, row and bulk actions, CSV export and saved views.

```php
protected function table(): Table
{
    return Table::make('products', Product::query())
        ->searchable(['title'])
        ->primaryColumn(Column::make('title')->sortable())
        ->columns([
            Column::make('status'),
            Column::make('price')->money('USD'),
        ])
        ->filters([Filter::make('status')])
        ->sorts([Sort::make('title')]);
}
```

## Requirements

- PHP 8.3+
- Laravel 12 or 13
- Livewire 4.1+
- Flux 2.13+ and Flux Pro 2.22+
- Tailwind CSS 4
- The `intl` PHP extension, for `money()` and `number()` columns

Saved views belong to the signed-in user, so the table expects an authenticated user.

## Installation

The package is installed from its Git repository. Add the repository to your app's `composer.json`, then require the package:

```json
"repositories": [
    { "type": "vcs", "url": "git@github.com:ersanserkan/data-table.git" }
]
```

```bash
composer require ersanserkan/data-table
```

Create the table that holds saved views:

```bash
php artisan migrate
```

Import the package's stylesheet in your Tailwind stylesheet, after `@import 'tailwindcss'`. It lets Tailwind see the classes the package's views use:

```css
@import '../../vendor/ersanserkan/data-table/resources/css/data-table.css';
```

Import the package's Alpine components in your JavaScript entry point:

```js
import '../../vendor/ersanserkan/data-table/resources/js/data-table.js';
```

Rebuild your assets. Messages from actions are shown as Flux toasts, so your layout needs `<flux:toast />`.

## Quick start

Add the `WithDataTable` trait to a Livewire component, describe the table in `table()`, and render `<x-data-table />`:

```php
<?php

use App\Models\Product;
use ErsanSerkan\DataTable\Column;
use ErsanSerkan\DataTable\Filter;
use ErsanSerkan\DataTable\Sort;
use ErsanSerkan\DataTable\Table;
use ErsanSerkan\DataTable\WithDataTable;
use Livewire\Component;

new class extends Component
{
    use WithDataTable;

    protected function table(): Table
    {
        return Table::make('products', Product::query()->with('category'))
            ->searchable(['title', 'handle'])
            ->primaryColumn(Column::make('title')->label(__('Product'))->sortable())
            ->columns([
                Column::make('status'),
                Column::make('created_at')->label(__('Created'))->sortable()->date(),
            ])
            ->filters([
                Filter::make('status')->options(['active' => 'Active', 'draft' => 'Draft']),
            ])
            ->sorts([
                Sort::make('title'),
                Sort::make('created_at')->label(__('Created'))->directions(__('Oldest first'), __('Newest first')),
            ])
            ->defaultSort('created_at', 'desc');
    }
};
?>

<div>
    <x-data-table />
</div>
```

The first argument of `Table::make()` is the table's key. Saved views are stored under it, so keep it unique and stable. You can also extend `ErsanSerkan\DataTable\DataTableComponent` instead of using the trait.

## Columns

The primary column is always visible and comes first. The others can be hidden, reordered and resized by the user.

```php
->primaryColumn(
    Column::make('title')->label(__('Product'))->sortable()->image(fn (Product $product) => $product->image_url),
)
->columns([
    Column::make('status')
        ->format(fn (Product $product) => $product->status->label())
        ->badge(fn (Product $product) => $product->status === ProductStatus::Active ? 'lime' : 'zinc'),
    Column::make('category')->format(fn (Product $product) => $product->category?->name)->muted(),
    Column::make('price')->sortable()->money('USD'),
    Column::make('stock')->sortable()->number(),
    Column::make('created_at')->label(__('Created'))->sortable()->date()->hiddenByDefault(),
])
```

| Method | What it does |
| --- | --- |
| `label(string)` | Sets the heading. Without it, the key is turned into words. |
| `format(Closure)` | Computes the shown text from the record. |
| `date(?string $format = null)` | Formats a date. Without a format, the configured `date_format` is used, and without that the short date of the app's locale. Month names are translated. |
| `number(int $decimals = 0)` | Formats a number in the app's locale, aligned to the end. |
| `money(?string $currency = null)` | Formats an amount of money in the app's locale, aligned to the end. Without a currency, the configured `currency` is used. |
| `boolean()` | Shows a check mark for true and a dash for false. |
| `badge(Closure)` | Shows the value as a badge. The closure returns `zinc`, `lime`, `green`, `sky`, `amber`, `red` or `violet`. |
| `image(Closure)` | Shows a thumbnail before the value. Primary column only. |
| `url(Closure)` | Links the value. Add `openInNewTab()` to open it in a new tab. |
| `view(string)` | Renders the cell with a Blade view that receives `$record` and `$column`. |
| `sortable(?string $sortKey = null)` | Lets the heading sort the table, using the sort with the same key. |
| `alignEnd()` | Aligns the column to the end. |
| `muted()` | Shows the value in a subdued colour. |
| `hiddenByDefault()` | Hides the column until the user turns it on. |
| `width(int)`, `minWidth(int)` | Sets the starting width and the narrowest width, in pixels. |
| `summarize(string)` | Shows `sum`, `avg`, `min`, `max` or `count` over every result, below the table. |
| `editable(...)` | Lets the user change the value in place. See [Inline editing](#inline-editing). |
| `withoutExport()`, `exportOnly()` | Leaves the column out of exports, or shows it only there. |
| `visible(Closure)` | Leaves the column out for some users. See [Authorization](#authorization). |

A sortable column needs a sort with the same key in `sorts()`.

Users resize a column by dragging the right edge of its heading, and reset it with a double click. The primary column cannot be resized.

### Inline editing

```php
Column::make('stock')->number()->editable(rules: ['required', 'integer', 'min:0']),
Column::make('status')->editable(options: ProductStatus::options()),
```

Clicking an editable cell turns it into a field. Enter or leaving the field saves, Escape gives up. With `options`, keyed by value, the field is a list to pick from. The rules are validated on the server, and a refused value keeps the field open with its message.

By default the attribute with the column's key is updated. Pass `using: fn (Product $product, mixed $value) => ...` to save the value yourself, and `when: fn (Product $product) => ...` to limit editing to some records. Only real database columns can be edited.

## Filters

```php
->filters([
    Filter::make('status')->icon('check-circle')->options(ProductStatus::options()),
    Filter::make('title')->text(),
    Filter::make('price')->number(),
    Filter::make('created_at')->label(__('Created'))->date(),
    Filter::make('category')->relation('category', 'name'),
    Filter::make('tags')->relation('tags', 'name'),
])
```

| Type | Operators | Notes |
| --- | --- | --- |
| default | is, is not | Picks one or more values. Without `options()` they are read from the column. |
| `list()` | is, is not | For a JSON list column: matches records containing any chosen value. |
| `boolean()` | is, is not | Offers "Yes" and "No". |
| `text()` | contains, does not contain, starts with, ends with, is empty, is not empty | Ignores case. Wildcards are matched literally. |
| `number()` | is greater than, is less than, is, is between | A range with equal ends becomes "is". |
| `date()` | is after, is before, is on, is between | A range of one day becomes "is on". |
| `relation($relation, $titleAttribute, ?Closure $query = null)` | is, is not | Matches through a relationship. Offers the related records in use, labelled by the attribute. |

`label()`, `icon()` and `column()` work on every type. `options()` takes an array keyed by value, or a closure returning one.

With two or more filters applied, the user can switch between **Match all** and **Match any**. The search box and the toggles always narrow the result, whichever is chosen.

## Sorting, toggles and grouping

```php
->sorts([
    Sort::make('title')->label(__('Product title')),
    Sort::make('price')->directions(__('Lowest first'), __('Highest first')),
])
->defaultSort('created_at', 'desc')
->toggles([
    Toggle::make('hide_archived', fn (Builder $query) => $query->whereNot('status', ProductStatus::Archived))
        ->label(__('Hide archived')),
])
->groups([
    Group::make('status')->title(fn (Product $product) => $product->status->label()),
    Group::make('category_id')->title(fn (Product $product) => $product->category?->name ?? __('No category')),
])
```

- A **sort** orders by the column with its key, or by `column()`.
- A **toggle** is an on/off switch that narrows the query while it is on.
- A **group** puts the records under headings, each with the number of results in it. `label()` names the group in the menu and `title()` computes a heading from one of its records. Use `defaultGroup('status')` to start grouped. Groups order by the column itself, and only real database columns can be grouped by.

Users also choose the row density — compact, default or comfortable. Set the starting one with `defaultDensity('compact')`.

## Empty state

```php
->emptyState(
    heading: __('No products yet'),
    description: __('Add your first product to get started.'),
    icon: 'tag',
    actionLabel: __('Add product'),
    actionUrl: route('products.create'),
)
```

This is shown while the table holds no records at all. A search, filter or toggle without results keeps the table's own "Nothing found" message, with a button that clears the search and filters. Only the heading is required.

## Row actions

Actions for a single record, in the menu at the end of its row:

```php
->rowActions([
    RowAction::make('duplicate')
        ->icon('document-duplicate')
        ->action(function (Product $product): string {
            $product->replicate()->save();

            return __('Product duplicated');
        }),
    RowAction::make('archive')
        ->icon('archive-box')
        ->visible(fn (Product $product) => $product->status !== ProductStatus::Archived)
        ->action(fn (Product $product) => $product->update(['status' => ProductStatus::Archived])),
    RowAction::make('delete')
        ->icon('trash')
        ->danger()
        ->separator()
        ->confirm(__('Delete product?'), __('This can\'t be undone.'))
        ->action(fn (Product $product) => $product->delete()),
])
```

A string returned by `action()` is shown as a toast. `url()` links somewhere instead of running an action, `inline()` shows the action as an icon button in the row, and `visible()` receives the record: an action that is not visible for a record cannot be run on it from the browser either.

### Opening a record

```php
->recordUrl(fn (Product $product) => route('products.show', $product))
```

`recordUrl()` links each record to a page of its own. The whole row opens that page when clicked, except on its controls: the checkbox, links, buttons, editable cells and the actions at the end. The record's title is a real link, and a middle click or a click with Ctrl or Cmd held opens the page in a new tab.

`recordAction('preview')` calls that method of your component, with the record key, instead. Without `recordUrl()` it runs when the title or the eye button is clicked. With both, the row and the title go to the page and the eye button still runs the action.

## Bulk actions

Actions for the selected records:

```php
->bulkActions([
    BulkAction::make('archive')
        ->inline()
        ->action(fn (Builder $query) => trans_choice(':count product archived|:count products archived', $query->update(['status' => 'archived']))),
    BulkAction::make('delete')
        ->icon('trash')
        ->danger()
        ->confirm(__('Delete products?'), __('They will be permanently deleted.'))
        ->action(fn (Builder $query) => trans_choice(':count product deleted|:count products deleted', $query->delete())),
])
```

The closure receives a query for the selected records, which is every result when the user chose "Select all results". `inline()` shows the action as a button instead of in the overflow menu, `separator()` starts a new group in that menu, and `modal('name')` opens a Flux modal of your page instead of running an action.

## Views

A view is a named combination of search, filters, sort, grouping, density, columns and their widths. "All" is always there. Add built-in ones with `presetView()`:

```php
->presetView('active', __('Active'), ['status' => ['active']])
->presetView('draft', __('Draft'), ['status' => ['draft']])
```

Users save their own views, and rename, duplicate, update and delete them. The state of the table lives in the query string, so a URL can be bookmarked or sent to someone else.

`viewCounts()` shows how many records each view holds. They are counted when the views menu opens, not on every page load, and kept for half a minute. On a large table pass a limit so counting stops there: `viewCounts(limit: 10000)` shows "10,000+".

## Export

```php
->exportable()              // products-2026-11-27.csv
->exportable('catalogue')   // catalogue-2026-11-27.csv
```

The user downloads what the table shows as a CSV file: the current search, filters and sort, with the visible columns in their order. Pagination is ignored. With records selected, "Export selected" downloads only those.

Cells hold the shown text, except that `number()` and `money()` columns are written as plain numbers so a spreadsheet can calculate with them. Text that starts like a formula is quoted.

The file is built within the Livewire request, so this suits tens of thousands of rows, not millions.

## Pagination

Tables are paginated, with page sizes of 50, 100 and 250. Change them with `perPageOptions([25, 50])`.

`infiniteScroll()` loads more records as the user scrolls instead. Everything loaded stays on the page and is redrawn on every action, so use it for lists of a few hundred records.

## Lazy loading

```php
Table::make('products', Product::query())->lazy()
```

A lazy table first draws a skeleton without running any query, then loads the real table right away. The rest of the page appears at once, which helps when the table's query is slow. Without `lazy()` the table is drawn with the page.

## Authorization

`visible()` leaves a part of the table out for the current user:

```php
BulkAction::make('delete')->visible(fn () => auth()->user()->can('delete', Product::class)),
Column::make('price')->money('USD')->visible(fn () => auth()->user()->can('viewPrices', Product::class)),
Filter::make('price')->number()->visible(fn () => auth()->user()->can('viewPrices', Product::class)),
Sort::make('price')->visible(fn () => auth()->user()->can('viewPrices', Product::class)),

Table::make('products', Product::query())
    ->exportable(visible: fn () => auth()->user()->can('export', Product::class))
```

A part that is not visible is dropped from the table definition, so it is not only hidden: a hidden bulk action cannot be run, a hidden filter is not applied even when it comes from a URL or a saved view, and a hidden column is not shown, sorted by, summarised or exported.

`RowAction::visible()` and the `when` argument of `editable()` receive the record, for per-record rules.

## Translations

Every text of the package is translatable, and a Turkish translation is included: with the app's locale set to `tr`, the table is in Turkish. Dates, numbers and money follow the app's locale too.

Lines in your app's own `lang/{locale}.json` win over the package's. To copy the package's translations into your app:

```bash
php artisan vendor:publish --tag=data-table-lang
```

Labels you write yourself, and the labels made from column, filter and sort keys, are yours to translate.

## Configuration

```bash
php artisan vendor:publish --tag=data-table-config
```

`config/data-table.php` sets the default page sizes and density, the currency of `money()` columns and the date format of `date()` columns and filters, how long view counts are kept and where counting stops, the chunk size and byte order mark of exports, and the model and table of saved views. A table's own methods override the configuration.

Change `views.table` before running the package's migration: changing it afterwards does not rename an existing table.

## Customising the views

```bash
php artisan vendor:publish --tag=data-table-views
```

This copies the Blade views to `resources/views/vendor/data-table`, where your copies take the place of the package's.

## Performance

The table runs these queries on every request, so leave them out of very large tables:

| Feature | Cost per request |
| --- | --- |
| Pagination | A count of every result. |
| `summarize()` | One aggregate over every result for each summarised column. |
| Grouping, while a group is chosen | One `group by` count over every result. |

These only run when asked for:

| Feature | Cost |
| --- | --- |
| `viewCounts()` | One count for each view when the views menu opens, cached for half a minute. Give it a limit on large tables. |
| Export | Reads every result once. |
| `infiniteScroll()` | Keeps every loaded row on the page. |

Text filters with "contains" or "ends with", and the search box, cannot use an index.

## License

MIT
