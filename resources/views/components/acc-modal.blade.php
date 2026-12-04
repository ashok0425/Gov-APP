{{-- A popup, with a form inside when it has an action. Opened by any
     button with data-toggle="modal" data-target="#id". When the form comes
     back with errors, the page opens it again (see _modal in the layout). --}}
@props(['id', 'title', 'action' => null, 'method' => 'POST', 'size' => '', 'files' => false, 'submit' => null])
<div class="modal fade" id="{{ $id }}" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered {{ $size }}" role="document">
        <div class="modal-content">
            @if ($action)
            <form method="POST" action="{{ $action }}" @if ($files) enctype="multipart/form-data" @endif {{ $attributes }}>
                @csrf
                @if (strtoupper($method) !== 'POST') @method($method) @endif
                <input type="hidden" name="_modal" value="{{ $id }}">
            @endif
                <div class="modal-header">
                    <h5 class="modal-title">{{ $title }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    @if ($action && old('_modal') === $id && $errors->any())
                        <div class="alert alert-danger py-2">
                            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                        </div>
                    @endif
                    {{ $slot }}
                </div>
                @if ($action)
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn btn-primary">{{ $submit ?? __('Save') }}</button>
                </div>
                @elseif (isset($footer))
                <div class="modal-footer">{{ $footer }}</div>
                @endif
            @if ($action)
            </form>
            @endif
        </div>
    </div>
</div>
