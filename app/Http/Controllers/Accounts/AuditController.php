<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Accounts\Period;
use Illuminate\Http\Request;

/** Who created, changed or deleted which record, and when. */
class AuditController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'audit';
            $this->needs('audit');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        $period = Period::fromRequest($request, 'this_month');
        $logs = $period->apply(AuditLog::with('user'), 'created_at')
            ->when($request->filled('user'), fn ($q) => $q->where('user_id', $request->query('user')))
            ->when(in_array($request->query('action'), ['created', 'updated', 'deleted'], true), fn ($q) => $q->where('action', $request->query('action')))
            ->when(array_key_exists($request->query('subject'), AuditLog::SUBJECTS), fn ($q) => $q->where('subject_type', $request->query('subject')))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(50)->withQueryString();

        $users = User::whereIn('id', AuditLog::query()->whereNotNull('user_id')->distinct()->pluck('user_id'))->orderBy('name')->get(['id', 'name']);

        return view('accounts.audit.index', compact('logs', 'period', 'users'));
    }
}
