@extends('layout.master')
@section('main-content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center bg-dark">
        <h5 class="card-title text-white mb-0">
            {{ $category->exists ? __('Edit Category') : ($category->type === 'income' ? __('Add Sales Category') : __('Add Purchase Category')) }}
        </h5>
        <a href="{{ route('accounts.categories.index', ['type' => $category->type]) }}" class="btn btn-info btn-sm">{{ __('Back') }}</a>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ $category->exists ? route('accounts.categories.update', $category) : route('accounts.categories.store') }}">
            @csrf
            @if ($category->exists) @method('PUT') @endif
            <input type="hidden" name="type" value="{{ $category->type }}">

            <div class="row">
                <div class="mb-3 col-md-6">
                    <label class="form-label">{{ __('Name') }}</label>
                    <input type="text" name="name" class="form-control" required value="{{ old('name', $category->name) }}"
                           placeholder="{{ $category->type === 'income' ? __('e.g. Tuition fees, Sales, Consultation') : __('e.g. Salaries, Rent, Utilities') }}">
                </div>
                <div class="mb-3 col-md-3">
                    <label class="form-label">{{ __('Status') }}</label>
                    <select name="status" class="form-control">
                        <option value="1" @selected(old('status', $category->status) == 1)>{{ __('Active') }}</option>
                        <option value="0" @selected(old('status', $category->status) == 0)>{{ __('Inactive') }}</option>
                    </select>
                </div>
                <div class="mb-3 col-md-9">
                    <label class="form-label">{{ __('Description') }} <small class="text-info">({{ __('optional') }})</small></label>
                    <input type="text" name="description" class="form-control" value="{{ old('description', $category->description) }}">
                </div>
            </div>

            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            @unless ($category->exists)
                <button type="submit" name="after" value="item" class="btn btn-outline-primary">{{ __('Save and add items') }}</button>
            @endunless
        </form>
    </div>
</div>
@endsection
