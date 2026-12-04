<?php

namespace App\Http\Controllers;

use App\Support\DatabaseBackup;
use Illuminate\Http\Request;

/** Database backups: the super admin's alone. */
class BackupController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless($request->user()?->isSuperAdmin(), 403);

            return $next($request);
        });
    }

    public function index()
    {
        return view('backups.index', ['backups' => DatabaseBackup::all()]);
    }

    public function store(Request $request)
    {
        try {
            $name = DatabaseBackup::create();
        } catch (\Throwable $e) {
            report($e);

            return back()->with(['alert-type' => 'error', 'message' => __('Backup failed: :error', ['error' => $e->getMessage()])]);
        }

        return $request->boolean('download')
            ? response()->download(DatabaseBackup::path($name))
            : back()->with(['alert-type' => 'success', 'message' => __('Backup :name saved', ['name' => $name])]);
    }

    public function download($name)
    {
        return response()->download(DatabaseBackup::path($name));
    }

    /** Removing a backup file is the one delete that is final. */
    public function destroy($name)
    {
        @unlink(DatabaseBackup::path($name));

        return back()->with(['alert-type' => 'success', 'message' => __('Backup :name deleted', ['name' => $name])]);
    }
}
