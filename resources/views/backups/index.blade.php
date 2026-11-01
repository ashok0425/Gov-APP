@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Database backup') }}</h1>
            <div class="lg-sub">{{ __('A full copy of the database: every office, its books, users and the website') }}</div>
        </div>
        <div class="lg-actions">
            <form method="POST" action="{{ route('backups.store') }}">
                @csrf
                <button class="btn btn-outline-primary"><i class="fas fa-save"></i> {{ __('Take backup') }}</button>
            </form>
            <form method="POST" action="{{ route('backups.store') }}">
                @csrf
                <input type="hidden" name="download" value="1">
                <button class="btn btn-primary"><i class="fas fa-download"></i> {{ __('Take backup and download') }}</button>
            </form>
        </div>
    </div>

    <div class="lg-card">
        <h3 class="lg-title">{{ __('Saved backups') }}</h3>
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr><th>{{ __('File') }}</th><th>{{ __('Taken') }}</th><th class="num">{{ __('Size') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($backups as $backup)
                    <tr>
                        <td><i class="fas fa-database text-muted"></i> {{ $backup['name'] }}</td>
                        <td>{{ bs_datetime($backup['time']) }}</td>
                        <td class="num">{{ number_format($backup['size'] / 1024, 1) }} KB</td>
                        <td class="text-right" style="white-space:nowrap">
                            <a href="{{ route('backups.download', $backup['name']) }}" class="btn btn-sm btn-outline-primary"><i class="fas fa-download"></i> {{ __('Download') }}</a>
                            <a href="{{ route('backups.destroy', $backup['name']) }}" class="btn btn-sm btn-outline-danger delete_btn" title="{{ __('Delete') }}"><i class="fas fa-trash"></i></a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-4">{{ __('No backups yet') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="lg-notice">{{ __('Backups are kept on the server in storage/app/backups. Download them and keep a copy somewhere safe. To restore, import the .sql.gz file in phpMyAdmin.') }}</div>
</div>
@endsection
