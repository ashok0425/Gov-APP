<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Advance;
use App\Models\LedgerAccount;
use App\Models\Office;
use App\Models\OfficeDraft;
use App\Models\OfficeRecord;
use App\Models\Party;
use App\Models\Voucher;
use App\Support\Accounts\Approvals;
use App\Support\Accounts\Ledger;
use App\Support\Accounts\ReplaysApprovals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Advances & deposits (पेश्की / धरौटी) in the Nepal Connect design: each
 * registered with its kind, party, amount and due date. Registering it and
 * handing in a bill / evidence are a record only — "बिल / प्रमाण बुझाउनु
 * मात्रै खर्च स्वीकृत वा फर्छ्योट भएको होइन". Its money moves with vouchers
 * posted from here and linked to it (the reference's NCOfficeMoney): the
 * registered amount paid out / received, the balance refunded, an advance
 * given settled against a bill handed in. Its figures and status come from
 * those posted vouchers only (Advance::report()).
 */
class AdvanceController extends Controller implements ReplaysApprovals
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

        $advances = Advance::with(['minute:id,number,title', 'party:id,name,code', 'settlements.creator:id,name', 'vouchers.entries'])->orderByDesc('date')->orderByDesc('id')->get();
        $files = fn ($list) => collect($list ?? [])->map(fn ($f) => ['name' => $f['name'], 'url' => asset('storage/'.$f['path'])])->values();
        $accounts = VoucherController::postable();

        return view('accounts.advances.index', [
            'records' => $advances->map(function ($a) use ($files) {
                $report = $a->report();
                $applied = collect($report['links'])->where('action', 'expense-settlement')->groupBy('evidence')->map(fn ($l) => round($l->sum('amount'), 2));

                return [
                    'id' => $a->id, 'code' => 'ADV-'.str_pad($a->id, 4, '0', STR_PAD_LEFT), 'kind' => $a->kind, 'name' => $a->name,
                    'party' => $a->party?->name, 'partyCode' => $a->party?->code, 'partyId' => $a->party_id,
                    'date' => $a->date?->toDateString(), 'bs' => $a->date ? bs_date($a->date) : '', 'due' => $a->due_date?->toDateString(), 'dueBs' => $a->due_date ? bs_date($a->due_date) : '',
                    'overdue' => $report['status'] !== 'resolved' && $a->due_date && $a->due_date->lt(today()),
                    'amount' => $a->amount, 'report' => $report, 'status' => $report['status'], 'unsettled' => $report['balance'],
                    'reference' => $a->reference, 'description' => $a->purpose, 'agreement' => $a->agreement_id,
                    'minute' => $a->minute?->label, 'settled' => $a->settled_on ? bs_date($a->settled_on) : null, 'note' => $a->settle_note,
                    'files' => $files($a->files),
                    'evidence' => $a->settlements->map(fn ($s) => [
                        'id' => $s->id, 'date' => $s->date->toDateString(), 'bs' => bs_date($s->date), 'amount' => $s->amount, 'applied' => $applied[$s->id] ?? 0,
                        'reference' => $s->reference, 'description' => $s->description, 'by' => $s->creator?->name, 'files' => $files($s->files),
                    ])->values(),
                    'links' => collect($report['links'])->map(fn ($l) => $l + ['bs' => bs_date(Carbon::parse($l['date'])), 'url' => route('accounts.vouchers.show', $l['id'])])->values(),
                    'history' => collect($a->history ?? [])->values(),
                    'update' => route('accounts.advances.update', $a), 'evidenceUrl' => route('accounts.advances.evidence', $a),
                    'post' => route('accounts.advances.post', $a), 'destroy' => route('accounts.advances.destroy', $a),
                ];
            })->values(),
            'parties' => Party::active()->orderBy('name')->get(['id', 'name', 'code']),
            'agreements' => Office::uses('agreements') ? OfficeRecord::ofModule('agreements')->latest('date')->get(['id', 'title', 'reference'])->map(fn ($r) => [$r->id, trim(($r->reference ? $r->reference.' · ' : '').$r->title)]) : [],
            'moneyAccounts' => $accounts->filter(fn ($a) => in_array($a->system, LedgerAccount::MONEY, true))->map(fn ($a) => [$a->id, $a->code.' · '.__($a->name), $a->system])->values(),
            'expenseAccounts' => $accounts->where('type', 'expense')->map(fn ($a) => [$a->id, $a->code.' · '.__($a->name)])->values(),
            'can' => ['create' => $user->can('advances:create'), 'edit' => $user->can('advances:edit'), 'delete' => $user->can('advances:delete'), 'approve' => Approvals::canApprove('advances')],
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
            'party_id' => ['required', $this->ours('parties')],
            'amount' => 'required|numeric|min:0.01',
            'due_date' => 'nullable|date|after_or_equal:date',
            'reference' => 'nullable|string|max:100',
            'purpose' => 'nullable|string|max:255',
            'agreement_id' => ['nullable', $this->ours('office_records')],
            'minute_id' => ['nullable', $this->ours('minutes')],
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xlsx',
        ], [
            'party_id.required' => 'व्यक्ति / संस्था छान्नुहोस्। / Select the party.',
            'due_date.after_or_equal' => 'तिर्ने म्याद दर्ता मितिभन्दा अगाडि भयो। / Due date precedes registration.',
        ]);

        Advance::create(collect($data)->except('files')->all() + ['files' => $this->files($request), 'created_by' => Auth::id()]);
        if ($request->filled('draft_id')) {
            OfficeDraft::mine('advances')->whereKey($request->input('draft_id'))->delete();
        }

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    /**
     * Details corrected, with the reason (कारण / निर्णय) kept in its history:
     * name, reference, description, date and agreement. The kind, party,
     * amount and due date stay as registered. Once bills are handed in, money
     * is linked or it is settled (posted), the correction is a request for
     * approval (स्वीकृति अनुरोध) unless the user may approve.
     */
    public function update(Request $request, Advance $advance)
    {
        $this->allow('edit');

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'date' => 'required|date',
            'reference' => 'nullable|string|max:100',
            'purpose' => 'nullable|string|max:255',
            'agreement_id' => ['nullable', $this->ours('office_records')],
            'reason' => 'required|string|max:1000',
        ], ['reason.required' => 'कारण / निर्णय लेख्नुहोस्। / Enter the reason / decision.']);
        $this->checkDates($advance, $data['date']);
        $advance->loadCount(['settlements', 'vouchers']);
        $posted = $advance->settled_on || $advance->settlements_count > 0 || $advance->vouchers_count > 0;
        $done = Approvals::submit('advances', 'update', $advance, $data, $this, posted: $posted, label: ['दर्ता विवरण सच्याउने', 'Edit registered details'], reason: $data['reason']);

        return back()->with(Approvals::flash($done, __('Saved')));
    }

    /**
     * A bill or evidence handed in (an image or PDF), with the amount on the
     * bill if any. A record only: no money moves and nothing is settled.
     */
    public function evidence(Request $request, Advance $advance)
    {
        $this->allow('edit');

        $data = $request->validate([
            'date' => 'required|date|after_or_equal:'.$advance->date->toDateString(),
            'amount' => ['nullable', 'numeric', 'min:0'],
            'reference' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:255',
            'files' => 'required|array|min:1|max:5',
            'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf',
        ], [
            'date.after_or_equal' => 'प्रमाणको मिति दर्ता मितिभन्दा अगाडि भयो। / Evidence date precedes registration.',
            'files.required' => 'बिल / प्रमाणको फोटो वा PDF राख्नुहोस्। / Attach the bill / evidence as an image or PDF.',
        ]);

        $advance->settlements()->create(collect($data)->except('files')->all() + ['amount' => round((float) ($data['amount'] ?? 0), 2), 'files' => $this->files($request), 'created_by' => Auth::id()]);

        return back()->with(['alert-type' => 'success', 'message' => __('Evidence submitted')]);
    }

    /**
     * Money for the advance, as the reference's "पेश्की / धरौटी तथा असुलीको
     * कारोबार": दर्ता रकम दिने / लिने (advance-post), बाँकी रकम फिर्ता
     * (refund), बिलबाट खर्च फर्छ्योट (expense-settlement). Checked here and
     * again when it runs; posts a balanced voucher linked to the advance.
     * Always reviewed: filed as an approval request unless the user may approve.
     */
    public function post(Request $request, Advance $advance)
    {
        $this->allow('edit');

        $action = $request->input('action');
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(Advance::POSTINGS))],
            'date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'account' => 'required|integer',
            'evidence_id' => [$action === 'expense-settlement' ? 'required' : 'nullable', 'integer'],
            'reference' => 'required|string|max:100',
            'description' => 'required|string|max:255',
        ], [
            'reference.required' => 'विवरण र बिल/रसिद/निर्णयको सन्दर्भ लेख्नुहोस्। / Enter details and a document reference.',
            'description.required' => 'विवरण र बिल/रसिद/निर्णयको सन्दर्भ लेख्नुहोस्। / Enter details and a document reference.',
            'evidence_id.required' => 'पेश्कीमा बुझाएको सम्बन्धित बिल/प्रमाण छान्नुहोस्। / Select evidence submitted for this advance.',
        ]);
        // Refused now rather than after waiting for approval.
        $this->entries($advance, $data);
        $labels = ['advance-post' => ['दर्ता रकम दिने / लिने', 'Pay out / receive the registered amount'], 'refund' => ['बाँकी रकम फिर्ता', 'Refund the balance'], 'expense-settlement' => ['बिलबाट खर्च फर्छ्योट', 'Settle expense from a bill']];
        $done = Approvals::submit('advances', $data['action'], $advance, $data, $this, label: $labels[$data['action']], reason: $data['description']);

        return back()->with(Approvals::flash($done, $done['done'] ? __(':number posted', ['number' => $done['result']->number]) : ''));
    }

    /**
     * Settled in full at once: the advance accounted for, or the deposit
     * handed back. Always reviewed: filed as an approval request unless the
     * user may approve advances.
     */
    public function settle(Request $request, Advance $advance)
    {
        $this->allow('edit');
        abort_if($advance->settled_on, 422, __('Already settled'));

        $data = $request->validate(['settle_note' => 'nullable|string|max:255']);
        $done = Approvals::submit('advances', 'settle', $advance, $data, $this, label: ['पूरा फर्छ्योट गर्ने', 'Settle in full'], reason: $data['settle_note'] ?? null);

        return back()->with(Approvals::flash($done, __('Settled')));
    }

    /** The actions Approvals runs: at once, or when a request is approved. */
    public function replayApproval(string $action, Model $record, array $payload)
    {
        return match ($action) {
            'update' => $this->applyUpdate($record, $payload),
            'settle' => $record->update(['settle_note' => $payload['settle_note'] ?? null, 'settled_on' => today()]),
            'advance-post', 'refund', 'expense-settlement' => $this->postVoucher($record, $payload + ['action' => $action]),
        };
    }

    /** Money linked to it stays: a record with posted vouchers is not deleted. */
    public function destroy(Advance $advance)
    {
        $this->allow('delete');

        if ($advance->vouchers()->where('status', 'posted')->exists()) {
            return back()->with(['alert-type' => 'warning', 'message' => __('हिसाब जोडिएको अभिलेख हटाउन मिल्दैन; पहिले भौचर उल्ट्याउनुहोस्। / A record with linked accounting is not deleted; reverse its vouchers first.')]);
        }
        $advance->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }

    // ------------------------------------------------------------------

    /** The registration date cannot move past money already linked to it. */
    protected function checkDates(Advance $advance, $date)
    {
        $first = $advance->vouchers()->where('status', 'posted')->min('date');
        if ($first && Carbon::parse($date)->gt(Carbon::parse($first))) {
            throw ValidationException::withMessages(['date' => 'दर्ता मिति जोडिएको हिसाबभन्दा पछि भयो। / Registration date is after linked accounting.']);
        }
        if ($advance->due_date && Carbon::parse($date)->gt($advance->due_date)) {
            throw ValidationException::withMessages(['date' => 'दर्ता मिति तिर्ने म्यादभन्दा पछि भयो। / Registration date is after the due date.']);
        }
    }

    protected function applyUpdate(Advance $advance, array $payload)
    {
        $this->checkDates($advance, $payload['date']);
        $changes = collect($payload)->except('reason')->all();
        $before = collect($advance->only(array_keys($changes)))->map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v);
        $history = $advance->history ?? [];
        $history[] = [
            'date' => today()->toDateString(), 'reason' => $payload['reason'] ?? null, 'by' => Auth::user()?->name, 'at' => now()->format('Y-m-d H:i'),
            'changed' => collect($changes)->filter(fn ($v, $k) => (string) ($before[$k] ?? '') !== (string) ($v ?? ''))->keys()->values()->all(),
        ];

        return $advance->update($changes + ['history' => $history]);
    }

    /**
     * The voucher lines for a posting, checked as the reference checks it:
     * the party registered; the old linked accounting reconciled; dated on
     * or after the registration and the latest linked entry; funding no more
     * than registered, a refund or settlement no more than the balance, a
     * settlement no more than its bill; a real money account (and the cash
     * there); an expense account for a settlement.
     *
     * @return array{0: string, 1: array, 2: ?int} [voucher type, lines, evidence id]
     */
    protected function entries(Advance $advance, array $p)
    {
        $fail = fn ($message, $field = 'amount') => throw ValidationException::withMessages([$field => $message]);
        $advance->load('vouchers.entries');
        $report = $advance->report();
        $date = Carbon::parse($p['date'])->startOfDay();
        $value = round((float) $p['amount'], 2);
        $action = $p['action'];

        if (! $advance->party_id) {
            $fail('अभिलेखको सम्बन्धित पक्ष जाँच्नुहोस्। / Check the registered party.');
        }
        if ($report['status'] === 'review') {
            $fail('पुरानो जोडिएको हिसाब पहिले जाँच्नुहोस्। / Review the existing linked accounting first.');
        }
        if ($report['legacy']) {
            $fail('यो अभिलेख पहिले नै फर्छ्योट भएको छ। / This record is already settled.');
        }
        if ($date->lt($advance->date)) {
            $fail('कारोबारको मिति मूल अभिलेखभन्दा अगाडि छ। / Transaction precedes the record.', 'date');
        }
        if ($date->lt(Carbon::parse($report['latest']))) {
            $fail('कारोबारको मिति यस अभिलेखको पछिल्लो हिसाबभन्दा अगाडि नराख्नुहोस्। / Use a date on or after the latest linked transaction.', 'date');
        }
        $control = Advance::controlAccount($advance->kind)->id;
        $allowed = VoucherController::postable()->keyBy('id');
        $account = $allowed->get((int) $p['account']);

        if ($action === 'expense-settlement') {
            if ($advance->kind !== 'given') {
                $fail('दिएको पेश्कीमा मात्र खर्च फर्छ्योट हुन्छ। / Expense settlement is only for advances given.');
            }
            if ($value > $report['balance'] + 0.004) {
                $fail('बाँकी पेश्कीभन्दा बढी फर्छ्योट गर्न मिल्दैन। / Settlement exceeds the outstanding advance.');
            }
            if (! $account || $account->type !== 'expense') {
                $fail('खर्चको लेखा शीर्षक छान्नुहोस्। / Select an expense account.', 'account');
            }
            $evidence = $advance->settlements()->find($p['evidence_id'] ?? 0);
            if (! $evidence) {
                $fail('पेश्कीमा बुझाएको सम्बन्धित बिल/प्रमाण छान्नुहोस्। / Select evidence submitted for this advance.', 'evidence_id');
            }
            if ($evidence->amount > 0 && round($evidence->applied() + $value, 2) > $evidence->amount + 0.004) {
                $fail('यो प्रमाणको रकमभन्दा बढी फर्छ्योट भयो। / Settlement exceeds this evidence amount.');
            }

            return ['journal', [['ledger_account_id' => $account->id, 'debit' => $value, 'credit' => 0], ['ledger_account_id' => $control, 'debit' => 0, 'credit' => $value]], $evidence->id];
        }

        if ($action === 'advance-post' && round($report['original'] + $value, 2) > round($advance->amount, 2) + 0.004) {
            $fail('दर्ता रकमभन्दा बढी पेश्की/धरौटी चढाउन मिल्दैन। / Funding exceeds the registered amount.');
        }
        if ($action === 'refund' && $value > $report['balance'] + 0.004) {
            $fail('बाँकी रकमभन्दा बढी फिर्ता गर्न मिल्दैन। / Refund exceeds the balance.');
        }
        if (! $account || ! in_array($account->system, LedgerAccount::MONEY, true)) {
            $fail('वास्तविक नगद/बैंक/वालेट खाता छान्नुहोस्। / Select an active registered money account.', 'account');
        }
        // Money goes out: an advance / deposit given paid out, or one received refunded.
        $out = $action === 'advance-post' ? $advance->isGiven() : ! $advance->isGiven();
        if ($out && $account->system === 'cash') {
            $cash = (float) ((new Ledger)->balances()->get($account->id)['closing'] ?? 0);
            if ($cash < $value - 0.004) {
                $fail('नगद मौज्दात अपुग छ। / Insufficient cash.');
            }
        }
        $lines = $out
            ? [['ledger_account_id' => $control, 'debit' => $value, 'credit' => 0], ['ledger_account_id' => $account->id, 'debit' => 0, 'credit' => $value]]
            : [['ledger_account_id' => $account->id, 'debit' => $value, 'credit' => 0], ['ledger_account_id' => $control, 'debit' => 0, 'credit' => $value]];

        return [$out ? 'payment' : 'receipt', $lines, null];
    }

    /** The posting made: a voucher linked to the advance (and the bill it settles). */
    protected function postVoucher(Advance $advance, array $p)
    {
        [$type, $lines, $evidence] = $this->entries($advance, $p);

        return DB::transaction(function () use ($advance, $p, $type, $lines, $evidence) {
            $voucher = new Voucher([
                'type' => $type, 'status' => 'posted', 'number' => Voucher::nextNumber($type), 'date' => $p['date'],
                'party_id' => $advance->party_id, 'narration' => $p['description'], 'reference' => $p['reference'],
                'agreement_id' => $advance->agreement_id, 'amount' => round((float) $p['amount'], 2), 'created_by' => Auth::id(),
            ]);
            $voucher->forceFill(['advance_id' => $advance->id, 'advance_action' => $p['action'], 'advance_settlement_id' => $evidence])->save();
            $voucher->entries()->createMany($lines);

            // settled_on follows the money, so the dashboard's open advances stay right.
            $report = $advance->unsetRelation('vouchers')->report();
            $advance->update(['settled_on' => $report['status'] === 'resolved' ? $p['date'] : null]);

            return $voucher;
        });
    }

    protected function files(Request $request)
    {
        return collect($request->file('files', []))->map(fn ($f) => ['name' => $f->getClientOriginalName(), 'path' => $f->store('uploads/advances', 'public')])->values()->all();
    }
}
