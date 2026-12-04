@extends('layout.master')

@section('main-content')
        <div class="card">
            <div class="card-header d-flex justify-content-between bg-dark">
                <div>
                    <h5 class="card-title text-white">{{ __('Add New User') }}</h5>
                </div>
                <div>

                </div>
            </div>
                <div class="card-body">
                    <form action="{{ route('access.store') }}" method="POST" id="form" data-parsley-validate="">
                        @csrf

                        <div class="row align-items-center">
                            <div class="col-md-4 mb-3">
                                <div class="form-group">
                                    <label class="col-form-label">{{ __('Enter name') }} <span class="text-danger">*</span></label>
                                    <div class="">
                                        <input type="text" value="{{ old('name') }}" class="form-control"
                                            name="name">

                                        @error('name')
                                            <span class="error-msg">{{ $message }}</span>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-4 mb-3">
                                <div class="form-group">
                                    <label class="col-form-label">{{ __('Enter email') }} <span class="text-danger">*</span></label>
                                    <div class="">
                                        <input type="text" value="{{ old('email') }}" class="form-control"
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
                                        <input type="number" value="{{ old('phone') }}" class="form-control"
                                            name="phone">

                                        @error('phone')
                                            <span class="error-msg">{{ $message }}</span>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                        <div class="form-group col-md-4 mb-3">
                            <label class="col-form-label">{{ __('Enter password') }} <span class="text-danger">*</span></label>
                            <div class="">
                                <input type="text" value="{{ old('password') }}" class="form-control" name="password">

                                @error('password')
                                    <span class="error-msg">{{ $message }}</span>
                                @enderror
                            </div>
                        </div>

                        @unless (Auth::user()->office_id)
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
                        @endunless

                        @can('do:anything')
                    <div class="mb-3 col-md-3">
                        <label class="form-label">{{ __('Status') }}</label>
                        <select name="status" id="" class="form-control form-select">
                            <option value="1" {{old('status')==1?'selected':''}}>{{ __('Publish') }}</option>
                            <option value="0" {{old('status')==0?'selected':''}}>{{ __('Draft') }}</option>
                        </select>
                    </div>

                       <div class="form-group col-md-3 mb-3 mb-3">
                        <label><input  name="role" type="radio" style="transform: scale(2)" value="1"><span class="mx-3">{{ __('Super Admin') }}</span></label>
                    </div>

                       <div class="form-group col-md-3 mb-3 mb-3">
                        <label><input name="role" type="radio" style="transform: scale(2)" value="2"><span class="mx-3">{{ __('Admin') }}</span></label>
                    </div>
                    @endcan

                </div>

                        <div class="form-group">
                            <label class="col-form-label"><h3>{{ __('Permissions') }}</h3></label>
                            @include('offices.permission-grid', [
                                'rows' => \App\Http\Controllers\ManageAccessController::ROWS,
                                'existing' => $permissions->pluck('name'),
                                'granted' => old('permissions', []),
                                'key' => 'acc',
                            ])
                        </div>

                        <button class="btn btn-primary mt-4">{{ __('Save') }}</button>
                    </form>
                </div>
            </div>
@endsection

@push('scripts')
    @include('partials.select2-assets')
    @include('partials.category-access-picker-script')
@endpush
