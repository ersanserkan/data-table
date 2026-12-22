<?php

use ErsanSerkan\DataTable\BulkAction;
use ErsanSerkan\DataTable\Column;
use ErsanSerkan\DataTable\Filter;
use ErsanSerkan\DataTable\Group;
use ErsanSerkan\DataTable\RowAction;
use ErsanSerkan\DataTable\Sort;
use ErsanSerkan\DataTable\Table;
use ErsanSerkan\DataTable\Tests\Fixtures\Level;
use ErsanSerkan\DataTable\Tests\Fixtures\RowTable;
use ErsanSerkan\DataTable\Tests\Fixtures\Task;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

afterEach(function () {
    RowTable::$tableUsing = null;
});

/**
 * @param  Closure(): Table  $table
 */
function rowTable(Closure $table): Testable
{
    RowTable::$tableUsing = $table;

    return Livewire::test(RowTable::class);
}

/**
 * Get the keys of the records on the page, in order.
 *
 * @return list<string>
 */
function shownKeys(Testable $component): array
{
    return $component->instance()->records->getCollection()->map(fn (Model $record): string => (string) $record->getKey())->all();
}

/**
 * @return list<array<string, mixed>>
 */
function fruits(): array
{
    return [
        ['id' => 3, 'name' => 'Çilek', 'price' => '9.50', 'fresh' => true, 'tags' => ['red', 'sweet'], 'level' => Level::High, 'picked' => '2026-12-03T10:00:00Z', 'note' => ''],
        ['id' => 1, 'name' => 'Elma', 'price' => '10.00', 'fresh' => false, 'tags' => ['red'], 'level' => Level::Low, 'picked' => '2026-12-01T10:00:00Z', 'note' => null],
        ['id' => 2, 'name' => 'İncir', 'price' => '100.25', 'fresh' => true, 'tags' => [], 'level' => Level::High, 'picked' => '2026-12-02T10:00:00Z', 'note' => 'ripe'],
    ];
}

it('shows rows in the order they were given in', function (iterable|Closure $rows) {
    $component = rowTable(fn () => Table::make('rows', $rows)->primaryColumn(Column::make('name')));

    $component->assertSeeInOrder(['Zeytin', 'Armut']);
    expect(shownKeys($component))->toBe(['5', '4']);
})->with([
    'arrays' => [[['id' => 5, 'name' => 'Zeytin'], ['id' => 4, 'name' => 'Armut']]],
    'objects' => [[(object) ['id' => 5, 'name' => 'Zeytin'], (object) ['id' => 4, 'name' => 'Armut']]],
    'collection' => [collect([['id' => 5, 'name' => 'Zeytin'], ['id' => 4, 'name' => 'Armut']])],
    'lazy collection' => [LazyCollection::make([['id' => 5, 'name' => 'Zeytin'], ['id' => 4, 'name' => 'Armut']])],
    'callback' => [fn () => fn () => [['id' => 5, 'name' => 'Zeytin'], ['id' => 4, 'name' => 'Armut']]],
]);

it('gives the values back in the type they were given in', function () {
    $table = Table::make('rows', [[
        'id' => 1, 'flag' => false, 'whole' => 7, 'float' => 123456789012.34, 'code' => '007', 'amount' => '12.50',
        'list' => ['a' => ['b' => 'ç']], 'level' => Level::High, 'at' => Carbon::parse('2026-12-01 10:30:00'),
    ]]);

    $record = $table->query()->first();

    expect($record)
        ->flag->toBeFalse()
        ->whole->toBe(7)
        ->float->toBe(123456789012.34)
        ->code->toBe('007')
        ->amount->toBe('12.50')
        ->list->toBe(['a' => ['b' => 'ç']])
        ->level->toBe(Level::High)
        ->missing->toBeNull()
        ->and($record->at->toDateTimeString())->toBe('2026-12-01 10:30:00');
});

it('keeps the enums and dates of models given as rows', function () {
    $task = new class extends Task
    {
        protected $table = 'tasks';

        protected $casts = ['title' => Level::class];
    };
    $task->forceFill(['title' => 'high', 'created_at' => '2026-12-01 10:30:00'])->save();

    $record = Table::make('rows', $task->newQuery()->get())->query()->first();

    expect($record->title)->toBe(Level::High)
        ->and($record->created_at->toDateTimeString())->toBe('2026-12-01 10:30:00');
});

it('narrows rows by a filter', function (Filter $filter, string $operator, array $values, array $keys) {
    $component = rowTable(fn () => Table::make('fruits', fruits())->filters([$filter]))
        ->set('filters', [$filter->key => ['operator' => $operator, 'values' => $values]]);

    expect(shownKeys($component))->toBe($keys);
})->with([
    'value' => [fn () => Filter::make('name'), 'is', ['Çilek'], ['3']],
    'enum' => [fn () => Filter::make('level'), 'is', ['high'], ['3', '2']],
    'text without its case' => [fn () => Filter::make('name')->text(), 'starts', ['i'], ['2']],
    'number written as text' => [fn () => Filter::make('price')->number(), 'greater', ['9.6'], ['1', '2']],
    'equal number with other decimals' => [fn () => Filter::make('price')->number(), 'is', ['9.5'], ['3']],
    'boolean' => [fn () => Filter::make('fresh')->boolean(), 'is', ['no'], ['1']],
    'list' => [fn () => Filter::make('tags')->list(), 'is', ['sweet'], ['3']],
    'empty list' => [fn () => Filter::make('tags')->list(), 'empty', [], ['2']],
    'date written as text' => [fn () => Filter::make('picked')->date(), 'after', ['2026-12-01'], ['3', '2']],
    'empty text' => [fn () => Filter::make('note')->text(), 'empty', [], ['3', '1']],
]);

it('filters a date on the day the table shows it on', function () {
    $timezone = date_default_timezone_get();
    date_default_timezone_set('Europe/Istanbul');

    try {
        $component = rowTable(fn () => Table::make('rows', [['id' => 1, 'at' => '2026-12-01T22:30:00Z']])
            ->columns([Column::make('at')->date('Y-m-d')])
            ->filters([Filter::make('at')->date()]))
            ->set('filters', ['at' => ['operator' => 'on', 'values' => ['2026-12-02']]]);

        $component->assertSee('2026-12-02');
        expect(shownKeys($component))->toBe(['1']);
    } finally {
        date_default_timezone_set($timezone);
    }
});

it('offers the values in use as the options of a filter', function () {
    $table = Table::make('fruits', fruits())->filters([Filter::make('name'), Filter::make('tags')->list()]);

    expect($table->filterOptions('name'))->toBe(['Çilek' => 'Çilek', 'Elma' => 'Elma', 'İncir' => 'İncir'])
        ->and($table->filterOptions('tags'))->toBe(['red' => 'red', 'sweet' => 'sweet']);
});

it('finds text whatever the case of its letters', function (string $term, array $keys) {
    $component = rowTable(fn () => Table::make('rows', [
        ['id' => 1, 'name' => 'Çilek'],
        ['id' => 2, 'name' => 'ISPANAK'],
        ['id' => 3, 'name' => 'İncir'],
        ['id' => 4, 'name' => '50% (a_b)'],
    ])->searchable(['name']))->set('search', $term);

    expect(shownKeys($component))->toBe($keys);
})->with([
    ['çilek', ['1']],
    ['ÇİLEK', ['1']],
    ['ıspanak', ['2']],
    ['ispanak', ['2']],
    ['incir', ['3']],
    ['0% (', ['4']],
    ['a_b', ['4']],
    ['c%k', []],
]);

it('sorts text in the order of the locale', function () {
    app()->setLocale('tr');

    $component = rowTable(fn () => Table::make('rows', array_map(
        fn (string $name): array => ['id' => $name],
        ['zeytin', 'Şeftali', 'Çilek', 'Ispanak', 'incir', 'Dut', 'Ceviz', 'Salatalık'],
    ))->sorts([Sort::make('id')])->defaultSort('id'));

    expect(shownKeys($component))->toBe(['Ceviz', 'Çilek', 'Dut', 'Ispanak', 'incir', 'Salatalık', 'Şeftali', 'zeytin']);
});

it('sorts numbers written as text by their value', function () {
    $component = rowTable(fn () => Table::make('fruits', fruits())->sorts([Sort::make('price')])->defaultSort('price', 'desc'));

    expect(shownKeys($component))->toBe(['2', '1', '3']);
});

it('groups, counts and summarises rows', function () {
    $component = rowTable(fn () => Table::make('fruits', fruits())
        ->columns([Column::make('price')->number(2)->summarize('sum')])
        ->groups([Group::make('level')])
        ->defaultGroup('level'))->instance();

    expect($component->groupCounts)->toBe(['high' => 2, 'low' => 1])
        ->and($component->summaries)->toBe(['price' => '119.75']);
});

it('splits rows over pages', function () {
    $component = rowTable(fn () => Table::make('rows', array_map(fn (int $id): array => ['id' => $id], range(1, 25)))->perPageOptions([10]))
        ->call('setPage', 3);

    expect(shownKeys($component))->toBe(['21', '22', '23', '24', '25'])
        ->and($component->instance()->records->total())->toBe(25);
});

it('exports rows to a CSV file', function () {
    $component = rowTable(fn () => Table::make('fruits', fruits())->primaryColumn(Column::make('name'))->exportable())
        ->call('export')
        ->assertFileDownloaded();

    expect(base64_decode($component->effects['download']['content']))->toContain('Çilek', 'Elma', 'İncir');
});

it('renders a table without rows, with every part that reads a column', function () {
    rowTable(fn () => Table::make('rows', [])
        ->searchable(['name'])
        ->columns([Column::make('price')->money()->summarize('sum')])
        ->filters([Filter::make('level')])
        ->sorts([Sort::make('name')])
        ->groups([Group::make('level')])
        ->defaultGroup('level')
        ->emptyState('No fruit yet'))
        ->assertSee('No fruit yet');
});

it('does not read the rows while a lazy table shows its skeleton', function () {
    $reads = 0;

    $component = rowTable(function () use (&$reads) {
        return Table::make('rows', function () use (&$reads) {
            $reads++;

            return [['id' => 1, 'name' => 'Elma']];
        })->primaryColumn(Column::make('name'))->lazy();
    });

    expect($reads)->toBe(0);

    $component->call('loadTable')->assertSee('Elma');

    expect($reads)->toBe(1);
});

it('saves an edited cell with its callback, shows the new value and undoes it', function () {
    $rows = [1 => ['id' => 1, 'stock' => 5]];

    $component = rowTable(function () use (&$rows) {
        return Table::make('rows', fn () => $rows)->columns([
            Column::make('stock')->editable(using: function (Model $record, mixed $value) use (&$rows) {
                $rows[$record->getKey()]['stock'] = (int) $value;
            }),
        ]);
    })->call('updateCell', '1', 'stock', '8')->assertReturned(['error' => null, 'value' => '8']);

    expect($rows[1]['stock'])->toBe(8);

    $component->call('undoLast', session('data-table.undo.rows')['token']);

    expect($rows[1]['stock'])->toBe(5)
        ->and($component->instance()->records->first()->stock)->toBe(5);
});

it('edits the selected rows at once and undoes it', function () {
    $rows = [1 => ['id' => 1, 'stock' => 5], 2 => ['id' => 2, 'stock' => 6], 3 => ['id' => 3, 'stock' => 7]];

    $component = rowTable(function () use (&$rows) {
        return Table::make('rows', fn () => $rows)->bulkEdit()->columns([
            Column::make('stock')->editable(using: function (Model $record, mixed $value) use (&$rows) {
                $rows[$record->getKey()]['stock'] = (int) $value;
            }),
        ]);
    })->set('selected', ['1', '3'])->call('bulkEditRecords', 'stock', '9')->assertReturned(['error' => null]);

    expect(array_column($rows, 'stock'))->toBe([9, 6, 9]);

    $component->call('undoLast', session('data-table.undo.rows')['token']);

    expect(array_column($rows, 'stock'))->toBe([5, 6, 7]);
});

it('reads the rows again after an action and forgets a removed one', function () {
    $rows = ['a' => ['code' => 'a'], 'b' => ['code' => 'b'], 'c' => ['code' => 'c']];

    $component = rowTable(function () use (&$rows) {
        return Table::make('rows', fn () => $rows, recordKey: 'code')
            ->rowActions([RowAction::make('delete')->action(function (Model $record) use (&$rows) {
                unset($rows[$record->getKey()]);
            })])
            ->bulkActions([BulkAction::make('delete')->action(function (Builder $query) use (&$rows) {
                $rows = array_diff_key($rows, array_flip($query->pluck('code')->all()));

                return null;
            })]);
    })->set('selected', ['a', 'b'])->call('runRowAction', 'delete', 'a');

    expect(shownKeys($component))->toBe(['b', 'c'])
        ->and($component->get('selected'))->toBe(['b']);

    $component->call('runBulkAction', 'delete');

    expect(shownKeys($component))->toBe(['c']);
});

it('refuses to write to given rows, which would be lost', function (Closure $write) {
    $table = Table::make('rows', [['id' => 1, 'name' => 'Elma']]);

    expect(fn () => $write($table->query()))->toThrow(LogicException::class, 'would be lost')
        ->and($table->query()->first()->name)->toBe('Elma');
})->with([
    'query update' => [fn (Builder $query) => $query->update(['name' => 'Dut'])],
    'query delete' => [fn (Builder $query) => $query->delete()],
    'record update' => [fn (Builder $query) => $query->first()->update(['name' => 'Dut'])],
    'record delete' => [fn (Builder $query) => $query->first()->delete()],
]);

it('refuses a feature that needs a query', function (Closure $describe, string $message) {
    expect(fn () => $describe(Table::make('rows', [])))->toThrow(LogicException::class, $message);
})->with([
    'edit without a callback' => [fn (Table $table) => $table->columns([Column::make('stock')->editable()]), 'editable(using: ...)'],
    'relation filter' => [fn (Table $table) => $table->filters([Filter::make('category')->relation('category', 'name')]), 'filter "category"'],
    'relation sort' => [fn (Table $table) => $table->sorts([Sort::make('category')->relation('category', 'name')]), 'sort "category"'],
    'relation group' => [fn (Table $table) => $table->groups([Group::make('category')->orderByRelation('category', 'name')]), 'group "category"'],
    'related search' => [fn (Table $table) => $table->searchable(['category.name']), 'category.name'],
    'trash' => [fn (Table $table) => $table->withTrash(), 'withTrash()'],
]);

it('refuses rows it cannot tell apart or read', function (mixed $rows, string $message) {
    expect(fn () => Table::make('rows', fn () => $rows)->query())->toThrow(LogicException::class, $message);
})->with([
    'no key' => [[['name' => 'Elma']], 'recordKey'],
    'the same key twice' => [[['id' => 1], ['id' => 1]], 'more than one row has "1"'],
    'a row that is no array' => [['Elma'], 'not string'],
    'no rows at all' => [null, 'not null'],
]);

it('still reads the records of a query', function () {
    Task::create(['title' => 'Write report']);

    rowTable(fn () => Table::make('tasks', Task::query())->primaryColumn(Column::make('title')))->assertSee('Write report');
});
