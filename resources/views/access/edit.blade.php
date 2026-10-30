@extends('layout.master')
@section('main-content')
    <div class="d-flex flex-column-fluid">
        <div class="container">
            <div class="card card-custom">
                <div class="card-header d-flex justify-content-between bg-dark">
                    <div>
                        <h5 class="card-title text-white">{{ __('Edit User') }}</h5>
                    </div>
                    <div>

                    </div>
                </div>
                <div class="card-body">
                    <form action="{{ route('access.update', ['id' => $user->id]) }}" method="POST" id="form"
                        data-parsley-validate="">
                        @csrf

                        <div class="row">
                            <div class="col-4">
                                <div class="form-group">
                                    <label class="col-form-label">{{ __('Enter name') }} <span class="text-danger">*</span></label>
                                    <div class="">
                                        <input type="text" value="{{ old('name', $user->name) }}" class="form-control"
                                            name="name">

                                        @error('name')
                                            <span class="error-msg">{{ $message }}</span>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="col-4">
                                <div class="form-group">
                                    <label class="col-form-label">{{ __('Enter email') }} <span class="text-danger">*</span></label>
                                    <div class="">
                                        <input type="text" value="{{ old('email', $user->email) }}" class="form-control"
                                            name="email">

                                        @error('email')
                                            <span class="error-msg">{{ $message }}</span>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="form-group">
                                    <label class="col-form-label">{{ __('Enter Phone') }} <span class="text-danger">*</span></label>
                                    <div class="">
                                        <input type="number" value="{{ old('phone', $user->phone) }}" class="form-control"
                                            name="phone">

                                        @error('phone')
                                            <span class="error-msg">{{ $message }}</span>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            @can('do:anything')
                                <div class="form-group col-md-4 mb-3">
                                    <label class="col-form-label">{{ __('Enter password') }} </label>
                                    <div class="">
                                        <input type="text" value="{{ old('password') }}" class="form-control"
                                            name="password">

                                        @error('password')
                                            <span class="error-msg">{{ $message }}</span>
                                        @enderror
                                    </div>
                                </div>
                                <div class="form-group col-md-4 mb-3">
                                    <label for="status">{{ __('Status') }}</label>
                                    <select name="status" id="status" class="form-control form-select">
                                        <option value="1" {{ $user->status == 1 ? 'selected' : '' }}>{{ __('Publish') }}</option>
                                        <option value="0" {{ $user->status == 0 ? 'selected' : '' }}>{{ __('Draft') }}</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-4 mb-3">
                                    <label for="office_id">{{ __('Office') }}</label>
                                    <select name="office_id" id="office_id" class="form-control form-select">
                                        <option value="">{{ __('None (website staff)') }}</option>
                                        @foreach ($offices as $office)
                                            <option value="{{ $office->id }}" @selected(old('office_id', $user->office_id) == $office->id)>{{ $office->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="form-group col-md-3 mb-3 mb-3">
                                    <label><input {{ $user->role == 1 ? 'checked' : '' }} name="role" type="radio"
                                            style="transform: scale(2)" value="1"><span class="mx-3">{{ __('Super Admin') }}</span></label>
                                </div>

                                <div class="form-group col-md-3 mb-3 mb-3">
                                    <label><input {{ $user->role == 2 ? 'checked' : '' }} name="role" type="radio"
                                            style="transform: scale(2)" value="2"><span class="mx-3">{{ __('Admin') }}</span></label>
                                </div>
                            </div>
                        @endcan


                        @unless (Auth::user()->office_id)
                        <div class="row">
                        <div class="col-12">
                            <h5 class="mt-2">{{ __('Category access') }}</h5>
                            <p class="text-muted small mb-2">
                                {{ __('Pin this employee to any number of categories, subcategories, children or grandchildren — they will only see and add posts under those. Leave empty to allow the whole menu.') }}
                            </p>
                            @error('category')
                                <span class="error-msg d-block mb-2">{{ $message }}</span>
                            @enderror
                        </div>
                        @include('partials.category-access-picker', [
                            'categoryTree' => $categoryTree,
                            'selectedLevels' => $selectedLevels ?? [],
                            'columns' => 3,
                        ])
                        </div>
                        @endunless

                        <div class="form-group">
                            <label class="col-form-label">
                                <h3>{{ __('Permissions') }} <span class="text-danger">*</span></h3>
                            </label>
                            @foreach ($permissionMap as $key => $permission)
                                <h5 class="mt-3">{{ Str::headline(Str::replace('_', ' ', $key)) }}</h5>

                                <div class="row">
                                    @foreach ($permission as $item)
                                        <div class="col-md-4">
                                            <label class="d-flex align-items-center">
                                                <input type="checkbox" value="{{ $item }}" name="permissions[]"
                                                    @if (in_array($item, $user->permissions->pluck('name')->toArray())) checked @endif>
                                                <span class="pl-1">
                                                    @if (str_contains($item, 'others:'))
                                                        {{ Str::headline(Str::replace('others:', ' ', $item)) }}
                                                    @else
                                                        {{ Str::headline(Str::replace(':', ' ', $item)) }}
                                                    @endif

                                                </span></label>

                                        </div>
                                    @endforeach
                                </div>
                            @endforeach

                        </div>
                        <div>
                            <button class="btn btn-primary mt-3">{{ __('Save') }}</button>
                        </div>


                </div>
            </div>


            </form>
        </div>
    </div>
    </div>
    </div>
@endsection

@push('scripts')
    @include('partials.select2-assets')
    @include('partials.category-access-picker-script')
@endpush
