<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\InvoiceSetting;
use App\Models\Minute;
use App\Models\Office;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * The annual budget (वार्षिक बजेट) in the Nepal Connect design: estimated
 * income → sector allocation → programs in each sector → the copy approved
 * by a meeting, signed and stamped. Saved, kept as an incomplete draft, or
 * printed; approved budgets are locked. Work plan sits beside it as a tab.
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

        $actuals = $this->actuals();

        return view('accounts.budgets.index', [
            'records' => Budget::with('minute:id,number,date,title')->latest('fiscal_year')->latest('id')->get()->map(fn ($b) => $this->data($b, $actuals))->values(),
            'minutes' => Office::uses('minutes') ? Minute::latest('date')->get(['id', 'number', 'date', 'title'])->map(fn ($m) => [
                'id' => $m->id, 'label' => trim(($m->number ? $m->number.' · ' : '').bs_date($m->date).' · '.$m->title), 'number' => $m->number, 'date' => $m->date?->toDateString(),
            ]) : [],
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
            throw ValidationException::withMessages(['budget' => __('An approved budget cannot be changed.')]);
        }

        $data = $request->validate([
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
        ];
        $draft = $request->boolean('draft');

        if (! $draft && ($problem = Budget::problem($values))) {
            throw ValidationException::withMessages(['budget' => __('The budget was not saved: :problem If it is not finished, keep it as a draft.', ['problem' => $problem])]);
        }
        if ($values['fiscal_year'] && Budget::where('fiscal_year', $values['fiscal_year'])->where('status', '!=', 'incomplete')
            ->when($budget, fn ($q) => $q->whereKeyNot($budget->id))->exists()) {
            throw ValidationException::withMessages(['budget' => __('This fiscal year already has a budget: open it from the records.')]);
        }

        $budget ??= new Budget(['created_by' => Auth::id()]);
        $budget->fill($values + ['status' => $draft ? 'incomplete' : 'draft'])->save();

        return redirect()->route('accounts.budgets.index', ['budget' => $budget->id])->with(['alert-type' => 'success',
            'message' => $draft ? __('The incomplete budget is kept as a draft.') : __('Budget saved. The meeting\'s approval is still to come.')]);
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
            throw ValidationException::withMessages(['budget' => __('This budget is already approved.')]);
        }
        if ($problem = Budget::problem($budget->only(['fiscal_year', 'opening', 'incomes', 'sectors', 'programs']))) {
            throw ValidationException::withMessages(['budget' => __('Complete the budget before approving it: :problem', ['problem' => $problem])]);
        }

        $file = $request->file('signed');
        $budget->update([
            'status' => 'approved', 'minute_id' => $data['minute_id'] ?? null, 'decision_no' => $data['decision_no'], 'decision_date' => $data['decision_date'],
            'signed_file' => $file->store('uploads/budgets', 'public'), 'signed_name' => $file->getClientOriginalName(),
            'approved_by' => Auth::id(), 'approved_at' => now(),
        ]);

        return redirect()->route('accounts.budgets.index', ['budget' => $budget->id])->with(['alert-type' => 'success', 'message' => __('The budget approved by the meeting is kept in the records.')]);
    }

    public function destroy(Budget $budget)
    {
        $this->allow('delete');
        if ($budget->status === 'approved') {
            return back()->with(['alert-type' => 'error', 'message' => __('An approved budget cannot be changed.')]);
        }
        $budget->delete();

        return redirect()->route('accounts.budgets.index')->with(['alert-type' => 'success', 'message' => __(':name deleted', ['name' => $budget->auditLabel()])]);
    }

    public function print(Budget $budget)
    {
        $this->allow('view');

        return view('accounts.budgets.print', ['budget' => $budget, 'settings' => InvoiceSetting::current()]);
    }

    /**
     * What income and expenses linked to each programme came to (an income
     * or expense entry names its programme): [budget id => [index => [income, spent]]].
     */
    protected function actuals()
    {
        $out = [];
        \App\Models\Invoice::whereIn('type', ['income', 'expense'])->where('pos', 'like', '%budget_id%')->get(['id', 'type', 'total', 'tax_amount', 'pos'])
            ->each(function ($i) use (&$out) {
                $link = $i->pos['budget'] ?? null;
                if (! isset($link['budget_id'])) {
                    return;
                }
                $row = &$out[$link['budget_id']][$link['program']];
                $row ??= ['income' => 0.0, 'spent' => 0.0];
                $row[$i->type === 'income' ? 'income' : 'spent'] += round($i->total - $i->tax_amount, 2);
            });

        return $out;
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
            'updated' => $b->updated_at?->toDateString(), 'updated_bs' => $b->updated_at ? bs_date($b->updated_at) : '',
            'print' => route('accounts.budgets.print', $b), 'approve' => route('accounts.budgets.approve', $b), 'destroy' => route('accounts.budgets.destroy', $b),
        ];
    }
}
