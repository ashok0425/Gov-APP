<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\LedgerAccount;
use App\Models\Office;
use App\Models\OfficeDraft;
use App\Models\Party;
use App\Models\RegisterEntry;
use App\Models\RegisterEvent;
use App\Support\Accounts\Approvals;
use App\Support\Accounts\ReplaysApprovals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Audit / findings / recoveries (लेखापरीक्षण / बेरुजु / असुली) in the Nepal
 * Connect design, one tab each: audit reports (fiscal year, type, auditor,
 * report date, what was found, recommendations), the findings (बेरुजु)
 * raised in them, and the recoveries decided from those (responsible
 * person, decision / letter number and date, amount). Evidence and
 * responses are handed in; findings and recoveries are resolved — a
 * recovery only once nothing is owed. A decided recovery is booked once, in
 * full, as a receivable (लिन बाँकी) and collected in Receivables. Where the
 * assets & supplies module is off, the office's assets are kept here too.
 */
class RegisterController extends Controller implements ReplaysApprovals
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

        $entries = RegisterEntry::with(['minute:id,number,title', 'events.creator:id,name', 'parent:id,title,record_type', 'invoice'])
            ->orderByDesc('date')->orderByDesc('id')->get();
        $files = fn ($list) => collect($list ?? [])->map(fn ($f) => ['name' => $f['name'], 'url' => asset('storage/'.$f['path'])])->values();
        $date = fn ($d) => $d?->toDateString();

        return view('accounts.registers.index', [
            'records' => $entries->where('kind', 'irregularity')->map(fn ($e) => [
                'id' => $e->id, 'code' => 'AUD-'.str_pad($e->id, 4, '0', STR_PAD_LEFT), 'type' => $e->record_type, 'title' => $e->title, 'date' => $date($e->date), 'bs' => $e->date ? bs_date($e->date) : '',
                'fiscalYear' => $e->fiscal_year, 'auditType' => $e->audit_type, 'auditor' => $e->auditor, 'reportDate' => $date($e->report_date),
                'findings' => $e->findings, 'recommendations' => $e->recommendations, 'description' => $e->note, 'responsible' => $e->responsible,
                'personCode' => $e->person_code, 'decisionReference' => $e->decision_reference, 'decisionDate' => $date($e->decision_date), 'reference' => $e->reference,
                'amount' => $e->amount, 'recovery' => $e->record_type === 'recovery' ? $e->recoveryReport() : null,
                'deadline' => $date($e->deadline), 'deadlineBs' => $e->deadline ? bs_date($e->deadline) : '',
                'overdue' => $e->shownStatus() !== 'resolved' && $e->shownStatus() !== 'recovered' && $e->deadline && $e->deadline->lt(today()),
                'status' => $e->status, 'shown' => $e->shownStatus(), 'parent' => $e->parent_id, 'parentTitle' => $e->parent?->title, 'minute' => $e->minute?->label, 'files' => $files($e->files),
                'linked' => (bool) $e->invoice_id,
                'events' => $e->events->map(fn ($v) => ['action' => $v->action, 'date' => $v->date->toDateString(), 'bs' => bs_date($v->date), 'amount' => $v->amount, 'reference' => $v->reference, 'description' => $v->description, 'by' => $v->creator?->name, 'files' => $files($v->files)])->values(),
                'history' => collect($e->history ?? [])->values(),
                'update' => route('accounts.registers.update', $e), 'event' => route('accounts.registers.events', $e), 'assess' => route('accounts.registers.assess', $e), 'destroy' => route('accounts.registers.destroy', $e),
                'invoiceUrl' => $e->invoice_id ? route('accounts.invoices.show', $e->invoice_id) : null,
            ])->values(),
            'assets' => $assetsMoved ? [] : $entries->where('kind', 'asset')->map(fn ($e) => [
                'id' => $e->id, 'title' => $e->title, 'bs' => bs_date($e->date), 'amount' => $e->amount, 'responsible' => $e->responsible, 'note' => $e->note,
                'cleared' => $e->cleared_on ? bs_date($e->cleared_on) : null, 'clear' => route('accounts.registers.clear', $e), 'destroy' => route('accounts.registers.destroy', $e),
            ])->values(),
            'parties' => Party::active()->orderBy('name')->get(['id', 'name', 'code']),
            // The account a booked recovery is credited to (the reference's "खाता"): Other income unless another is picked.
            'creditAccounts' => self::creditAccounts()->map(fn ($a) => ['id' => $a->id, 'label' => trim($a->code.' · '.__($a->name)), 'system' => $a->system])->values(),
            'assetsMoved' => $assetsMoved,
            'receivablesUrl' => \Route::has('accounts.receivables.index') ? route('accounts.receivables.index') : null,
            'can' => ['create' => $user->can('registers:create'), 'edit' => $user->can('registers:edit'), 'delete' => $user->can('registers:delete'), 'approve' => Approvals::canApprove('registers')],
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $data = $this->validated($request);
        RegisterEntry::create($data + ['files' => $this->files($request)]);
        if ($request->filled('draft_id')) {
            OfficeDraft::mine('registers')->whereKey($request->input('draft_id'))->delete();
        }

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    /**
     * Details corrected with a reason (कारण), kept in the history. The type
     * and registration date stay; a recovery booked as a receivable keeps
     * its decision. A record linked to the books or resolved is a request
     * for approval unless the user may approve.
     */
    public function update(Request $request, RegisterEntry $entry)
    {
        $this->allow('edit');

        $data = $this->validated($request, $entry);
        $data['reason'] = $request->validate(['reason' => 'required|string|max:1000'], ['reason.required' => 'सम्पादनको कारण लेख्नुहोस्। / Enter the reason for the edit.'])['reason'];
        unset($data['kind'], $data['record_type'], $data['date']);
        if ($entry->kind === 'irregularity' && $entry->record_type === 'recovery' && $entry->invoice_id) {
            foreach (['amount', 'responsible', 'person_code', 'decision_reference', 'decision_date', 'parent_id'] as $k) {
                $now = $entry->{$k} instanceof \DateTimeInterface ? $entry->{$k}->format('Y-m-d') : $entry->{$k};
                if ((string) ($now ?? '') !== (string) ($data[$k] ?? '') && ! ($k === 'amount' && abs((float) $now - (float) ($data[$k] ?? 0)) < 0.005)) {
                    throw ValidationException::withMessages([$k => 'हिसाबसँग जोडिएको असुलीको निर्णय बदल्न सम्बन्धित संशोधन प्रक्रिया चाहिन्छ। / Linked recovery decisions require the source correction process.']);
                }
            }
        }
        $posted = (bool) $entry->invoice_id || $entry->status === 'resolved';
        $done = Approvals::submit('registers', 'update', $entry, $data, $this, posted: $posted, label: ['विवरण सम्पादन', 'Edit details'], reason: $data['reason']);

        return back()->with(Approvals::flash($done, __('Saved')));
    }

    /**
     * Evidence / a response handed in (an image or PDF), or the resolution
     * of a finding or a recovery (not an audit report; not a recovery with
     * money still owed). The resolution is reviewed.
     */
    public function event(Request $request, RegisterEntry $entry)
    {
        $this->allow('edit');
        $action = $request->input('action');
        $resolve = $action === 'resolution';

        $data = $request->validate([
            'action' => ['required', Rule::in(['evidence', 'resolution'])],
            'date' => 'required|date|after_or_equal:'.$entry->date->toDateString(),
            'reference' => 'nullable|string|max:100',
            'description' => [$resolve ? 'required' : 'nullable', 'string', 'max:5000'],
            'files' => [$resolve ? 'nullable' : 'required', 'array', 'max:5'],
            'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf',
        ], [
            'date.after_or_equal' => 'मिति दर्ता मितिभन्दा अगाडि भयो। / Date precedes registration.',
            'files.required' => 'प्रमाणको फोटो वा PDF राख्नुहोस्। / Attach the evidence as an image or PDF.',
            'description.required' => 'फर्छ्योटको कारण / निर्णय लेख्नुहोस्। / Enter the resolution reason / decision.',
        ]);
        if ($entry->status === 'resolved') {
            throw ValidationException::withMessages(['action' => 'फर्छ्योट भइसकेको अभिलेख। / The record is already resolved.']);
        }

        if (! $resolve) {
            $this->addEvent($entry, $data, $this->files($request));

            return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
        }
        $this->checkResolve($entry);
        $payload = collect($data)->except('files')->all();
        $done = Approvals::submit('registers', 'resolve', $entry, $payload, $this, label: ['फर्छ्योट विवरण राख्ने', 'Record resolution'], reason: $data['description']);

        return back()->with(Approvals::flash($done, __('Saved')));
    }

    /**
     * असुलीलाई लिन बाँकीमा कायम गर्ने: a decided recovery booked once, in
     * full, as a receivable invoice to the person / organisation responsible
     * (a party found by name, or made). Collected in Receivables. Reviewed.
     */
    public function assess(Request $request, RegisterEntry $entry)
    {
        $this->allow('edit');

        $data = $request->validate([
            'date' => 'required|date',
            'due_date' => 'nullable|date|after_or_equal:date',
            'party_id' => ['nullable', $this->ours('parties')],
            'account_id' => ['nullable', 'integer', Rule::in(self::creditAccounts()->pluck('id')->all())],
            'reference' => 'required|string|max:100',
            'description' => 'required|string|max:255',
        ], [
            'due_date.after_or_equal' => 'तिर्ने म्याद कारोबारभन्दा अगाडि छ। / Due date precedes recognition.',
            'reference.required' => 'विवरण र बिल/रसिद/निर्णयको सन्दर्भ लेख्नुहोस्। / Enter details and a document reference.',
            'description.required' => 'विवरण र बिल/रसिद/निर्णयको सन्दर्भ लेख्नुहोस्। / Enter details and a document reference.',
            'account_id.in' => 'नगद/बैंक वा लिन/तिर्न बाँकी बाहेकको लेखा खाता छान्नुहोस्। / Select a ledger account other than cash/bank or receivable/payable.',
        ]);
        $this->checkAssess($entry, $data);
        $done = Approvals::submit('registers', 'assess', $entry, $data, $this, label: ['असुलीलाई लिन बाँकीमा कायम गर्ने', 'Book the recovery as a receivable'], reason: $data['description']);

        return back()->with(Approvals::flash($done, __('Saved')));
    }

    /** Recovered, for an irregularity; written off or sold, for an asset. */
    public function clear(RegisterEntry $entry)
    {
        $this->allow('edit');

        if ($entry->kind !== 'asset') {
            $this->checkResolve($entry);
        }
        $entry->update(['cleared_on' => today(), 'status' => 'resolved']);

        return back()->with(['alert-type' => 'success', 'message' => $entry->kind === 'asset' ? __('Written off') : __('Recovered')]);
    }

    public function destroy(RegisterEntry $entry)
    {
        $this->allow('delete');

        if ($entry->invoice_id) {
            return back()->with(['alert-type' => 'warning', 'message' => __('हिसाब जोडिएको अभिलेख हटाउन मिल्दैन। / A record linked to the books is not deleted.')]);
        }
        $entry->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }

    /** The actions Approvals runs: at once, or when a request is approved. */
    public function replayApproval(string $action, Model $record, array $payload)
    {
        return match ($action) {
            'update' => $this->applyUpdate($record, $payload),
            'resolve' => $this->applyResolve($record, $payload),
            'assess' => $this->applyAssess($record, $payload),
        };
    }

    // ------------------------------------------------------------------

    protected function addEvent(RegisterEntry $entry, array $data, array $files = [])
    {
        return DB::transaction(function () use ($entry, $data, $files) {
            $entry->events()->create(collect($data)->except('files')->all() + ['files' => $files, 'created_by' => Auth::id()]);
            $status = $data['action'] === 'resolution' ? 'resolved' : ($entry->status === 'resolved' ? 'resolved' : 'evidence');
            $entry->update(['status' => $status, 'cleared_on' => $status === 'resolved' ? ($entry->cleared_on ?? $data['date']) : null]);

            return $entry;
        });
    }

    protected function checkResolve(RegisterEntry $entry)
    {
        if ($entry->kind === 'irregularity' && $entry->record_type === 'audit') {
            throw ValidationException::withMessages(['action' => 'लेखापरीक्षण प्रतिवेदन फर्छ्योट हुँदैन; बेरुजु वा असुली फर्छ्योट गर्नुहोस्। / An audit report is not resolved; resolve its findings or recoveries.']);
        }
        if ($entry->record_type === 'recovery' && $entry->recoveryReport()['outstanding'] > 0.004) {
            throw ValidationException::withMessages(['action' => 'असुली बाँकी हुँदा फर्छ्योट गर्न मिल्दैन। / Cannot resolve while recovery is outstanding.']);
        }
    }

    protected function applyResolve(RegisterEntry $entry, array $payload)
    {
        $this->checkResolve($entry);

        return $this->addEvent($entry, ['action' => 'resolution'] + $payload);
    }

    /** Accounts a recovery can be credited to: any active one but cash / bank / wallet and the receivable / payable controls. */
    protected static function creditAccounts()
    {
        return LedgerAccount::active()->orderBy('code')->get()
            ->reject(fn ($a) => in_array($a->system, [...LedgerAccount::MONEY, 'receivable', 'payable'], true) || $a->money_account_id)->values();
    }

    protected function checkAssess(RegisterEntry $entry, array $data)
    {
        $fail = fn ($m, $f = 'date') => throw ValidationException::withMessages([$f => $m]);
        if ($entry->record_type !== 'recovery' || ! $entry->decision_reference || ! $entry->responsible || $entry->amount <= 0) {
            $fail('निर्णयबाट कायम भएको असुली अभिलेख र पूरै रकम छान्नुहोस्। / Select a decided recovery record and its full assessed amount.', 'action');
        }
        if ($entry->invoice_id && Invoice::whereKey($entry->invoice_id)->exists()) {
            $fail('यस असुलीको हिसाब पहिले नै चढेको छ। / Recovery is already recognized.', 'action');
        }
        $date = Carbon::parse($data['date']);
        if ($date->lt($entry->date) || ($entry->decision_date && $date->lt($entry->decision_date))) {
            $fail('कारोबारको मिति मूल अभिलेख/निर्णयभन्दा अगाडि छ। / Transaction precedes the record or decision.');
        }
    }

    protected function applyAssess(RegisterEntry $entry, array $p)
    {
        $this->checkAssess($entry, $p);

        return DB::transaction(function () use ($entry, $p) {
            $party = ! empty($p['party_id']) ? Party::find($p['party_id']) : null;
            // The person / organisation responsible: by its code, else its name, else made as a party.
            $party ??= ($entry->person_code ? Party::where('code', $entry->person_code)->first() : null)
                ?? Party::where('name', trim($entry->responsible))->first()
                ?? Party::create(['type' => 'customer', 'name' => trim($entry->responsible), 'code' => Party::nextCode('customer'), 'status' => 1]);
            $invoice = Invoice::record('income', [
                'party_id' => $party->id, 'kind' => 'other', 'date' => $p['date'], 'due_date' => $p['due_date'] ?? null,
                'bill_number' => $p['reference'], 'note' => $p['description'].' · '.$entry->decision_reference,
                // The counterpart the ledger credits instead of Other income, when one was picked.
                'pos' => ! empty($p['account_id']) ? ['credit_account' => (int) $p['account_id']] : null,
            ], [[$entry->title.' — '.$entry->decision_reference, 1, $entry->amount]]);
            $entry->update(['invoice_id' => $invoice->id]);

            return $invoice;
        });
    }

    protected function applyUpdate(RegisterEntry $entry, array $payload)
    {
        $changes = collect($payload)->except('reason')->all();
        $history = $entry->history ?? [];
        $history[] = ['date' => today()->toDateString(), 'reason' => $payload['reason'] ?? null, 'by' => Auth::user()?->name, 'at' => now()->format('Y-m-d H:i')];

        return $entry->update($changes + ['history' => $history]);
    }

    /**
     * The fields of an audit, a finding or a recovery, as the reference asks
     * for them; dates checked against the registration date.
     */
    protected function validated(Request $request, ?RegisterEntry $entry = null)
    {
        $type = $entry?->record_type ?? $request->input('record_type', 'finding');
        $kind = $entry?->kind ?? $request->input('kind', 'irregularity');
        $is = fn ($t) => $kind === 'irregularity' && $type === $t;
        $req = fn ($on) => $on ? 'required' : 'nullable';
        $registered = $entry?->date?->toDateString() ?? $request->input('date');
        $before = $registered && strtotime($registered) ? 'before_or_equal:'.$registered : 'nullable';
        $after = $registered && strtotime($registered) ? 'after_or_equal:'.$registered : 'nullable';

        $data = $request->validate([
            'kind' => [$entry ? 'nullable' : 'required', Rule::in(Office::uses('assets') ? ['irregularity'] : array_keys(RegisterEntry::KINDS))],
            'record_type' => ['nullable', Rule::in(array_keys(RegisterEntry::RECORD_TYPES))],
            'parent_id' => ['nullable', $this->ours('register_entries')],
            'date' => [$entry ? 'nullable' : 'required', 'date'],
            'title' => 'required|string|max:255',
            'fiscal_year' => [$req($is('audit')), 'string', 'max:20'],
            'audit_type' => [$req($is('audit')), Rule::in(array_keys(RegisterEntry::AUDIT_TYPES))],
            'auditor' => [$req($is('audit')), 'string', 'max:255'],
            'report_date' => [$req($is('audit')), 'date', $before],
            'findings' => [$req($is('audit')), 'string', 'max:10000'],
            'recommendations' => 'nullable|string|max:10000',
            'amount' => [$req($is('recovery') || $kind === 'asset'), 'numeric', $is('recovery') ? 'min:0.01' : 'min:0'],
            'responsible' => [$req($is('recovery')), 'string', 'max:255'],
            'person_code' => 'nullable|string|max:100',
            'decision_reference' => [$req($is('recovery')), 'string', 'max:100'],
            'decision_date' => [$req($is('recovery')), 'date', $before],
            'reference' => 'nullable|string|max:100',
            'deadline' => ['nullable', 'date', $after],
            // The page's full form asks for the description; older simple posts (no "full") need not.
            'note' => [$req(($is('finding') && ($request->has('full') || $entry)) || $is('recovery')), 'string', 'max:5000'],
            'minute_id' => ['nullable', $this->ours('minutes')],
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xlsx',
        ], [
            'report_date.before_or_equal' => 'प्रतिवेदन मिति दर्ता मितिभन्दा पछाडि छ। / Report date is after registration.',
            'decision_date.before_or_equal' => 'निर्णय मिति दर्ताभन्दा पछाडि छ। / Decision date is after registration.',
            'deadline.after_or_equal' => 'म्याद दर्ताभन्दा अगाडि छ। / Deadline precedes registration.',
            'note.required' => $is('finding') ? 'बेरुजुको विवरण लेख्नुहोस्। / Enter finding details.' : 'विवरण लेख्नुहोस्। / Enter the details.',
        ]);
        if (! empty($data['parent_id'])) {
            $want = $is('finding') ? 'audit' : ($is('recovery') ? 'finding' : null);
            if (! $want || ! RegisterEntry::whereKey($data['parent_id'])->where('record_type', $want)->exists()) {
                throw ValidationException::withMessages(['parent_id' => $want === 'audit' ? 'सम्बन्धित लेखापरीक्षण छान्नुहोस्। / Select the source audit.' : 'सम्बन्धित बेरुजु छान्नुहोस्। / Select the source finding.']);
            }
        }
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
