@extends('layout.master')
@section('main-content')
    <div class="card">
        <div class="card-header d-flex justify-content-between bg-dark">
            <div>
                <h5 class="card-title text-white">{{ __('Add New Post') }}</h5>
            </div>
        </div>
        <div class="card-body">
            <form
                action="{{ route('blogs.store') }}"
                method="POST"
                enctype="multipart/form-data"
            >
                @csrf

                <div class="row">
                    <div class="mb-3 col-md-4">
                        <label class="form-label">{{ __('Title') }}</label>
                        <input
                            type="text"
                            name="title"
                            class="form-control"
                            placeholder="{{ __('Post title') }}"
                            value="{{ old('title') }}"
                            required
                        />
                    </div>

                    @include('partials.category-cascade', [
                        'categoryTree' => $categoryTree,
                        'labels' => \App\Models\Category::POST_LEVEL_NAMES,
                        'required' => true,
                        'columns' => 3,
                    ])

                    <div class="form-group col-md-4 mb-3">
                        <label for="status">{{ __('Post Status') }}</label>
                        <select name="status" id="status" class="form-control">
                            <option value="1" {{old('status') == 1 ? 'selected' : '' }}>{{ __('Publish') }}</option>
                            <option value="0" {{ old('status')  == 0 ? 'selected' : '' }}>{{ __('Draft') }}</option>
                        </select>
                    </div>

                    <div class="form-group col-md-4 mb-3 d-flex align-items-end">
                        <label class="d-flex align-items-center">
                            <input type="hidden" name="is_breaking" value="0">
                            <input type="checkbox" name="is_breaking" value="1" style="transform: scale(1.5)"
                                {{ old('is_breaking') ? 'checked' : '' }}>
                            <span class="mx-3">
                                {{ __('Breaking news') }}
                                <small class="text-info d-block">{{ __('(show in the home page carousel)') }}</small>
                            </span>
                        </label>
                    </div>


                     <div class="mb-3 col-md-6">
                        <label class="form-label">{{ __('Thumbnail') }} <small class="text-info">{{ __('(square works best — shows at 60×60 in lists)') }}</small></label>
                        <div class="file-upload-wrapper" data-text="{{ __('Select your file!') }}">
                            <input
                                name="thumbnail"
                                type="file"
                                class="file-upload-field"
                                value=""

                            />
                        </div>
                    </div>

                    {{--<div class="mb-3 col-md-6">
                        <label class="form-label">Cover Photo (optional)</label>
                        <div class="file-upload-wrapper" data-text="{{ __('Select your file!') }}">
                            <input
                                name="cover"
                                type="file"
                                class="file-upload-field"
                                value=""
                            />
                        </div>
                    </div> --}}

                    <div class="mb-3 col-md-12">
                        <label class="form-label">{{ __('Short Description') }}</label>
                        <textarea
                            type="text"
                            name="short_description"
                            class="form-control"
                            placeholder="{{ __('Post Detail') }}"
                            style="padding: 0;margin:0"
                            required

                        >
                          {{ old('short_description') }}
                      </textarea
                        >
                    </div>

                    <div class="mb-3 col-md-12  px-5">
                        <label class="form-label">{{ __('Long Description') }}</label>
                        <textarea
                            type="text"
                            name="long_description"
                            id="summernote"
                            class="form-control"
                            placeholder="{{ __('Post Description') }}"
                            required
                        >
{{ old('long_description') }}
                      </textarea
                        >
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    @include('partials.select2-assets')
    @include('partials.category-cascade-script')
@endpush
