<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Advance;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\Party;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Advances & deposits (पेश्की / धरौटी) in the Nepal Connect design: each
 * registered with its kind, party, amount and due date; bills and evidence
 * handed in against it settle it bit by bit; open until nothing is left.
 */
class AdvanceController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'advances';
            $this->needs('advances');

            return $next($request);
        });
    }

    public function index()
    {
        $this->allow('view');
        $user = Auth::user();

        $advances = Advance::with(['minute:id,number,title', 'party:id,name', 'settlements.creator:id,name'])->orderByDesc('date')->orderByDesc('id')->get();

        return view('accounts.advances.index', [
            'records' => $advances->map(fn ($a) => [
                'id' => $a->id, 'kind' => $a->kind, 'name' => $a->name, 'party' => $a->party?->name, 'partyId' => $a->party_id,
                'date' => $a->date?->toDateString(), 'bs' => $a->date ? bs_date($a->date) : '', 'due' => $a->due_date?->toDateString(), 'dueBs' => $a->due_date ? bs_date($a->due_date) : '',
                'overdue' => ! $a->settled_on && $a->due_date && $a->due_date->lt(today()),
                'amount' => $a->amount, 'unsettled' => $a->unsettled(), 'reference' => $a->reference, 'description' => $a->purpose, 'agreement' => $a->agreement_id,
                'minute' => $a->minute?->label, 'settled' => $a->settled_on ? bs_date($a->settled_on) : null, 'note' => $a->settle_note,
                'files' => collect($a->files ?? [])->map(fn ($f) => ['name' => $f['name'], 'url' => asset('storage/'.$f['path'])])->values(),
                'settlements' => $a->settlements->map(fn ($s) => [
                    'date' => $s->date->toDateString(), 'bs' => bs_date($s->date), 'amount' => $s->amount, 'reference' => $s->reference, 'description' => $s->description, 'by' => $s->creator?->name,
                    'files' => collect($s->files ?? [])->map(fn ($f) => ['name' => $f['name'], 'url' => asset('storage/'.$f['path'])])->values(),
                ])->values(),
                'update' => route('accounts.advances.update', $a), 'evidence' => route('accounts.advances.evidence', $a), 'destroy' => route('accounts.advances.destroy', $a),
            ])->values(),
            'parties' => Party::active()->orderBy('name')->get(['id', 'name', 'code']),
            'agreements' => Office::uses('agreements') ? OfficeRecord::ofModule('agreements')->latest('date')->get(['id', 'title', 'reference'])->map(fn ($r) => [$r->id, trim(($r->reference ? $r->reference.' · ' : '').$r->title)]) : [],
            'can' => ['create' => $user->can('advances:create'), 'edit' => $user->can('advances:edit'), 'delete' => $user->can('advances:delete')],
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $request->merge(['kind' => Advance::OLD_KINDS[$request->input('kind')] ?? $request->input('kind')]);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Advance::KINDS))],
            'date' => 'required|date',
            'name' => 'required|string|max:255',
            'party_id' => ['nullable', $this->ours('parties')],
            'amount' => 'required|numeric|min:0.01',
            'due_date' => 'nullable|date|after_or_equal:date',
            'reference' => 'nullable|string|max:100',
            'purpose' => 'nullable|string|max:255',
            'agreement_id' => ['nullable', $this->ours('office_records')],
            'minute_id' => ['nullable', $this->ours('minutes')],
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xlsx',
        ]);

        Advance::create(collect($data)->except('files')->all() + ['files' => $this->files($request), 'created_by' => Auth::id()]);

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    /** Details corrected; the kind and the amount stay once bills are handed in. */
    public function update(Request $request, Advance $advance)
    {
        $this->allow('edit');

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'date' => 'required|date',
            'party_id' => ['nullable', $this->ours('parties')],
            'due_date' => 'nullable|date',
            'reference' => 'nullable|string|max:100',
            'purpose' => 'nullable|string|max:255',
            'agreement_id' => ['nullable', $this->ours('office_records')],
        ]);
        $advance->update($data);

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    /** A bill or evidence handed in: it accounts for part (or all) of what is open. */
    public function evidence(Request $request, Advance $advance)
    {
        $this->allow('edit');
        $advance->load('settlements');
        $left = $advance->unsettled();

        $data = $request->validate([
            'date' => 'required|date',
            'amount' => ['nullable', 'numeric', 'min:0', 'max:'.$left],
            'reference' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:255',
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xlsx',
        ]);

        DB::transaction(function () use ($advance, $data, $request) {
            $advance->settlements()->create(collect($data)->except('files')->all() + ['amount' => round((float) ($data['amount'] ?? 0), 2), 'files' => $this->files($request), 'created_by' => Auth::id()]);
            $advance->load('settlements');
            if ($advance->settlements->sum('amount') >= $advance->amount - 0.004) {
                $advance->update(['settled_on' => $data['date'], 'settle_note' => $data['description'] ?? null]);
            }
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Evidence submitted')]);
    }

    /** Settled in full at once: the advance accounted for, or the deposit handed back. */
    public function settle(Request $request, Advance $advance)
    {
        $this->allow('edit');

        $data = $request->validate(['settle_note' => 'nullable|string|max:255']);
        $advance->update($data + ['settled_on' => today()]);

        return back()->with(['alert-type' => 'success', 'message' => __('Settled')]);
    }

    public function destroy(Advance $advance)
    {
        $this->allow('delete');

        $advance->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }

    protected function files(Request $request)
    {
        return collect($request->file('files', []))->map(fn ($f) => ['name' => $f->getClientOriginalName(), 'path' => $f->store('uploads/advances', 'public')])->values()->all();
    }
}
