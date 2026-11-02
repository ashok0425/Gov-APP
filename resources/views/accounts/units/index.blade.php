@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Units') }}</h1>
            <div class="lg-sub">{{ __('The units this office counts its products and items in') }}</div>
        </div>
        @can('stock:create')
            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addUnitModal"><i class="fas fa-plus"></i> {{ __('Add unit') }}</button>
        @endcan
    </div>

    <div class="lg-card">
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr><th>{{ __('Unit') }}</th><th class="num">{{ __('Products') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($units as $unit)
                    <tr>
                        <td>{{ $unit->name }}</td>
                        <td class="num">{{ $unit->products }}</td>
                        <td class="text-right" style="white-space:nowrap">
                            @can('stock:edit')
                                <button type="button" class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#editUnit{{ $unit->id }}" title="{{ __('Edit') }}"><i class="fas fa-edit"></i></button>
                            @endcan
                            @can('stock:delete')
                                @if ($unit->uses === 0)
                                    <form method="POST" action="{{ route('accounts.units.destroy', $unit) }}" class="d-inline" onsubmit="return confirm({{ json_encode(__('Delete :name?', ['name' => $unit->name])) }})">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" title="{{ __('Delete') }}"><i class="fas fa-trash"></i></button>
                                    </form>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-center text-muted py-4">{{ __('No units yet') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="lg-notice">{{ __('Renaming a unit renames it on every product using it. A unit in use cannot be deleted.') }}</div>
</div>

@can('stock:create')
<x-acc-modal id="addUnitModal" :title="__('Add unit')" :action="route('accounts.units.store')">
    <label class="form-label">{{ __('Name') }}</label>
    <input type="text" name="unit_name" class="form-control" required maxlength="30" value="{{ old('_modal') === 'addUnitModal' ? old('unit_name') : '' }}">
</x-acc-modal>
@endcan
@can('stock:edit')
    @foreach ($units as $unit)
        <x-acc-modal :id="'editUnit'.$unit->id" :title="__('Edit :name', ['name' => $unit->name])" :action="route('accounts.units.update', $unit)" method="PUT">
            <label class="form-label">{{ __('Name') }}</label>
            <input type="text" name="unit_name" class="form-control" required maxlength="30" value="{{ old('_modal') === 'editUnit'.$unit->id ? old('unit_name') : $unit->name }}">
        </x-acc-modal>
    @endforeach
@endcan
@endsection
