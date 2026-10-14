@extends('layout.master')
@section('main-content')
    <div class="card">
        <div class="card-header d-flex justify-content-between bg-dark">
            <div>
                <h5 class="card-title text-white">{{ __('Edit Notification') }}</h5>
            </div>
            <div>
                <a href="{{ route('notices.index') }}" class="btn btn-info btn-sm">{{ __('Back') }}</a>
            </div>
        </div>

        <div class="card-body">
            <form action="{{ route('notices.update', $notice) }}" method="POST" enctype="multipart/form-data">
                @csrf
                {{-- Where the list said we came from, so saving lands back on
                     that page with its filters rather than at the top. --}}
                <input type="hidden" name="redirect_to" value="{{ request('back', url()->previous()) }}">
                @method('PUT')

                <div class="row">
                    <div class="mb-3 col-md-8">
                        <label class="form-label">{{ __('Title') }}</label>
                        <input type="text" name="title" class="form-control"
                               value="{{ old('title', $notice->title) }}" required>
                    </div>

                    <div class="mb-3 col-md-4">
                        <label class="form-label">{{ __('Send On') }} <small class="text-info">{{ __('(optional)') }}</small></label>
                        <input type="datetime-local" name="published_at" class="form-control"
                               value="{{ old('published_at', $notice->published_at?->format('Y-m-d\TH:i')) }}">
                        <small class="text-muted">{{ __('Leave empty to date it from when it was saved.') }}</small>
                    </div>

                    <div class="mb-3 col-md-12">
                        <label class="form-label">{{ __('Short Description') }}</label>
                        <input type="text" name="short_description" class="form-control"
                               value="{{ old('short_description', $notice->short_description) }}">
                    </div>

                    <div class="mb-3 col-md-6">
                        <label class="form-label">{{ __('Link') }} <small class="text-info">{{ __('(optional)') }}</small></label>
                        <input type="url" name="link" class="form-control"
                               value="{{ old('link', $notice->link) }}">
                    </div>

                    <div class="mb-3 col-md-3">
                        <label class="form-label">{{ __('Status') }}</label>
                        <select name="status" class="form-control form-select">
                            <option value="1" {{ old('status', (int) $notice->status) == 1 ? 'selected' : '' }}>{{ __('Published') }}</option>
                            <option value="0" {{ old('status', (int) $notice->status) == 0 ? 'selected' : '' }}>{{ __('Draft') }}</option>
                        </select>
                    </div>

                    <div class="mb-3 col-md-3">
                        <label class="form-label">{{ __('Image') }} <small class="text-info">{{ __('(optional)') }}</small></label>
                        <div class="file-upload-wrapper" data-text="{{ __('Select your file!') }}">
                            <input name="thumbnail" type="file" class="file-upload-field">
                        </div>
                        @if ($notice->thumbnail)
                            <img src="{{ getImage($notice->thumbnail) }}" alt="" width="100" class="mt-2">
                            <label class="d-flex align-items-center small mb-0 mt-1">
                                <input type="checkbox" name="remove_thumbnail" value="1">
                                <span class="mx-2 text-danger">{{ __('remove') }}</span>
                            </label>
                        @endif
                    </div>

                    <div class="mb-3 col-md-12 px-5">
                        <label class="form-label">{{ __('Description') }}</label>
                        <textarea name="description" id="summernote"
                                  class="form-control">{{ old('description', $notice->description) }}</textarea>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">{{ __('Update') }}</button>
            </form>
        </div>
    </div>
@endsection
