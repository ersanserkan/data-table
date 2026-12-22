# Changelog

All notable changes to this package are listed here, newest first. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

From 1.0 on the package follows [semantic versioning](https://semver.org): a patch release fixes, a minor release adds, and only a major release changes existing behaviour. The releases before 1.0 did not: there a minor release (0.2 to 0.3) could change existing behaviour.

## Unreleased

## 1.15.0 - 2026-12-23

### Added

- `Table::make()` takes rows of your own instead of a query: an array, a collection, or a closure that returns one. Search, filters, sorts, groups, summaries, views, selections and the export work on them. `recordKey` names the column that identifies a row, `id` by default. See "Rows instead of a query" in the README.
- Such a table needs the `pdo_sqlite` PHP extension. Tables with a query do not.

## 1.14.1 - 2026-12-21

### Fixed

- On a touch screen, swiping across the view tabs or the views menu scrolls them again instead of dragging a view. A view is now dragged after holding it for 200 ms. With a mouse, dragging starts at once as before.

## 1.14.0 - 2026-12-21

### Added

- `color('green')` on an inline row action fills its button with that Flux colour, and `showLabel()` writes the action's label beside the icon. Such a button is always shown, not only while the row is hovered, and the actions column widens to fit it. An inline `danger()` action with `showLabel()` and no colour gets a red button. In the menu `color()` is ignored.
- Without `color()` or `showLabel()` a row action looks as before: an inline `danger()` action stays a plain icon button that appears on hover.

### Upgrading

- To use `color()` or `showLabel()`, rebuild your assets: `data-table.css` has a new rule that hides the plain icon buttons beside an always shown one.

## 1.13.3 - 2026-12-21

### Changed

- A long record title wraps onto more lines in its column, instead of being cut off with "...".

## 1.13.2 - 2026-12-20

### Changed

- The Turkish label of "Show all selected" reads "Yalnızca seçilileri göster".

## 1.13.1 - 2026-12-20

### Fixed

- Deleting a view selects the "All" tab, instead of leaving the view tabs with none selected.

## 1.13.0 - 2026-12-19

### Added

- An eye button beside "Columns" in the column manager shows every column, or hides them all when every one is shown. `toggleAllColumns()` on the component does the same.

## 1.12.0 - 2026-12-19

### Added

- `exportable(formats: [...])` lets the user pick the downloaded file from a menu, e.g. the CSV file or an Excel file. `ExportFormat::csv()` is the package's own CSV file, and `ExportFormat::make($key, $callback)` a format built by a callback like the one of `exportable(using:)`, with `label()` and `visible()`. The export button and "Export selected" open a menu of the formats; with a single format they download it and the toolbar button names it: "Export :count results as :format".
- `export()` and `exportSelected()` take the key of the format to download, and download the first format without one.

### Deprecated

- `Table::exportsWithCallback()` and `Table::exportWithCallback()`: use `exportFormat()?->isCsv()` and `exportFormat()->download()`.

## 1.11.0 - 2026-12-19

### Added

- `exportable(using:)` builds the download with a callback of your own instead of the CSV file, e.g. an Excel file. It gets the query of the exported records, already filtered and in the table's order, the exported columns and the file name without an extension. The export buttons then say "Export :count results", without "as CSV". `export()` and `exportSelected()` now declare `?Response` instead of `?StreamedResponse`.
- A grouped table that can select rows has a checkbox in each group's heading. It selects every result of the group, also the rows on other pages or not loaded yet, or lets them go when every one is selected, and shows a dash while only some are. The keys of the rows not loaded come from the new `groupKeys()` method.
- A grouped table has a button before the primary column's heading, and another beside "Group by" in the toolbar's menu, that folds every group at once, or opens them all again when every one is folded.

## 1.10.0 - 2026-12-14

### Added

- `Column::editable(alwaysVisible: true)` shows the field in every cell that can be edited, without a click. Leaving the field saves, Enter leaves it, Escape puts back the last saved value, and Tab, Shift+Tab and the Down and Up arrows move along the column from row to row. A number can be typed with a decimal comma.
- `Column::editable(toast: false)` saves a cell without the "updated" toast, and so without its "Undo".
- `updateCell()` also returns the saved value, as `value`.

## 1.9.0 - 2026-12-10

### Changed

- The page navigation shows the total after the rows on the page: "1-50 / 198". It is left out when every record is on the page, and `paginationTotal(false)` always leaves it out. On a narrow screen the total is hidden while rows are selected, to leave room for the selection.

## 1.8.0 - 2026-12-10

### Added

- `Filter::using()` narrows the query with a callback of your own, for a value that is not a column. The filter's type still decides its operators, options and fields.

## 1.7.0 - 2026-12-10

### Added

- `--data-table-sticky-top` holds the column headings that far below the top of the window, for a page with a bar of its own there. Any CSS length; read when the table is set up and when the window is resized.

## 1.6.1 - 2026-12-10

### Fixed

- A `boolean()` column far to the right of a wide table no longer makes the whole page scroll sideways.

## 1.6.0 - 2026-12-10

### Added

- `Column::copyable()` puts a button beside a cell's value that copies it to the clipboard.

## 1.5.0 - 2026-12-10

### Changed

- On a narrow screen the selection and its actions float at the bottom of the window, beside the page navigation, instead of covering the column headings. Every bulk action, the bulk edit and "Export selected" are in one "Actions" menu there.

## 1.4.0 - 2026-12-10

### Added

- `searchUsing()` searches with a callback of your own instead of the `searchable()` columns, e.g. with a subquery or with the keys a search engine returns. It is used wherever the table searches, view counts included.

## 1.3.0 - 2026-12-10

### Added

- `selectable(false)` takes the row checkboxes away, and with them the bulk actions bar. Requests that work on a selection then touch nothing.

## 1.2.0 - 2026-12-09

### Added

- `exportable(inlineSelected: true)` shows "Export selected" as a button on the bulk actions bar.

### Deprecated

- `inlineExportSelected()`: use `exportable(inlineSelected: true)` instead. It keeps working until 2.0.

## 1.1.0 - 2026-12-09

### Added

- `inlineExportSelected()` shows "Export selected" as a button on the bulk actions bar instead of in its "More actions" menu.

## 1.0.0 - 2026-12-09

The first stable release. It behaves as 0.7.4 does: an app on 0.7 only has to raise its constraint to `^1.0`.

### Added

- A screenshot of the table in the README, in a light and a dark version. The images are left out of the package Composer installs.

## 0.7.4 - 2026-12-09

### Fixed

- Saving a view on Laravel 12 failed with a mass assignment error, because the views model used an attribute that only Laravel 13 has.
- The migration of the saved views no longer needs a `users` table with a numeric key. The column follows the user model of the `users` auth provider: its table, and a UUID or ULID key. Nothing changes for an app whose table already exists.

## 0.7.3 - 2026-12-09

### Changed

- The package is installed from Packagist: `composer require ersanserkan/data-table` needs no `repositories` entry any more. An app that has one for this package can remove it.

### Added

- A licence file, and the package's keywords, homepage and support links for Packagist.

## 0.7.2 - 2026-12-09

### Fixed

- The display menu has the same room above and below its contents as beside them, its setting rows are all as tall as each other and the eye icons line up with the controls over them.

## 0.7.1 - 2026-12-09

### Changed

- Picking a filter value by its label keeps the panel open, as its checkbox does, so several values can be chosen in a row. The panel closes on a click outside it or on Escape.

## 0.7.0 - 2026-12-09

### Changed

- Columns can only be dragged wider and narrower when a table asks for it with `Table::resizableColumns()`. Without it they keep the widths the table gives them, also in views saved with other widths.

## 0.6.0 - 2026-12-09

### Changed

- The density choice is off until a table asks for it with `Table::density()`. Without it the rows keep the default density, also in views saved with another one, and the display menu has no density row.

### Fixed

- A header action marked `danger()` is red when it is shown as a button too, not only inside the menu. A primary one is a red button, any other has red text.
- The display menu no longer draws a line above the columns when there are no settings over them.

## 0.5.4 - 2026-12-09

### Changed

- On a narrow screen the toolbar keeps the views, the search and the filter button. Saving and resetting the view, the export, the columns and the table's actions are in a menu behind three dots, which leaves the search room for its placeholder.

## 0.5.3 - 2026-12-08

### Changed

- The selected view tab is a soft grey pill with darker text, and the count of a view is a plain, fainter number beside its name where it was a badge.

## 0.5.2 - 2026-12-08

### Changed

- The filter menu and the panels of a filter's values are drawn like the list of a Flux select: the same corners, shadow, search field and rows, and a checkbox that is always visible and takes the accent colour when ticked. How they behave is unchanged.

## 0.5.1 - 2026-12-08

### Changed

- The package has one migration instead of two: it creates the saved views table with every column.

### Fixed

- A published migration is dated with the moment of publishing in every app. It used to keep the package's own date in an app without `database.migrations.update_date_on_publish`, which apps made before Laravel 11 lack.

### Upgrading

- Nothing to do if your app published both migrations: they stay as they are and nothing new is published.
- The migration no longer checks for an existing table. An app that got the table by running the migrations from the package itself, before 0.4.0, should not run the published one: mark it as run, or drop the table first.

## 0.5.0 - 2026-11-30

### Added

- `php artisan data-table:install` sets the package up: it publishes the migrations and offers to run them, adds the package's stylesheet to the app's Tailwind stylesheet, and warns when no view has `<flux:toast />`.

### Changed

- The table adds its script to the page itself, served from the package at `data-table/data-table.js`. An app no longer imports it from its JavaScript entry point.

### Upgrading

- Change your constraint to `^0.5`. A `^0.4` constraint does not pick this release up.
- Remove the import of `data-table.js` from your JavaScript entry point and rebuild your assets. Leaving it does no harm: the script only registers once.
- Clear your compiled views.

## 0.4.1 - 2026-11-30

### Changed

- The package asks for Flux 2.22, the same as Flux Pro, instead of 2.13. Nothing changes for an install: Flux Pro 2.22 already needs the same version of Flux.

## 0.4.0 - 2026-11-30

### Changed

- The package's migrations are published into the app with the `data-table-migrations` tag instead of being run from the package. Laravel dates a published migration with the moment of publishing, so it runs after the app's own migrations and not at the date the package was written.

### Upgrading

- Change your constraint to `^0.4`. A `^0.3` constraint does not pick this release up.
- Publish the migrations: `php artisan vendor:publish --tag=data-table-migrations`. The package no longer runs them from its own folder.
- If your app already ran them from the package, publish and run `php artisan migrate` all the same: the published migrations see that the table and its columns exist and change nothing. The two rows the old run left in your `migrations` table no longer match a file and can be deleted.

## 0.3.2 - 2026-11-29

### Changed

- The selected view tab is one badge of two parts, a darker grey for its name and a lighter one for its count, instead of a line under the tab.
- While the counts of the views are loading, a placeholder holds the place of each count, in the tabs and in the menu.

### Fixed

- The search box of the toolbar shows no ring when focused, as before 0.3.0. Since it became a Flux input it picked up the browser's outline, or the ring an app gives its Flux fields.

### Upgrading

- Clear your compiled views and rebuild your assets.

## 0.3.1 - 2026-11-28

### Changed

- A column's description is no longer repeated under its name in the columns menu. It stays in the tooltip on the heading.

### Upgrading

- Clear your compiled views.

## 0.3.0 - 2026-11-28

### Added

- Header actions for the table as a whole, at the end of its toolbar: `Table::headerActions()` and `HeaderAction`, with `primary()`, `url()`, `action()`, `modal()`, `confirm()` and `visible()`.
- The search box can match related records: a dotted name such as `category.name` in `searchable()`.
- `Sort::relation()` sorts by an attribute of a related record, and `Sort::using()` orders the query with a callback.
- `Group::orderByRelation()` puts groups in the order of a related record's attribute instead of the column's own value.
- `Filter::searchable()` loads the options of a relationship or column from the server as the user types, instead of all at once.
- "is empty" and "is not empty" on every filter type except boolean, not only on text filters. `Filter::withoutEmptyOperators()` leaves them out.
- `Column::color()` and `Column::icon()` colour a value and put an icon before it by the record, and `Table::rowColor()` fades or tints whole rows.
- `Table::bulkEdit()` lets the user set one editable column of every selected record to the same value.
- `Column::description()` explains a column in a tooltip on its heading and in the columns menu.
- `Table::expandable()` lets a row be opened to show a Blade view of its record underneath.
- An "Undo" button on the notification after an inline edit, a bulk edit or a restore from the trash, and `RowAction::undo()` to make an action of your own undoable.
- `BulkAction::form()` and `RowAction::form()` ask the user for values in a dialog before the action runs, built from `Field`.
- `Table::viewTabs()` shows the views as tabs above the toolbar instead of in a menu.
- A default view per user: "Set as default" in a view's actions makes the table open with it, unless the address already says what to show. `Table::defaultView()` sets one for users who have not chosen.
- Views can be dragged into a new order, in the tabs and in the menu. The order is kept per user; "All" stays first.
- `Table::deferSummaries()` loads the column summaries and group counts in a request of their own, after the records, and only again when the results change.
- A table too wide for its space has a second scrollbar at the bottom of the window while its own is further down the page.
- A trash for models that use `SoftDeletes`: `Table::withTrash()` lets the user hide, show or only show deleted records, restore them and, when allowed, delete them for good.

### Changed

- The page size is part of a view. A saved view opens with the page size it was saved with, changing the size marks the view as modified, and "Reset view" puts it back. `presetView()` takes an optional `perPage`. Views saved before this open with the table's default page size.
- A label made from a key, such as "Created at" for `created_at`, is passed through the translator, so an app can translate it in its own language file.
- An inline edit now shows a notification, which carries its "Undo" button.
- Every field in the table is a Flux component: the search box, the search boxes of the filter panels and the fields of inline editing. The panel search boxes now have Flux's own look.
- The ready-made ranges of a date filter are one list: Today, Yesterday, Last 7 days, Last 30 days, This month, Last month and This year. The range picker no longer has presets of its own.
- A ready-made range filters with "is between" on both of its days, or "is on" for a single day, instead of the open-ended "is after". Records dated in the future are no longer matched by "Last 7 days". "Last 90 days" is gone.

### Fixed

- In the dark theme the names of hidden columns in the columns menu, and the total beside the number of loaded records, were too dim to read.
- The Turkish translation no longer carries a line the package stopped using.

### Upgrading

- Change your constraint to `^0.3`. A `^0.2` constraint does not pick this release up.
- Run your migrations. The saved views table gains two columns, `is_default` and `position`.
- Clear your compiled views and rebuild your assets.
- If you published the package's views, take the new ones from the package.

## 0.2.6 - 2026-11-27

### Fixed

- A table too wide for its space scrolls sideways in its own wrapper at every screen size. On large screens it used to make the whole page scroll sideways.

### Changed

- The column headers are held at the top of the window by the package's script instead of `position: sticky`. They now stay there on small screens too.

### Upgrading

- Rebuild your assets and clear your compiled views. Without the new script the headers scroll away with the table.

## 0.2.5 - 2026-11-27

### Fixed

- The default page sizes are 50, 100 and 250 again. 0.2.4 started them at 10 by mistake, which made every table without its own page sizes open with 10 records.

## 0.2.4 - 2026-11-27

### Changed

- The number of records in each view is shown as a small badge beside the view's name, instead of at the end of the row.
- The pager shows the range of the page, "51-100", without the total.

### Known issues

- The default page sizes start at 10. Fixed in 0.2.5.

## 0.2.3 - 2026-11-27

### Added

- `currency` and `date_format` in the configuration file. `money()` columns without a currency use the first, `date()` columns without a format and the dates of applied filters use the second. The defaults are what they were: USD and the short date of the app's locale.
- `Column::formatDate()`, the one place the table formats a date.

### Changed

- `Column::money()` takes an optional currency: `money(?string $currency = null)`. Calls that pass one work as before.

### Upgrading

- A configuration file published before this release lacks the two new keys. The package's defaults are used until you add them.

## 0.2.2 - 2026-11-27

### Removed

- `BulkAction::requiresConfirmation()`. The package never called it; check `confirmTitle !== null` instead.
- `WithDataTable::selectedCount()`, a protected method that nothing called.

## 0.2.1 - 2026-11-27

### Added

- `Table::recordUrl()` links each record to a page of its own. The whole row opens it and the record's title is a real link.
- `Table::emptyState()` sets what a table without any records shows: a heading, a description, an icon and an optional button.
- `Table::lazy()` draws a skeleton first and loads the table right after.

### Changed

- The table's markup moved from `index.blade.php` to `table.blade.php`. `index.blade.php` now picks between the table and its skeleton.

### Upgrading

- Clear your compiled views and rebuild your assets.
- If you published the package's views, your copy of `index.blade.php` holds the old table markup. Move it to `table.blade.php` and take the new `index.blade.php` and `skeleton.blade.php` from the package.

## 0.2.0 - 2026-11-27

### Added

- Row actions for a single record, in a menu at the end of its row: `Table::rowActions()` and `RowAction`.
- Inline editing of cells: `Column::editable()`.
- Filter types: `number()`, `text()` and `relation()`. Applied filters can match any instead of all.
- Column formats `money()`, `number()`, `boolean()` and `url()`, summaries with `summarize()`, and widths the user can drag, with `width()` and `minWidth()`.
- Grouping records under headings: `Table::groups()` and `Group`.
- Three row densities, with `Table::defaultDensity()`.
- CSV export of the shown records: `Table::exportable()`, with `Column::withoutExport()` and `Column::exportOnly()`.
- Infinite scrolling as an alternative to pages: `Table::infiniteScroll()`.
- The number of records in each view, counted when the views menu opens: `Table::viewCounts()`.
- `visible()` on columns, filters, sorts and bulk actions, and on `exportable()`. A part that is not visible is dropped from the table, so it cannot be used from the browser either.
- A Turkish translation, loaded by the package. Publish it with the `data-table-lang` tag.
- A configuration file for the default page sizes and density, view counts, export and the saved views model and table. Publish it with the `data-table-config` tag.
- A README.

### Changed

- `Column::date()` without a format follows the app's locale: "Nov 3, 2026" in English, "3 Kas 2026" in Turkish. In English the output is what it was. A format of your own is now translated.
- The search box's placeholder is passed through the translator.

### Upgrading

- Change your constraint to `^0.2`. A `^0.1` constraint does not pick this release up.
- Clear your compiled views and rebuild your assets.

## 0.1.4 - 2026-11-27

### Added

- Date filters pick a custom date with a date picker, and a range with a second picker that has presets.
- The "is between" operator for date filters. A range of one day filters with "is on".

## 0.1.3 - 2026-11-25

### Changed

- The search box no longer changes colour on hover or focus. The toolbar has less padding and rounder buttons.

## 0.1.2 - 2026-11-24

### Changed

- The table scrolls with the page instead of inside a card of a fixed height, and has no outer frame. The column headers stay at the top of the window.
- The footer is replaced by a floating pager that only shows when there is more than one page.

## 0.1.1 - 2026-11-23

### Changed

- The package is renamed to `ersanserkan/data-table` and its namespace to `ErsanSerkan\DataTable`, from `serkanersan/data-table` and `SerkanErsan\DataTable`.

### Upgrading

- Require the package under its new name and update your imports.

## 0.1.0 - 2026-11-23

Initial release: search, filters, sorting, column management, pagination, row selection, bulk actions and saved views.
