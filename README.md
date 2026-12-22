# Data Table

A data table for Livewire and Flux. You describe a table in PHP — its query, columns, filters and actions — and `<x-data-table />` renders it with search, filters, sorting, grouping, column management, inline editing, row and bulk actions, CSV export and saved views.

<picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/ersanserkan/data-table/main/art/screenshot-dark.png">
    <img src="https://raw.githubusercontent.com/ersanserkan/data-table/main/art/screenshot-light.png" alt="A products table with view tabs, a search box, an applied status filter and rows with images, badges, prices and stock">
</picture>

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
- Flux and Flux Pro 2.22+. Flux Pro is a paid product of [Flux](https://fluxui.dev), and every app that uses this package needs a licence of its own.
- Tailwind CSS 4
- The `intl` PHP extension, for `money()` and `number()` columns
- The `pdo_sqlite` PHP extension, only for tables of [given rows](#rows-instead-of-a-query)

Saved views belong to the signed-in user, so the table expects an authenticated user. They are tied to the user model of your `users` auth provider, whatever its table is called and whether its key is a number, a UUID or a ULID.

## Installation

The package requires Flux Pro, which Composer gets from Flux's own repository. If your app does not have Flux Pro yet, activate it first with your licence:

```bash
php artisan flux:activate
```

Then require the package:

```bash
composer require ersanserkan/data-table
```

The package follows semantic versioning: only a major release changes existing behaviour. The [changelog](CHANGELOG.md) lists what each release brings.

Then set it up:

```bash
php artisan data-table:install
```

The command publishes the migrations of the table that holds saved views and offers to run them, adds the package's stylesheet to `resources/css/app.css`, and tells you when your layout lacks `<flux:toast />`, which the table needs for its messages. Rebuild your assets afterwards. The table's script needs no setup: the table adds it to its page itself.

Pass `--css=` when your Tailwind stylesheet is somewhere else, and `--migrate` to run the migrations without being asked. After an update that adds a migration, run the command again: what is already in place is left alone.

### By hand

The command does nothing you cannot do yourself.

Publish the migrations and run them. The published files are dated with the moment of publishing, so they come after the migrations your app already has:

```bash
php artisan vendor:publish --tag=data-table-migrations
```

```bash
php artisan migrate
```

Import the package's stylesheet in your Tailwind stylesheet, after `@import 'tailwindcss'`. It lets Tailwind see the classes the package's views use:

```css
@import '../../vendor/ersanserkan/data-table/resources/css/data-table.css';
```

Rebuild your assets, and make sure your layout has `<flux:toast />`.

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

`searchable()` takes the columns the search box matches. A dotted name such as `category.name` searches an attribute of a related record.

`searchUsing()` searches with a callback of your own instead. It receives the query and the trimmed term, and is not called while the search box is empty:

```php
// Related records through a subquery
->searchUsing(
    fn (Builder $query, string $term) => $query
        ->whereLike('company_name', "%{$term}%")
        ->orWhereIn('id', ResellerPrice::query()
            ->select('reseller_id')
            ->whereIn('product_id', Product::query()->select('id')->whereLike('name', "%{$term}%"))),
    'Search resellers or products',
)

// A search engine through Laravel Scout
->searchUsing(fn (Builder $query, string $term) => $query->whereIntegerInRaw(
    'id',
    Product::search($term)->options(['attributesToRetrieve' => ['id']])->take(1000)->keys(),
))
```

The callback's conditions are kept in brackets of their own, so an `orWhere` in it never loosens the table's query or the filters. The search is used wherever the table searches: the rows and their count, view counts, summaries, group counts, the export and bulk actions on "Select all results". The second argument is the placeholder of the search box, as with `searchable()`. A table with both uses `searchUsing()` and ignores the `searchable()` columns.

With Scout, `take()` is needed because Scout otherwise fetches only its default page of results, and `attributesToRetrieve` keeps the engine from sending every record's whole document when only the keys are used. For many keys `whereIntegerInRaw()` is faster than `whereIn()`, as it binds no parameters.

The first argument of `Table::make()` is the table's key. Saved views are stored under it, so keep it unique and stable. You can also extend `ErsanSerkan\DataTable\DataTableComponent` instead of using the trait.

## Columns

The primary column is always visible and comes first. The others can be hidden and reordered by the user, and resized when the table has `resizableColumns()`.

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
| `description(string)` | Explains the column in a tooltip on its heading. |
| `format(Closure)` | Computes the shown text from the record. |
| `date(?string $format = null)` | Formats a date. Without a format, the configured `date_format` is used, and without that the short date of the app's locale. Month names are translated. |
| `number(int $decimals = 0)` | Formats a number in the app's locale, aligned to the end. |
| `money(?string $currency = null)` | Formats an amount of money in the app's locale, aligned to the end. Without a currency, the configured `currency` is used. |
| `boolean()` | Shows a check mark for true and a dash for false. |
| `badge(Closure)` | Shows the value as a badge. The closure returns `zinc`, `lime`, `green`, `sky`, `amber`, `red` or `violet`. |
| `image(Closure)` | Shows a thumbnail before the value. Primary column only. |
| `url(Closure)` | Links the value. Add `openInNewTab()` to open it in a new tab. |
| `copyable()` | Puts a button beside the value that copies it to the clipboard. `copyable(fn ($record) => ...)` copies something other than the shown text. Not on a cell that can be edited or has a view of its own. |
| `color(Closure)` | Colours the value by the record. The closure returns `zinc`, `lime`, `green`, `sky`, `amber`, `red` or `violet`, or null for none. Amber and red are also set in a heavier weight. |
| `icon(Closure)` | Shows a small Flux icon before the value. The closure returns its name, or null for none. |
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

With `resizableColumns()` on the table, users resize a column by dragging the right edge of its heading, and reset it with a double click. The primary column cannot be resized. Without it the columns keep the widths the table gives them, also in views saved with other widths.

A table too wide for its space scrolls sideways on its own, with its headings held at the top of the window. While the end of the table is below the window, a second scrollbar sits at the bottom of the window, so a long list can be scrolled sideways without going to its end first.

If your page keeps a bar at the top of the window, give `--data-table-sticky-top` its height and the headings are held below it:

```css
:root {
    --data-table-sticky-top: 3.5rem;
}
```

Any length works, `calc()` included, and it can change in a media query: it is read when the table is set up and when the window is resized. Set it on an element around one table to move only that table's headings. Without it the headings are held at the very top, as before.

The table is a layer of its own (`isolation: isolate`), so the `z-index` of its heading cells (10 to 30) only orders them among the table's own cells and never puts them above your page. A bar with any `z-index` above zero therefore covers the rows that scroll under it; no second variable is needed.

### Marking rows

```php
Table::make('products', Product::query())
    ->rowColor(fn (Product $product) => $product->status === ProductStatus::Archived ? 'muted' : null)
```

`rowColor()` marks whole rows by their record: `muted` fades a row, and one of the colour names tints it and draws a stripe along its start. Colours come from a fixed list because Tailwind must see their classes when it builds your stylesheet.

### Inline editing

```php
Column::make('stock')->number()->editable(rules: ['required', 'integer', 'min:0']),
Column::make('status')->editable(options: ProductStatus::options()),
```

Clicking an editable cell turns it into a field. Enter or leaving the field saves, Escape gives up. With `options`, keyed by value, the field is a list to pick from. The rules are validated on the server, and a refused value keeps the field open with its message.

`Table::bulkEdit()` adds an "Edit" button to the bulk bar that sets one editable column of every selected record to the same value: `->bulkEdit()` offers every editable column, `->bulkEdit(['status', 'stock'])` only those, and `->bulkEdit(visible: fn () => ...)` limits it to some users. The value is checked against the column's rules first, and nothing is changed when it fails. It is off unless you call it, and it cannot be undone: with "Select all results" it changes every record the filters match.

`alwaysVisible: true` shows the field in every cell that can be edited, without a click, for entering many values in a row:

```php
Column::make('stock')->number()->editable(rules: ['required', 'integer', 'min:0'], alwaysVisible: true, toast: false),
```

Leaving the field saves, and nothing is sent when the value was not changed; a list saves as soon as a choice is made. Enter leaves the field, Escape puts back the last saved value. Tab and Shift+Tab, and in a typed field the Down and Up arrows, move to the same column of the next or previous row that can be edited, past the buttons in between. A column with a number rule is typed as text here, so that `12,5` works as well as `12.5`. Records that cannot be edited show the plain value. Every save shows a toast with "Undo"; `toast: false` leaves it out, and with it the undo.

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
| `text()` | contains, does not contain, starts with, ends with | Ignores case. Wildcards are matched literally. |
| `number()` | is greater than, is less than, is, is between | A range with equal ends becomes "is". |
| `date()` | is after, is before, is on, is between | Offers ready-made ranges such as "Last 7 days", a date picker and a range picker. A range of one day becomes "is on". |
| `relation($relation, $titleAttribute, ?Closure $query = null)` | is, is not | Matches through a relationship. Offers the related records in use, labelled by the attribute. |

Every type except `boolean()` also has "is empty" and "is not empty", which take no value. A relationship is empty when it leads to no record, a list when it holds nothing, text when it is null or blank, and a number or date when it is null. Call `withoutEmptyOperators()` on a filter whose column always has a value.

A relationship or a column with more values than fit a list can load its options as the user types: `Filter::make('customer')->relation('customer', 'name')->searchable()`. Nothing is loaded until the filter is opened, and each search returns at most 20 options, or `searchable(limit: 30)`.

`label()`, `icon()` and `column()` work on every type. `options()` takes an array keyed by value, or a closure returning one.

### Custom filters

`using()` lets you narrow the query yourself, for a value that is not a column. The type still decides what the user sees — the operators, the options, the fields — and the callback receives the operator as it is and the chosen values:

```php
Filter::make('has_mobile_app')
    ->label(__('Mobile app'))
    ->boolean()
    ->using(function (Builder $query, string $operator, array $values): void {
        // "is" + "yes" and "is not" + "no" both ask for the records that have one.
        $wanted = array_unique(array_map(fn (string $value): bool => ($value === 'yes') !== ($operator === 'is_not'), $values));

        // Both "Yes" and "No" chosen: every record matches.
        if (count($wanted) === 1) {
            $hasApp = fn (Builder $accounts) => $accounts->where('is_primary', true)->whereHas('fcmTokens');

            $wanted[0] ? $query->whereHas('accounts', $hasApp) : $query->whereDoesntHave('accounts', $hasApp);
        }
    }),
```

A `boolean()` filter sends `'yes'` and `'no'`, the default and `relation()` types the chosen option keys, `text()` and `number()` what was typed, and `date()` dates as `Y-m-d`, two of them for "between". For "is empty" and "is not empty" the callback is called with no values; add `withoutEmptyOperators()` if they make no sense for the filter. While another operator has no value yet, the callback is not called. A default filter with `using()` needs `options()`, as there is no column to read them from.

The callback's conditions are kept in brackets of their own, so they combine correctly with the other filters under both "Match all" and "Match any".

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

- A **sort** orders by the column with its key, or by `column()`. `relation('category', 'name')` sorts by an attribute of a related record, for `belongsTo` and `hasOne` relationships, and `using(fn (Builder $query, string $direction) => ...)` lets you order the query yourself.
- A **toggle** is an on/off switch that narrows the query while it is on.
- A **group** puts the records under headings, each with the number of results in it. `label()` names the group in the menu and `title()` computes a heading from one of its records. Use `defaultGroup('status')` to start grouped. Groups order by the column itself, or by a related record's attribute with `orderByRelation('category', 'name')`. Only real database columns can be grouped by. Each heading folds its group, and on a table that can select rows it has a checkbox that selects every result of the group, also those on other pages. A button before the primary column's heading, and another beside "Group by" in the menu, fold or open every group at once.

The rows are as tall as `defaultDensity()` says — compact, default or comfortable. `density()` lets users choose between the three in the display menu, and saves their choice with a view.

## Rows instead of a query

A table can also show data that is not in your database, such as the answer of an API or the lines of a file. Pass the rows where the query goes: an array, a collection, or a closure that returns one.

```php
Table::make('orders', [
    ['id' => 1, 'customer' => 'Ayşe', 'total' => 12.5],
    ['id' => 2, 'customer' => 'Çınar', 'total' => 40],
])

Table::make('orders', fn () => Cache::remember('orders', 60, fn () => Http::get('https://example.com/orders')->json()), recordKey: 'code')
```

Each row is an array or an object. Every row needs a key of its own that stays the same between requests, because selections and actions find the row by it. That is `id`, or the column you name with `recordKey`.

Search, filters, sorts, groups, summaries, saved views, the export and selections work as they do with a query. Without a sort the rows keep the order you give them in. Your callbacks receive each row as a record, `$record->customer` or `$record['customer']`, and `Builder` callbacks such as `searchUsing()`, `Toggle` and bulk actions receive a query for the rows. Type the record as `Model` if you type it. A nested array stays an array.

The rows are read once in every request and held in an SQLite database in memory, so this suits data that fits in memory: thousands of rows, not hundreds of thousands. A closure is read when the table first needs its rows, so with `lazy()` the page does not wait for it. Cache a slow source yourself, as above.

### Changing rows

The table cannot save a row, because it does not know where the row came from. Write the change to its source yourself:

```php
Column::make('total')->editable(rules: ['required', 'numeric'], using: fn (Model $record, mixed $value) => $api->update($record->code, ['total' => $value])),

BulkAction::make('cancel')->action(function (Builder $query) use ($api): string {
    $api->cancel($query->pluck('code')->all());

    return __('Orders cancelled');
}),
```

After an edit or an action the table calls `table()` again to read the rows anew, so clear your cache in the callback when you keep one. Writing through the query or the record, such as `$query->update()`, throws an exception instead of losing the change.

### What needs a query

These throw an exception that says what to do instead: `relation()` on filters and sorts, `orderByRelation()` on groups, a dotted name in `searchable()`, `withTrash()`, and `editable()` without `using`. For a related value, give the rows a column that holds it, such as `category_name`.

## Header actions

Actions for the table as a whole, at the end of its toolbar:

```php
->headerActions([
    HeaderAction::make('create')
        ->label(__('Add product'))
        ->icon('plus')
        ->primary()
        ->url(route('products.create')),
    HeaderAction::make('recalculate')
        ->label(__('Recalculate stock'))
        ->icon('arrow-path')
        ->confirm(__('Recalculate stock?'), __('This updates every product.'))
        ->action(fn () => __('Stock recalculated')),
])
```

`primary()` shows the action as a filled button. The others go into an overflow menu, or become a plain button when there is only one. `url()` links somewhere, `action()` runs on the server and ignores the row selection, `modal('name')` opens a Flux modal of your page, and `confirm()` asks first. A string returned by `action()` is shown as a toast. `visible()` leaves the action out for some users, see [Authorization](#authorization).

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

### Inline buttons

An inline action is an icon button that appears while the row is hovered. Give it a colour or its label to make it stand out:

```php
RowAction::make('complete')
    ->label(__('Complete'))
    ->icon('check')
    ->inline()
    ->color('green')
    ->showLabel(),
RowAction::make('cancel')
    ->label(__('Cancel'))
    ->icon('x-mark')
    ->inline()
    ->danger()
    ->showLabel(),
```

`color()` takes a Flux colour name (`green`, `red`, `amber`, `blue`, `zinc`...) and fills the button with it. `showLabel()` writes the label beside the icon. A button with either one is shown on every row without hovering, and the actions column widens to fit it; the plain icon buttons beside it still appear on hover. An inline `danger()` action with `showLabel()` and no colour gets a red button, while one with neither keeps the plain icon button it had before 1.14.

`color()` only applies to inline buttons: in the menu at the end of the row it is ignored, because a Flux menu item has no colour of its own.

### Rows that open

```php
->expandable('orders.items')
->expandable('orders.items', when: fn (Order $order) => $order->items_count > 0)
```

`expandable()` puts an arrow at the start of each row. Clicking it shows a Blade view of your own under the row, which receives `$record`. The view is only rendered for the rows that are open, so its queries only run for those. Several rows can be open at once, and they close when the search, filters or sort change.

### Opening a record

```php
->recordUrl(fn (Product $product) => route('products.show', $product))
```

`recordUrl()` links each record to a page of its own. The whole row opens that page when clicked, except on its controls: the checkbox, links, buttons, editable cells and the actions at the end. The record's title is a real link, and a middle click or a click with Ctrl or Cmd held opens the page in a new tab.

`recordAction('preview')` calls that method of your component, with the record key, instead. Without `recordUrl()` it runs when the title or the eye button is clicked. With both, the row and the title go to the page and the eye button still runs the action.

### Forms

An action can ask for values before it runs:

```php
BulkAction::make('add_stock')
    ->label(__('Add stock'))
    ->form([
        Field::make('amount')->label(__('Units to add'))->number()->rules(['required', 'integer', 'between:1,1000']),
    ])
    ->action(fn (Builder $query, array $data) => trans_choice(
        ':count product restocked|:count products restocked',
        $query->increment('stock', (int) $data['amount']),
    ))
```

The table opens a dialog with the fields, checks what was typed against their rules and only then runs the action, which receives the values as its second argument. A field is a text input unless you call `number()`, `textarea()`, `date()`, `checkbox()` or `select([...])`; `default()` and `placeholder()` do what they say. Row actions take `form()` the same way and receive the record and the values.

For a form with more to it than a few fields, open a modal of your own with `modal()`.

### Undo

After an inline edit, a bulk edit or a restore from the trash, the notification offers "Undo" for a few seconds. Each record is checked again first: one that was changed since is left alone. A bulk edit of more than a thousand records cannot be undone, and neither can deleting for good.

The table cannot know what your own actions do, so they are only undoable when you say how:

```php
RowAction::make('archive')
    ->action(fn (Product $product) => $product->update(['status' => ProductStatus::Archived]))
    ->undo(fn (Product $product, array $before) => $product->update(['status' => $before['status']]))
```

`undo()` receives the record and the attributes it had before the action ran.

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

Every row has a checkbox, also on a table without bulk actions. `->selectable(false)` takes the checkboxes away, and with them everything that works on a selection: bulk actions, bulk editing, "Export selected" and restoring several deleted records at once.

## Views

A view is a named combination of search, filters, sort, grouping, density, page size, columns and their widths. "All" is always there. Add built-in ones with `presetView()`:

```php
->presetView('active', __('Active'), ['status' => ['active']])
->presetView('draft', __('Draft'), ['status' => ['draft']])
->presetView('archived', __('Archived'), ['status' => ['archived']], perPage: 250)
```

Users save their own views, and rename, duplicate, update and delete them. The state of the table lives in the query string, so a URL can be bookmarked or sent to someone else.

`viewTabs()` shows the views as tabs above the toolbar instead of in a menu; a narrow screen keeps the menu.

A user can make a view the one the table opens with: "Set as default" in the view's actions, marked with a star. The default is only applied when the address says nothing about what to show, so a shared link, a filtered address and `?view=all` open as they are. `defaultView('active')` sets a built-in view as the default for users who have not chosen one.

Views can be dragged into a new order, in the tabs and in the menu. Both the default and the order belong to the user. "All" always comes first.

`viewCounts()` shows how many records each view holds. They are counted when the views menu opens, not on every page load, and kept for half a minute. With `viewTabs()` there is no menu to open, so they are counted in a request of their own right after the page is drawn. On a large table pass a limit so counting stops there: `viewCounts(limit: 10000)` shows "10,000+".

## Export

```php
->exportable()              // products-2026-11-27.csv
->exportable('catalogue')   // catalogue-2026-11-27.csv
->exportable(inlineSelected: true)
```

The user downloads what the table shows as a CSV file: the current search, filters and sort, with the visible columns in their order. Pagination is ignored. With records selected, "Export selected" downloads only those. It sits in the "More actions" menu of the bulk actions bar; `inlineSelected: true` shows it as a button on the bar instead.

Cells hold the shown text, except that `number()` and `money()` columns are written as plain numbers so a spreadsheet can calculate with them. Text that starts like a formula is quoted.

The file is built within the Livewire request, so this suits tens of thousands of rows, not millions.

### Other formats

`using` hands the export to a callback of your own, e.g. to download an Excel file. With [fast-excel](https://github.com/rap2hpoutre/fast-excel), installed in your app:

```php
use ErsanSerkan\DataTable\Column;
use Illuminate\Database\Eloquent\Builder;
use Rap2hpoutre\FastExcel\FastExcel;
use Symfony\Component\HttpFoundation\Response;

->exportable(using: fn (Builder $query, array $columns, string $fileName): Response =>
    (new FastExcel($query->cursor()))->download($fileName.'.xlsx', fn (Product $record): array => collect($columns)
        ->mapWithKeys(fn (Column $column): array => [$column->label => $column->exportValue($record)])
        ->all()))
```

The callback gets three arguments and returns the response to download: a `StreamedResponse` or `BinaryFileResponse`, as `response()->download()` and `response()->streamDownload()` give, since Livewire only downloads those.

- `$query`: the records to export, already narrowed by the search, filters and switches, or to the selected records for "Export selected", and ordered as the table shows them. Pagination is not applied.
- `$columns`: the exported `Column`s in the file's order: the primary column, the visible columns, then the `exportOnly()` ones. `$column->label` is the heading and `$column->exportValue($record)` the value the CSV file would hold.
- `$fileName`: the file name without an extension, `products-2026-11-27`. The callback adds the extension.

The buttons then say "Export 198 results" without naming a format, and `name`, `visible` and `inlineSelected` work as before. Livewire sends a download as part of its response, so the whole file is held in memory: the same limit of tens of thousands of rows applies.

### Several formats

`formats` lets the user pick the file, e.g. the CSV file or an Excel file. The export button then opens a menu of the formats in the given order, and so does "Export selected":

```php
use ErsanSerkan\DataTable\ExportFormat;

->exportable(formats: [
    ExportFormat::csv(),
    ExportFormat::make('xlsx', fn (Builder $query, array $columns, string $fileName): Response => ...)->label('Excel'),
    ExportFormat::make('pdf', $this->exportPdf(...))
        ->visible(fn () => auth()->user()->can('exportPdf', Product::class)),
])
```

- `ExportFormat::csv()` is the package's own CSV file. Leave it out to offer only your own formats.
- `ExportFormat::make()` takes a key and a callback that gets the same three arguments as `using`. The menu shows the key in capitals, `PDF`, until `label()` sets another.
- `visible()` leaves a format out for some users. With only one format left the button downloads it without a menu and names it: "Export 198 results as Excel". With none left there is no export.

The key picks the format from Livewire too: `wire:click="export('xlsx')"` and `wire:click="exportSelected('xlsx')"`. Without a key they download the first format. `formats` and `using` cannot be combined: make the callback an `ExportFormat`.

## Pagination

Tables are paginated, with page sizes of 50, 100 and 250. Change them with `perPageOptions([25, 50])`.

The page navigation shows the rows on the page and how many records there are in all: "1-50 / 198". With every record on the page it only shows the rows, "1-100". `paginationTotal(false)` always leaves the total out.

`infiniteScroll()` loads more records as the user scrolls instead. Everything loaded stays on the page and is redrawn on every action, so use it for lists of a few hundred records.

## Trash

```php
Table::make('products', Product::query())
    ->withTrash(forceDelete: fn () => auth()->user()->can('forceDelete', Product::class))
```

For a model that uses `SoftDeletes`, `withTrash()` adds a "Deleted" choice to the columns menu: hide the deleted records, show them with the others, or show only them. The choice is part of a view, so a "Trash" view can be saved.

A deleted record is shown faded with the date it was deleted. It cannot be opened or edited, and instead of the table's row actions it offers "Restore". The selected deleted records can be restored together from the bulk menu. The table's own bulk actions skip deleted records.

Deleting for good is off unless you pass `forceDelete`, a callback that says whether the current user may do it.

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

Labels you write yourself are yours to translate. A label made from a key, such as "Created at" for `created_at`, is passed through the translator: add `"Created at"` to your app's language file and every column, filter and sort made from that key follows. Flux's own texts, such as "Clear input" and the month buttons of the date picker, come from Flux.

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

`deferSummaries()` takes the last two out of the way: the records are shown first, with placeholders where the summaries and group counts go, and those load in a request of their own right after. They are then only worked out again when the results change — a search, a filter, an edit — not when the user sorts or moves to another page.

These only run when asked for:

| Feature | Cost |
| --- | --- |
| `viewCounts()` | One count for each view when the views menu opens, cached for half a minute. With `viewTabs()` they are counted after every page load instead, when the cache has run out. Give it a limit on large tables. |
| Export | Reads every result once. |
| `infiniteScroll()` | Keeps every loaded row on the page. |

Text filters with "contains" or "ends with", and the search box, cannot use an index. Searching a related record's attribute adds a subquery for each such column. When such a search is slow — a nested relationship on a large table — `searchUsing()` lets you write it as one subquery of your own, or take the matching keys from a search engine.

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for what changed in each release and what to do when upgrading.

## License

The MIT License. See [LICENSE.md](LICENSE.md).
