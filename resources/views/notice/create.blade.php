@extends('layout.master')
@section('main-content')
    <div class="card">
        <div class="card-header d-flex justify-content-between bg-dark">
            <div>
                <h5 class="card-title text-white">{{ __('Add Notification') }}</h5>
            </div>
            <div>
                <a href="{{ route('notices.index') }}" class="btn btn-info btn-sm">{{ __('Back') }}</a>
            </div>
        </div>

        <div class="card-body">
            <form action="{{ route('notices.store') }}" method="POST" enctype="multipart/form-data">
                @csrf

                <div class="row">
                    <div class="mb-3 col-md-8">
                        <label class="form-label">{{ __('Title') }}</label>
                        <input type="text" name="title" class="form-control" placeholder="{{ __('notification title') }}"
                               value="{{ old('title') }}" required>
                    </div>

                    <div class="mb-3 col-md-4">
                        <label class="form-label">{{ __('Send On') }} <small class="text-info">{{ __('(optional)') }}</small></label>
                        <input type="datetime-local" name="published_at" class="form-control"
                               value="{{ old('published_at') }}">
                        <small class="text-muted">{{ __('Leave empty to send it now.') }}</small>
                    </div>

                    <div class="mb-3 col-md-12">
                        <label class="form-label">{{ __('Short Description') }}</label>
                        <input type="text" name="short_description" class="form-control"
                               placeholder="{{ __('the one line the app shows in the list') }}"
                               value="{{ old('short_description') }}">
                    </div>

                    <div class="mb-3 col-md-6">
                        <label class="form-label">{{ __('Link') }} <small class="text-info">{{ __('(optional)') }}</small></label>
                        <input type="url" name="link" class="form-control" placeholder="https://..."
                               value="{{ old('link') }}">
                    </div>

                    <div class="mb-3 col-md-3">
                        <label class="form-label">{{ __('Status') }}</label>
                        <select name="status" class="form-control form-select">
                            <option value="1" {{ old('status', 1) == 1 ? 'selected' : '' }}>{{ __('Published') }}</option>
                            <option value="0" {{ old('status', 1) == 0 ? 'selected' : '' }}>{{ __('Draft') }}</option>
                        </select>
                    </div>

                    <div class="mb-3 col-md-3">
                        <label class="form-label">{{ __('Image') }} <small class="text-info">{{ __('(optional)') }}</small></label>
                        <div class="file-upload-wrapper" data-text="{{ __('Select your file!') }}">
                            <input name="thumbnail" type="file" class="file-upload-field">
                        </div>
                    </div>

                    <div class="mb-3 col-md-12 px-5">
                        <label class="form-label">{{ __('Description') }}</label>
                        <textarea name="description" id="summernote" class="form-control"
                                  placeholder="{{ __('notification detail') }}">{{ old('description') }}</textarea>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </form>
        </div>
    </div>
@endsection
