<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Office;
use App\Models\RegisterEntry;
use App\Models\RegisterEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Audit / findings / recoveries (लेखापरीक्षण / बेरुजु / असुली) in the Nepal
 * Connect design: audit reports with their findings and recommendations,
 * the findings raised in them, and the recoveries assessed from those;
 * evidence and responses handed in, collections and the resolution. Where
 * the assets & supplies module is off, the office's assets are kept here.
 */
class RegisterController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'registers';
            $this->needs('registers');

            return $next($request);
        });
    }

    public function index()
    {
        $this->allow('view');
        $user = Auth::user();
        $assetsMoved = Office::uses('assets');

        $entries = RegisterEntry::with(['minute:id,number,title', 'events.creator:id,name', 'parent:id,title,record_type'])
            ->orderByDesc('date')->orderByDesc('id')->get();
        $files = fn ($list) => collect($list ?? [])->map(fn ($f) => ['name' => $f['name'], 'url' => asset('storage/'.$f['path'])])->values();

        return view('accounts.registers.index', [
            'records' => $entries->where('kind', 'irregularity')->map(fn ($e) => [
                'id' => $e->id, 'type' => $e->record_type, 'title' => $e->title, 'date' => $e->date?->toDateString(), 'bs' => $e->date ? bs_date($e->date) : '',
                'fiscalYear' => $e->fiscal_year, 'auditType' => $e->audit_type, 'auditor' => $e->auditor, 'reportDate' => $e->report_date?->toDateString(),
                'findings' => $e->findings, 'recommendations' => $e->recommendations, 'description' => $e->note, 'responsible' => $e->responsible,
                'amount' => $e->amount, 'collected' => $e->collected(), 'deadline' => $e->deadline?->toDateString(), 'deadlineBs' => $e->deadline ? bs_date($e->deadline) : '',
                'overdue' => $e->status !== 'resolved' && $e->deadline && $e->deadline->lt(today()),
                'status' => $e->status, 'parent' => $e->parent_id, 'parentTitle' => $e->parent?->title, 'minute' => $e->minute?->label, 'files' => $files($e->files),
                'events' => $e->events->map(fn ($v) => ['action' => $v->action, 'date' => $v->date->toDateString(), 'bs' => bs_date($v->date), 'amount' => $v->amount, 'reference' => $v->reference, 'description' => $v->description, 'by' => $v->creator?->name, 'files' => $files($v->files)])->values(),
                'update' => route('accounts.registers.update', $e), 'event' => route('accounts.registers.events', $e), 'destroy' => route('accounts.registers.destroy', $e),
            ])->values(),
            'assets' => $assetsMoved ? [] : $entries->where('kind', 'asset')->map(fn ($e) => [
                'id' => $e->id, 'title' => $e->title, 'bs' => bs_date($e->date), 'amount' => $e->amount, 'responsible' => $e->responsible, 'note' => $e->note,
                'cleared' => $e->cleared_on ? bs_date($e->cleared_on) : null, 'clear' => route('accounts.registers.clear', $e), 'destroy' => route('accounts.registers.destroy', $e),
            ])->values(),
            'assetsMoved' => $assetsMoved,
            'can' => ['create' => $user->can('registers:create'), 'edit' => $user->can('registers:edit'), 'delete' => $user->can('registers:delete')],
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $data = $this->validated($request);
        RegisterEntry::create($data + ['files' => $this->files($request)]);

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    public function update(Request $request, RegisterEntry $entry)
    {
        $this->allow('edit');

        $data = $this->validated($request, $entry);
        unset($data['kind'], $data['record_type']);
        $entry->update($data);

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    /** Evidence / a response handed in, a collection on a recovery, or the resolution. */
    public function event(Request $request, RegisterEntry $entry)
    {
        $this->allow('edit');
        $entry->load('events');

        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(RegisterEvent::ACTIONS))],
            'date' => 'required|date',
            'amount' => [Rule::requiredIf($request->input('action') === 'collection'), 'nullable', 'numeric', 'min:0.01',
                'max:'.max(0.01, round($entry->amount - $entry->collected(), 2))],
            'reference' => 'nullable|string|max:100',
            'description' => [Rule::requiredIf($request->input('action') === 'resolution'), 'nullable', 'string', 'max:5000'],
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xlsx',
        ]);
        if ($data['action'] === 'collection' && $entry->record_type !== 'recovery') {
            return back()->with(['alert-type' => 'warning', 'message' => __('Collections are recorded on a recovery.')]);
        }

        DB::transaction(function () use ($entry, $data, $request) {
            $entry->events()->create(collect($data)->except('files')->all() + ['files' => $this->files($request), 'created_by' => Auth::id()]);
            $entry->load('events');
            $status = match ($data['action']) {
                'evidence' => $entry->status === 'resolved' ? 'resolved' : 'evidence',
                'resolution' => 'resolved',
                'collection' => $entry->collected() >= $entry->amount - 0.004 ? 'resolved' : $entry->status,
            };
            $entry->update(['status' => $status, 'cleared_on' => $status === 'resolved' ? ($entry->cleared_on ?? $data['date']) : null]);
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    /** Recovered, for an irregularity; written off or sold, for an asset. */
    public function clear(RegisterEntry $entry)
    {
        $this->allow('edit');

        $entry->update(['cleared_on' => today(), 'status' => 'resolved']);

        return back()->with(['alert-type' => 'success', 'message' => $entry->kind === 'asset' ? __('Written off') : __('Recovered')]);
    }

    public function destroy(RegisterEntry $entry)
    {
        $this->allow('delete');

        $entry->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }

    // ------------------------------------------------------------------

    protected function validated(Request $request, ?RegisterEntry $entry = null)
    {
        $type = $entry?->record_type ?? $request->input('record_type', 'finding');
        $audit = $type === 'audit';

        $data = $request->validate([
            'kind' => [$entry ? 'nullable' : 'required', Rule::in(Office::uses('assets') ? ['irregularity'] : array_keys(RegisterEntry::KINDS))],
            'record_type' => ['nullable', Rule::in(array_keys(RegisterEntry::RECORD_TYPES))],
            'parent_id' => ['nullable', $this->ours('register_entries')],
            'date' => 'required|date',
            'title' => 'required|string|max:255',
            'fiscal_year' => [$audit && $request->has('full') ? 'required' : 'nullable', 'string', 'max:20'],
            'audit_type' => ['nullable', Rule::in(array_keys(RegisterEntry::AUDIT_TYPES))],
            'auditor' => [$audit && $request->has('full') ? 'required' : 'nullable', 'string', 'max:255'],
            'report_date' => 'nullable|date',
            'findings' => [$audit && $request->has('full') ? 'required' : 'nullable', 'string', 'max:10000'],
            'recommendations' => 'nullable|string|max:10000',
            'amount' => [$audit ? 'nullable' : 'required', 'numeric', 'min:0'],
            'responsible' => 'nullable|string|max:255',
            'deadline' => 'nullable|date',
            'note' => 'nullable|string|max:1000',
            'minute_id' => ['nullable', $this->ours('minutes')],
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xlsx',
        ]);
        $data['record_type'] = $data['record_type'] ?? 'finding';
        $data['amount'] = (float) ($data['amount'] ?? 0);
        unset($data['files']);

        return $data;
    }

    protected function files(Request $request)
    {
        return collect($request->file('files', []))->map(fn ($f) => ['name' => $f->getClientOriginalName(), 'path' => $f->store('uploads/audit', 'public')])->values()->all();
    }
}
