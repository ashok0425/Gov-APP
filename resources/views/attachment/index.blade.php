@extends('layout.master')
@section('main-content')
    @php
        define('PAGE', 'device');
    @endphp

    <div class="container">
        <div class="card">
            <div class="card-header d-flex justify-content-between bg-dark">
                <div>
                    <h5 class="card-title text-white">{{ __('Attachment List') }}</h5>
                </div>
                <div>
                    @can('attachment:create')
                        <a href="{{ route('attachments.create') }}" class="btn btn-info btn-sm">
                            <i class="fas fa-plus"></i>
                            {{ __('Add Attachment') }}
                        </a>
                    @endcan
                </div>
            </div>

            <div class="card-body">
                <table id="myTable" class="table table-responsive-sm">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __('Name') }}</th>
                            <th>{{ __('Attachment') }}</th>
                            <th>{{ __('Palika') }}</th>
                            <th>{{ __('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($attachments as $attachment)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $attachment->title }}</td>

                                <td>
                                    <a href="{{ getImage($attachment->attachment) }}" target="_blank">{{ __('View') }}</a>
                                </td>
                                <td>{{ $attachment->business?->name }}</td>

                                <td>
                                    <div class="btn-group" role="group">
                                        @can('attachment:edit')
                                            <a href="{{ route('attachments.edit', $attachment) }}" class="btn btn-primary" title="{{ __('Edit') }}">
                                                <i class="far fa-edit"></i>
                                            </a>
                                        @endcan
      <button
                                            class="btn btn-secondary copy-btn"
                                            data-link="{{ asset('storage/'.$attachment->attachment) }}"
                                            title="{{ __('Copy Link') }}"
                                        >
                                            <i class="far fa-copy"></i>
                                        </button>
                                      @can('attachment:delete')
                                        <a href="{{ route('attachments.destroy', $attachment->id) }}" class="btn btn-danger delete_btn" title="{{ __('Delete') }}">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                      @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
        {{$attachments->links()}}

            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const copyButtons = document.querySelectorAll('.copy-btn');

        copyButtons.forEach(btn => {
            btn.addEventListener('click', function () {
                const link = this.getAttribute('data-link');

                navigator.clipboard.writeText(link)
                    .then(() => {
                        alert(@json(__('Link copied to clipboard!')));
                    })
                    .catch(err => {
                        console.error('Failed to copy:', err);
                        alert(@json(__('Failed to copy link.')));
                    });
            });
        });
    });
</script>
@endpush
