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
        {{-- The "All" tab is selected before the view's tab goes, so the tabs are never left without one. --}}
        <flux:button size="sm" variant="danger" x-on:click="$wire.$el.querySelector('ui-tab-group')?.selectPanel('view-tab-all')" wire:click="deleteView">{{ __('Delete view') }}</flux:button>
    </div>
</flux:modal>

{{-- Confirmation shared by every header, bulk and row action that asks for one --}}
<flux:modal name="data-table-confirm" :closable="false" class="w-full max-w-md p-0!">
    <div class="{{ $header }}">
        <flux:heading x-text="pending.title"></flux:heading>

        <flux:modal.close>
            <flux:button icon:variant="outline" variant="ghost" size="xs" icon="x-mark" aria-label="{{ __('Close') }}" />
        </flux:modal.close>
    </div>

    <div class="{{ $body }}">
        <span x-show="pending.record === null && pending.scope !== 'header'"><span x-text="count"></span> {{ __('selected.') }}</span>
        <span x-show="pending.record !== null" class="font-semibold" x-text="pending.recordTitle + '.'"></span>
        <span x-text="pending.message"></span>
    </div>

    <div class="{{ $footer }}">
        <flux:modal.close><flux:button variant="filled" size="sm">{{ __('Cancel') }}</flux:button></flux:modal.close>
        <flux:button size="sm" variant="danger" x-on:click="confirmPending()">{{ __('Confirm') }}</flux:button>
    </div>
</flux:modal>

{{-- Setting one editable column of every selected record to the same value --}}
@php($bulkEditColumns = $livewire->dataTable->bulkEditColumns())

@if ($bulkEditColumns !== [])
    @php($bulkEditFields = array_values(array_map(fn ($column) => [
        'key' => $column->key,
        'type' => $column->editOptions !== null ? 'select' : ($column->editsNumber() ? 'number' : 'text'),
        'options' => collect($column->editOptions ?? [])->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->values()->all(),
    ], $bulkEditColumns)))

    <flux:modal name="data-table-bulk-edit" :closable="false" class="w-full max-w-md p-0!">
        <form
            x-data="{
                fields: {{ Js::from($bulkEditFields) }},
                column: {{ Js::from($bulkEditFields[0]['key']) }},
                value: '',
                error: '',
                isSaving: false,
                get field() { return this.fields.find((field) => field.key === this.column) },
                async save() {
                    this.isSaving = true;
                    const result = await $wire.bulkEditRecords(this.column, String(this.value ?? ''));
                    this.isSaving = false;
                    this.error = result?.error ?? '';

                    if (! this.error) {
                        this.value = '';
                    }
                },
            }"
            x-effect="column; value = field.type === 'select' ? field.options[0]?.value ?? '' : ''; error = ''"
            x-on:submit.prevent="save()"
        >
            <div class="{{ $header }}">
                <flux:heading>{{ __('Edit selected') }}</flux:heading>

                <flux:modal.close>
                    <flux:button icon:variant="outline" variant="ghost" size="xs" icon="x-mark" aria-label="{{ __('Close') }}" />
                </flux:modal.close>
            </div>

            <div class="{{ $body }} flex flex-col gap-3">
                <p><span x-text="count"></span> {{ __('selected.') }}</p>

                <flux:field>
                    <flux:label>{{ __('Field') }}</flux:label>

                    <flux:select size="sm" x-model="column">
                        @foreach ($bulkEditColumns as $column)
                            <flux:select.option value="{{ $column->key }}">{{ $column->label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Value') }}</flux:label>

                    {{-- One control per column, of which only the chosen column's exists at a time. --}}
                    @foreach ($bulkEditColumns as $column)
                        <template x-if="column === {{ Js::from($column->key) }}">
                            @if ($column->editOptions !== null)
                                <flux:select size="sm" x-model="value">
                                    @foreach ($column->editOptions as $optionValue => $optionLabel)
                                        <flux:select.option value="{{ $optionValue }}">{{ $optionLabel }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            @else
                                <flux:input size="sm" x-model="value" :type="$column->editsNumber() ? 'number' : 'text'" step="any" autocomplete="off" />
                            @endif
                        </template>
                    @endforeach
                </flux:field>

                <flux:callout variant="danger" icon="exclamation-triangle" x-show="error" x-cloak>
                    <flux:callout.text x-text="error" />
                </flux:callout>
            </div>

            <div class="{{ $footer }}">
                <flux:modal.close><flux:button variant="filled" size="sm">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button size="sm" variant="primary" type="submit" :loading="false" x-bind:disabled="isSaving">{{ __('Apply') }}</flux:button>
            </div>
        </form>
    </flux:modal>
@endif

{{-- The form an action asks to be filled in before it runs. Its fields are drawn once the action is known. --}}
@php($formScope = $livewire->actionForm['scope'] ?? '')
@php($formAction = match ($formScope) {
    'bulk' => $livewire->dataTable->bulkActions[$livewire->actionForm['key']] ?? null,
    'row' => $livewire->dataTable->rowActions[$livewire->actionForm['key']] ?? null,
    default => null,
})
@php($formRecord = $formScope === 'row' ? $livewire->records->getCollection()->first(fn ($record) => (string) $record->getKey() === $livewire->actionForm['record']) : null)

<flux:modal name="data-table-action-form" :closable="false" class="w-full max-w-md p-0!">
    @if ($formAction?->hasForm())
        <form wire:submit="submitActionForm" wire:key="action-form-{{ $formScope }}-{{ $formAction->key }}-{{ $livewire->actionForm['record'] }}">
            <div class="{{ $header }}">
                <flux:heading>{{ $formAction->label }}</flux:heading>

                <flux:modal.close>
                    <flux:button icon:variant="outline" variant="ghost" size="xs" icon="x-mark" aria-label="{{ __('Close') }}" />
                </flux:modal.close>
            </div>

            <div class="{{ $body }} flex flex-col gap-3">
                @if ($formScope === 'bulk')
                    <p><span x-text="count"></span> {{ __('selected.') }}</p>
                @elseif ($formRecord)
                    <p class="font-semibold">{{ $livewire->dataTable->primaryColumn->value($formRecord) }}</p>
                @endif

                @foreach ($formAction->fields as $field)
                    @php($model = 'actionData.'.$field->key)

                    @switch($field->type)
                        @case('textarea')
                            <flux:textarea wire:key="field-{{ $field->key }}" wire:model="{{ $model }}" :label="$field->label" :placeholder="$field->placeholder" rows="3" />
                            @break

                        @case('select')
                            <flux:select wire:key="field-{{ $field->key }}" size="sm" wire:model="{{ $model }}" :label="$field->label" :placeholder="$field->placeholder ?? __('Choose...')">
                                @foreach ($field->resolveOptions() as $optionValue => $optionLabel)
                                    <flux:select.option value="{{ $optionValue }}">{{ $optionLabel }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            @break

                        @case('checkbox')
                            <flux:checkbox wire:key="field-{{ $field->key }}" wire:model="{{ $model }}" :label="$field->label" />
                            @break

                        @default
                            <flux:input
                                wire:key="field-{{ $field->key }}"
                                size="sm"
                                wire:model="{{ $model }}"
                                :type="$field->type"
                                :label="$field->label"
                                :placeholder="$field->placeholder"
                                step="any"
                                autocomplete="off"
                            />
                    @endswitch
                @endforeach
            </div>

            <div class="{{ $footer }}">
                <flux:modal.close><flux:button variant="filled" size="sm">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button size="sm" variant="primary" type="submit">{{ __('Apply') }}</flux:button>
            </div>
        </form>
    @endif
</flux:modal>
