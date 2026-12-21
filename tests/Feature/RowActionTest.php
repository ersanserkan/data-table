<?php

use Dom\Element;
use Dom\HTMLDocument;
use ErsanSerkan\DataTable\RowAction;
use ErsanSerkan\DataTable\Tests\Fixtures\Task;
use ErsanSerkan\DataTable\Tests\Fixtures\TaskTable;
use Livewire\Livewire;

beforeEach(function () {
    Task::create(['title' => 'Write report']);
});

afterEach(function () {
    TaskTable::$rowActionsUsing = null;
});

/**
 * Render the task table with the given row actions and return the actions cell of its first row.
 *
 * @param  list<RowAction>  $rowActions
 */
function renderActionsCell(array $rowActions): Element
{
    TaskTable::$rowActionsUsing = fn () => $rowActions;

    $html = Livewire::test(TaskTable::class)->html();
    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);

    return $document->querySelector('tbody tr.group td:last-child');
}

function inlineButton(Element $cell, string $label): ?Element
{
    return $cell->querySelector('button[aria-label="'.$label.': Write report"]');
}

it('renders a coloured inline action as a filled button of that colour', function () {
    $cell = renderActionsCell([
        RowAction::make('complete')->icon('check')->inline()->color('green'),
    ]);

    $button = inlineButton($cell, 'Complete');

    expect($button->className)
        ->toContain('bg-[var(--color-accent)]')
        ->toContain('[--color-accent:var(--color-green-600)]');
});

it('writes the label beside the icon when the label is shown', function () {
    $cell = renderActionsCell([
        RowAction::make('complete')->label('Tamamla')->icon('check')->inline()->showLabel(),
    ]);

    $button = inlineButton($cell, 'Tamamla');

    expect(trim($button->textContent))->toBe('Tamamla')
        ->and($button->querySelector('[data-slot="icon"], svg'))->not->toBeNull();
});

it('renders a dangerous inline action with its label as a red button', function () {
    $cell = renderActionsCell([
        RowAction::make('cancel')->label('İptal')->icon('x-mark')->inline()->danger()->showLabel(),
    ]);

    expect(inlineButton($cell, 'İptal')->className)->toContain('bg-red-500');
});

it('keeps a dangerous inline icon button plain when it has no colour or label', function () {
    $cell = renderActionsCell([
        RowAction::make('delete')->icon('trash')->inline()->danger(),
    ]);

    $button = inlineButton($cell, 'Delete');

    expect($button->className)->not->toContain('bg-red-500')
        ->and(trim($button->textContent))->toBe('');
});

it('lets a colour win over danger on an inline button', function () {
    $cell = renderActionsCell([
        RowAction::make('cancel')->icon('x-mark')->inline()->danger()->color('amber')->showLabel(),
    ]);

    expect(inlineButton($cell, 'Cancel')->className)
        ->toContain('[--color-accent:var(--color-amber-400)]')
        ->not->toContain('bg-red-500');
});

it('shows plain inline buttons only while the row is hovered', function () {
    $cell = renderActionsCell([
        RowAction::make('archive')->icon('archive-box')->inline(),
        RowAction::make('duplicate')->icon('document-duplicate'),
    ]);

    $wrapper = $cell->firstElementChild;

    expect($wrapper->className)->toContain('opacity-0 group-hover:opacity-100')
        ->and($cell->className)->toContain('w-10')
        ->and($cell->querySelector('[data-reveals-on-row-hover]'))->toBeNull();
});

it('keeps coloured and labelled buttons shown and hides the plain ones beside them until hover', function () {
    $cell = renderActionsCell([
        RowAction::make('complete')->icon('check')->inline()->color('green'),
        RowAction::make('cancel')->icon('x-mark')->inline()->showLabel(),
        RowAction::make('archive')->icon('archive-box')->inline(),
        RowAction::make('duplicate')->icon('document-duplicate'),
    ]);

    expect($cell->firstElementChild->className)->not->toContain('opacity-0')
        ->and($cell->className)->toContain('w-px')->not->toContain('w-10')
        ->and(inlineButton($cell, 'Complete')->hasAttribute('data-reveals-on-row-hover'))->toBeFalse()
        ->and(inlineButton($cell, 'Cancel')->hasAttribute('data-reveals-on-row-hover'))->toBeFalse()
        ->and(inlineButton($cell, 'Archive')->hasAttribute('data-reveals-on-row-hover'))->toBeTrue()
        ->and($cell->querySelector('ui-dropdown')->hasAttribute('data-reveals-on-row-hover'))->toBeTrue();
});

it('keeps the data the script needs to run a coloured action', function () {
    $cell = renderActionsCell([
        RowAction::make('complete')
            ->icon('check')
            ->inline()
            ->color('green')
            ->showLabel()
            ->confirm('Complete task?', 'It is marked as done.')
            ->action(fn () => null),
    ]);

    $button = inlineButton($cell, 'Complete');

    expect($button->getAttribute('data-key'))->toBe('complete')
        ->and($button->getAttribute('data-record'))->toBe((string) Task::first()->getKey())
        ->and($button->getAttribute('data-record-title'))->toBe('Write report')
        ->and($button->getAttribute('data-confirm-title'))->toBe('Complete task?')
        ->and($button->getAttribute('data-confirm-message'))->toBe('It is marked as done.')
        ->and($button->getAttribute('x-on:click'))->toBe('runAction($el)');
});

it('links a coloured action that has a url', function () {
    $cell = renderActionsCell([
        RowAction::make('open')->icon('arrow-top-right-on-square')->inline()->color('blue')->showLabel()
            ->url(fn (Task $task) => "/tasks/{$task->getKey()}"),
    ]);

    $link = $cell->querySelector('a[aria-label="Open: Write report"]');

    expect($link->getAttribute('href'))->toBe('/tasks/'.Task::first()->getKey());
});

it('leaves out a coloured action that is not visible for the record', function () {
    $cell = renderActionsCell([
        RowAction::make('complete')->icon('check')->inline()->color('green')->visible(fn () => false),
        RowAction::make('archive')->icon('archive-box')->inline(),
    ]);

    expect(inlineButton($cell, 'Complete'))->toBeNull()
        ->and($cell->firstElementChild->className)->toContain('opacity-0 group-hover:opacity-100');
});

it('ignores the colour of an action in the menu', function () {
    $cell = renderActionsCell([
        RowAction::make('flag')->icon('flag')->color('red'),
    ]);

    $item = $cell->querySelector('[data-key="flag"]');

    expect($item->className)->not->toContain('--color-accent')
        ->and($cell->firstElementChild->className)->toContain('opacity-0');
});
