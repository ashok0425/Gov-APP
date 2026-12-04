<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\BudgetRevision;
use App\Models\InvoiceSetting;
use App\Models\Minute;
use App\Models\Office;
use App\Models\OfficeRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The annual budget (वार्षिक बजेट) in the Nepal Connect design: estimated
 * income → sector allocation → programs in each sector → the copy approved
 * by a meeting, signed and stamped. Saved, kept as an incomplete draft, or
 * printed; approved budgets are locked — changed after that only by a
 * revision (संशोधन / रकमान्तर) backed by a signed meeting decision. Work plan
 * sits beside it as a tab (PlanController).
 */
class BudgetController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'budgets';
            $this->needs('budgets');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');
        $user = Auth::user();

        $actuals = Budget::actuals();
        $minutes = Office::uses('minutes') ? Minute::latest('date')->latest('id')->get(['id', 'number', 'date', 'title', 'status']) : collect();

        return view('accounts.budgets.index', [
            'records' => Budget::with(['minute:id,number,date,title', 'revisions.minute:id,number,title,date', 'revisions.creator:id,name'])->latest('fiscal_year')->latest('id')->get()->map(fn ($b) => $this->data($b, $actuals))->values(),
            'minutes' => $minutes->map(fn ($m) => [
                'id' => $m->id, 'label' => trim(($m->number ? $m->number.' · ' : '').bs_date($m->date).' · '.$m->title), 'number' => $m->number, 'date' => $m->date?->toDateString(),
                'print' => route('accounts.minutes.print', $m),
            ])->values(),
            // A revision stands on an approved, signed meeting decision (the reference's NCPlanningLinks 'meeting').
            'decisions' => $minutes->where('status', 'approved')->map(fn ($m) => [
                'id' => $m->id, 'label' => trim(($m->number ? $m->number.' · ' : '').$m->title.' · '.bs_date($m->date)), 'date' => $m->date?->toDateString(),
            ])->values(),
            'agreements' => Office::uses('agreements') ? OfficeRecord::ofModule('agreements')->latest('date')->limit(500)->get()->map(fn ($r) => [
                'id' => $r->id, 'label' => trim(($r->reference ? $r->reference.' · ' : '').$r->title.' · '.($r->date ? bs_date($r->date) : '')), 'print' => route('accounts.office-records.print', $r),
            ])->values() : [],
            'kinds' => BudgetRevision::KINDS,
            'plansUrl' => Office::uses('plans') && $user->can('plans:view') ? route('accounts.plans.index') : null,
            'open' => (int) $request->query('budget'),
            'can' => [
                'create' => $user->can('budgets:create'), 'edit' => $user->can('budgets:edit'),
                'delete' => $user->can('budgets:delete'), 'approve' => $user->can('budgets:approve'),
            ],
        ]);
    }

    /** Saves a new budget, or one not yet approved: complete, or as an incomplete draft. */
    public function store(Request $request)
    {
        $budget = $request->filled('id') ? Budget::findOrFail($request->input('id')) : null;
        $this->allow($budget ? 'edit' : 'create');
        if ($budget?->status === 'approved') {
            throw ValidationException::withMessages(['budget' => Budget::words('स्वीकृत बजेट परिवर्तन गर्न मिल्दैन; संशोधन / रकमान्तरबाट मात्र।', 'An approved budget cannot be changed; only through a revision / transfer.')]);
        }

        $data = $request->validate([
            'ref_minute_id' => ['nullable', $this->ours('minutes')],
            'ref_agreement_id' => ['nullable', Rule::exists('office_records', 'id')->where('office_id', Office::currentId())->where('module', 'agreements')],
            'ref_note' => 'nullable|string|max:500',
            'fiscal_year' => 'nullable|string|max:20',
            'title' => 'nullable|string|max:255',
            'opening' => 'nullable|numeric|min:0',
            'description' => 'nullable|string|max:255',
            'incomes' => 'nullable|array|max:100',
            'incomes.*.name' => 'nullable|string|max:255',
            'incomes.*.amount' => 'nullable|numeric|min:0',
            'sectors' => 'nullable|array|max:100',
            'sectors.*.name' => 'nullable|string|max:255',
            'sectors.*.amount' => 'nullable|numeric|min:0',
            'programs' => 'nullable|array|max:300',
            'programs.*.name' => 'nullable|string|max:255',
            'programs.*.amount' => 'nullable|numeric|min:0',
            'programs.*.sector' => 'nullable|integer|min:0',
            'draft' => 'nullable|boolean',
        ]);

        $rows = fn ($list, $sector = false) => collect($list ?? [])->values()->map(fn ($r) => ['name' => trim((string) ($r['name'] ?? '')), 'amount' => round((float) ($r['amount'] ?? 0), 2)]
            + ($sector ? ['sector' => (int) ($r['sector'] ?? 0)] : []))->all();
        $values = [
            'fiscal_year' => trim((string) ($data['fiscal_year'] ?? '')),
            'title' => trim((string) ($data['title'] ?? '')) ?: 'वार्षिक बजेट',
            'opening' => round((float) ($data['opening'] ?? 0), 2),
            'description' => $data['description'] ?? null,
            'incomes' => $rows($data['incomes'] ?? []),
            'sectors' => $rows($data['sectors'] ?? []),
            'programs' => $rows($data['programs'] ?? [], true),
            'ref_minute_id' => $data['ref_minute_id'] ?? null,
            'ref_agreement_id' => $data['ref_agreement_id'] ?? null,
            'ref_note' => trim((string) ($data['ref_note'] ?? '')) ?: null,
        ];
        $draft = $request->boolean('draft');

        if (! $draft && ($problem = Budget::problem($values))) {
            throw ValidationException::withMessages(['budget' => Budget::words('बजेट सेभ भएन: '.$problem.' अधुरो भए मस्यौदामा राख्नुहोस्।', 'The budget was not saved: '.$problem.' If it is not finished, keep it as a draft.')]);
        }
        if ($values['fiscal_year'] && Budget::where('fiscal_year', $values['fiscal_year'])->where('status', '!=', 'incomplete')
            ->when($budget, fn ($q) => $q->whereKeyNot($budget->id))->exists()) {
            throw ValidationException::withMessages(['budget' => Budget::words('यो आर्थिक वर्षको बजेट पहिले नै छ; अभिलेखबाट खोल्नुहोस्।', 'This fiscal year already has a budget: open it from the records.')]);
        }

        $budget ??= new Budget(['created_by' => Auth::id()]);
        $budget->fill($values + ['status' => $draft ? 'incomplete' : 'draft'])->save();

        return redirect()->route('accounts.budgets.index', ['budget' => $budget->id])->with(['alert-type' => 'success',
            'message' => $draft ? Budget::words('अधुरो बजेट मस्यौदामा राखियो।', 'The incomplete budget is kept as a draft.') : Budget::words('बजेट सेभ भयो। बैठकको स्वीकृति बाँकी छ।', 'Budget saved. The meeting\'s approval is still to come.')]);
    }

    /** Approved by a meeting decision, with the signed and stamped copy: locked from then on. */
    public function approve(Request $request, Budget $budget)
    {
        $this->allow('approve');
        $data = $request->validate([
            'minute_id' => ['nullable', $this->ours('minutes')],
            'decision_no' => 'required|string|max:100',
            'decision_date' => 'required|date',
            'signed' => 'required|file|max:3072|mimes:pdf,jpg,jpeg,png,webp',
        ]);
        if ($budget->status === 'approved') {
            throw ValidationException::withMessages(['budget' => Budget::words('यो बजेट पहिले नै स्वीकृत छ।', 'This budget is already approved.')]);
        }
        if ($problem = Budget::problem($budget->only(['fiscal_year', 'opening', 'incomes', 'sectors', 'programs']))) {
            throw ValidationException::withMessages(['budget' => Budget::words('स्वीकृत गर्नुअघि बजेट पूरा गर्नुहोस्: '.$problem, 'Complete the budget before approving it: '.$problem)]);
        }

        $file = $request->file('signed');
        $budget->update([
            'status' => 'approved', 'minute_id' => $data['minute_id'] ?? null, 'decision_no' => $data['decision_no'], 'decision_date' => $data['decision_date'],
            'signed_file' => $file->store('uploads/budgets', 'public'), 'signed_name' => $file->getClientOriginalName(),
            'approved_by' => Auth::id(), 'approved_at' => now(),
        ]);

        return redirect()->route('accounts.budgets.index', ['budget' => $budget->id])->with(['alert-type' => 'success', 'message' => Budget::words('बैठकबाट स्वीकृत बजेट अभिलेखमा सुरक्षित भयो।', 'The budget approved by the meeting is kept in the records.')]);
    }

    public function destroy(Budget $budget)
    {
        $this->allow('delete');
        if ($budget->status === 'approved') {
            return back()->with(['alert-type' => 'error', 'message' => Budget::words('स्वीकृत बजेट हटाउन मिल्दैन।', 'An approved budget cannot be deleted.')]);
        }
        $budget->delete();

        return redirect()->route('accounts.budgets.index')->with(['alert-type' => 'success', 'message' => Budget::words($budget->auditLabel().' हटाइयो', $budget->auditLabel().' deleted')]);
    }

    /**
     * स्वीकृत बजेट संशोधन / रकमान्तर, as the reference's revise(): by a signed
     * meeting decision only, dated no earlier than that decision or the last
     * revision; a transfer moves money between two programs (the total
     * stays), an increase or decrease changes one. The program's sector moves
     * with it. No program may drop below what it has spent plus what its
     * agreements still commit beyond what is billed under them, and if the sectors then come to more than the money
     * available, the extra funding source named covers the difference.
     */
    public function revise(Request $request, Budget $budget)
    {
        $this->allow('approve');
        $w = fn ($ne, $en) => Budget::words($ne, $en);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(BudgetRevision::KINDS))],
            'source_program' => 'nullable|required_if:kind,transfer|integer|min:0',
            'target_program' => 'required|integer|min:0',
            'amount' => ['required', 'numeric', 'min:0.01', 'regex:/^\d+(\.\d{1,2})?$/'],
            'date' => 'required|date_format:Y-m-d',
            'minute_id' => ['required', Rule::exists('minutes', 'id')->where('office_id', Office::currentId())->where('status', 'approved')->whereNull('deleted_at')],
            'funding_source' => 'nullable|string|max:255',
            'reason' => 'required|string|max:2000',
        ], [
            'minute_id.required' => $w('हस्ताक्षरयुक्त बैठक निर्णय छान्नुहोस्।', 'Choose the signed meeting decision.'),
            'minute_id.exists' => $w('स्वीकृत हस्ताक्षरयुक्त बैठक निर्णय छान्नुहोस्।', 'Select an approved signed meeting decision.'),
            'reason.required' => $w('संशोधनको कारण लेख्नुहोस्।', 'Write the reason for the revision.'),
            'amount.*' => $w('सही रकम राख्नुहोस् (दुई दशमलवसम्म)।', 'Enter a positive amount with up to two decimals.'),
        ]);
        $fail = fn ($ne, $en) => throw ValidationException::withMessages(['revision' => $w($ne, $en)]);

        if ($budget->status !== 'approved') {
            $fail('स्वीकृत बजेट मात्र संशोधन गर्न मिल्छ।', 'Only an approved budget can be revised.');
        }
        $minute = Minute::find($data['minute_id']);
        $last = $budget->revisions()->latest('date')->first();
        if ($data['date'] < ($minute->date?->toDateString() ?? '') || ($last && $data['date'] < $last->date->toDateString())) {
            $fail('संशोधनको मिति मिलाउनुहोस्: बैठक निर्णय वा अघिल्लो संशोधनभन्दा अघिको हुन मिल्दैन।', 'Check the revision date: it cannot be before the meeting decision or the previous revision.');
        }
        $programs = $budget->programs ?? [];
        $target = (int) $data['target_program'];
        $source = $data['kind'] === 'transfer' ? (int) $data['source_program'] : null;
        if (! isset($programs[$target]) || ($source !== null && (! isset($programs[$source]) || $source === $target))) {
            $fail('कार्यक्रम र संशोधन प्रकार जाँच्नुहोस्।', 'Check the programs and the revision type.');
        }

        $before = ['incomes' => $budget->incomes ?? [], 'sectors' => $budget->sectors ?? [], 'programs' => $programs];
        $incomes = $before['incomes'];
        $sectors = $before['sectors'];
        $amount = round((float) $data['amount'], 2);
        $change = function ($i, $by) use (&$programs, &$sectors) {
            $programs[$i]['amount'] = round((float) $programs[$i]['amount'] + $by, 2);
            $s = $programs[$i]['sector'];
            $sectors[$s]['amount'] = round((float) ($sectors[$s]['amount'] ?? 0) + $by, 2);
        };
        if ($source !== null) {
            $change($source, -$amount);
            $change($target, $amount);
        } else {
            $change($target, $data['kind'] === 'increase' ? $amount : -$amount);
        }

        $spent = Budget::actuals()[$budget->id] ?? [];
        $committed = $budget->committed();
        foreach ($programs as $i => $p) {
            $floor = round((float) ($spent[$i]['spent'] ?? 0) + (float) ($committed[$i] ?? 0), 2);
            if ($p['amount'] < 0 || $p['amount'] + 0.004 < $floor) {
                $fail('खर्च र बाँकी सम्झौता प्रतिबद्धताभन्दा बजेट कम गर्न मिल्दैन। ('.$p['name'].')', 'Allocation cannot fall below spending and outstanding commitments ('.$p['name'].').');
            }
        }
        $available = round((float) $budget->opening + collect($incomes)->sum('amount'), 2);
        $allocated = round(collect($sectors)->sum('amount'), 2);
        if ($allocated > $available + 0.004) {
            $funding = trim((string) ($data['funding_source'] ?? ''));
            if ($funding === '') {
                $fail('थप अनुमानित स्रोतको नाम लेख्नुहोस्।', 'Enter the additional estimated funding source.');
            }
            $incomes[] = ['name' => $funding, 'amount' => round($allocated - $available, 2)];
        }

        DB::transaction(function () use ($budget, $data, $source, $target, $amount, $minute, $before, $incomes, $sectors, $programs) {
            $budget->update(['incomes' => $incomes, 'sectors' => $sectors, 'programs' => $programs]);
            $budget->revisions()->create([
                'kind' => $data['kind'], 'source_program' => $source, 'target_program' => $target, 'amount' => $amount,
                'date' => $data['date'], 'minute_id' => $minute->id, 'funding_source' => trim((string) ($data['funding_source'] ?? '')) ?: null,
                'reason' => trim($data['reason']), 'before' => $before, 'after' => compact('incomes', 'sectors', 'programs'), 'created_by' => Auth::id(),
            ]);
        });

        return redirect()->route('accounts.budgets.index', ['budget' => $budget->id, 'revise' => 1])->with(['alert-type' => 'success', 'message' => $w('संशोधन सुरक्षित भयो।', 'Revision saved.')]);
    }

    public function print(Budget $budget)
    {
        $this->allow('view');

        return view('accounts.budgets.print', ['budget' => $budget, 'settings' => InvoiceSetting::current()]);
    }

    protected function data(Budget $b, array $actuals = [])
    {
        return [
            'actuals' => (object) ($actuals[$b->id] ?? []),
            'id' => $b->id, 'year' => $b->fiscal_year, 'title' => $b->title, 'opening' => $b->opening, 'description' => $b->description,
            'incomes' => $b->incomes ?? [], 'sectors' => $b->sectors ?? [], 'programs' => $b->programs ?? [],
            'status' => $b->status, 'available' => $b->available, 'allocated' => $b->allocated,
            'minute_id' => $b->minute_id, 'minute' => $b->minute ? trim(($b->minute->number ? $b->minute->number.' · ' : '').$b->minute->title) : null,
            'decision_no' => $b->decision_no, 'decision_date' => $b->decision_date?->toDateString(), 'decision_bs' => $b->decision_date ? bs_date($b->decision_date) : null,
            'signed' => $b->signed_file ? ['name' => $b->signed_name, 'url' => asset('storage/'.$b->signed_file)] : null,
            'ref_minute_id' => $b->ref_minute_id, 'ref_agreement_id' => $b->ref_agreement_id, 'ref_note' => $b->ref_note,
            'revisions' => $b->revisions->map(fn ($r) => [
                'id' => $r->id, 'no' => 'REV-'.$r->id, 'kind' => $r->kind, 'source' => $r->source_program, 'target' => $r->target_program, 'amount' => $r->amount,
                'date' => $r->date?->toDateString(), 'bs' => $r->date ? bs_date($r->date) : '', 'funding' => $r->funding_source, 'reason' => $r->reason,
                'decision' => $r->minute ? trim(($r->minute->number ? $r->minute->number.' · ' : '').$r->minute->title) : null, 'by' => $r->creator?->name,
            ])->values(),
            'revise' => route('accounts.budgets.revise', $b),
            'updated' => $b->updated_at?->toDateString(), 'updated_bs' => $b->updated_at ? bs_date($b->updated_at) : '',
            'print' => route('accounts.budgets.print', $b), 'approve' => route('accounts.budgets.approve', $b), 'destroy' => route('accounts.budgets.destroy', $b),
        ];
    }
}
