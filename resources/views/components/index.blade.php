@props(['livewire' => null])

@php
    // The table lives inside a Livewire component that uses the WithDataTable trait.
    $livewire ??= $__env->shared('__livewire');
    $table = $livewire->dataTable;
@endphp

{{-- A lazy table first draws a skeleton without running any query, then asks for the real table. --}}
@if ($table->isLazy && ! $livewire->isReady)
    <x-data-table.skeleton :$livewire :$table :attributes="$attributes" />
@else
    <x-data-table.table :$livewire :attributes="$attributes" />
@endif
