@props(['livewire'])

@php
    $currentViewLabel = $livewire->viewLabels[$livewire->view] ?? $livewire->viewLabels['all'];
    $header = 'flex items-center justify-between gap-4 border-b border-zinc-200 px-4 py-3 dark:border-zinc-700';
    $body = 'p-4 text-[13px] text-zinc-900 dark:text-zinc-100';
    $footer = 'flex justify-end gap-2 border-t border-zinc-200 px-4 py-3 dark:border-zinc-700';
@endphp

@foreach ([
    'data-table-save-view' => [__('Save view as'), 'saveViewAs'],
    'data-table-rename-view' => [__('Rename view'), 'renameView'],
] as $name => [$title, $action])
    <flux:modal :name="$name" :closable="false" class="w-full max-w-md p-0!">
        <div class="{{ $header }}">
            <flux:heading>{{ $title }}</flux:heading>

            <flux:modal.close>
                <flux:button icon:variant="outline" variant="ghost" size="xs" icon="x-mark" aria-label="{{ __('Close') }}" />
            </flux:modal.close>
        </div>

        <form wire:submit="{{ $action }}">
            <div class="{{ $body }}">
                <flux:input size="sm" :label="__('View name')" wire:model="viewName" maxlength="40" autofocus />
            </div>

            <div class="{{ $footer }}">
                <flux:modal.close><flux:button variant="filled" size="sm">{{ __('Discard') }}</flux:button></flux:modal.close>
                <flux:button size="sm" variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
@endforeach

<flux:modal name="data-table-delete-view" :closable="false" class="w-full max-w-md p-0!">
    <div class="{{ $header }}">
        <flux:heading>{{ __('Delete view?') }}</flux:heading>

        <flux:modal.close>
            <flux:button icon:variant="outline" variant="ghost" size="xs" icon="x-mark" aria-label="{{ __('Close') }}" />
        </flux:modal.close>
    </div>

    <div class="{{ $body }}">
        {{ __('This can\'t be undone. The ":name" view will no longer be available.', ['name' => $currentViewLabel]) }}
    </div>

    <div class="{{ $footer }}">
        <flux:modal.close><flux:button variant="filled" size="sm">{{ __('Cancel') }}</flux:button></flux:modal.close>
        <flux:button size="sm" variant="danger" wire:click="deleteView">{{ __('Delete view') }}</flux:button>
    </div>
</flux:modal>

{{-- Confirmation shared by every bulk and row action that asks for one --}}
<flux:modal name="data-table-confirm" :closable="false" class="w-full max-w-md p-0!">
    <div class="{{ $header }}">
        <flux:heading x-text="pending.title"></flux:heading>

        <flux:modal.close>
            <flux:button icon:variant="outline" variant="ghost" size="xs" icon="x-mark" aria-label="{{ __('Close') }}" />
        </flux:modal.close>
    </div>

    <div class="{{ $body }}">
        <span x-show="pending.record === null"><span x-text="count"></span> {{ __('selected.') }}</span>
        <span x-show="pending.record !== null" class="font-semibold" x-text="pending.recordTitle + '.'"></span>
        <span x-text="pending.message"></span>
    </div>

    <div class="{{ $footer }}">
        <flux:modal.close><flux:button variant="filled" size="sm">{{ __('Cancel') }}</flux:button></flux:modal.close>
        <flux:button size="sm" variant="danger" x-on:click="confirmPending()">{{ __('Confirm') }}</flux:button>
    </div>
</flux:modal>
