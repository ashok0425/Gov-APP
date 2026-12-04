<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\Minute;
use App\Models\Office;
use App\Models\OfficeRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * कार्ययोजना (Work plan) of the Nepal Connect reference: built on the approved
 * annual budget. Pick a fiscal year (approved budgets only), then a program
 * ("sector / program"), and keep its plan — cost estimate (a reason when it
 * differs from the approved amount), site, who is responsible, the decision
 * and agreement behind it, dates, status and progress — beside the program's
 * real income and spending (entries tagged with it). One plan a program,
 * kept with the budget (budgets.plans) as the reference keeps planData.
 * The old free-form work-plan records stay readable on the same page.
 */
class PlanController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'plans';
            $this->needs('plans');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');
        $user = Auth::user();
        $budgets = Office::uses('budgets') ? Budget::where('status', 'approved')->latest('fiscal_year')->latest('id')->get() : collect();
        $actuals = Budget::actuals();

        return view('accounts.budgets.plans', [
            'records' => $budgets->map(fn ($b) => $this->data($b, $actuals[$b->id] ?? []))->values(),
            'decisions' => Office::uses('minutes') ? Minute::where('status', 'approved')->latest('date')->latest('id')->get(['id', 'number', 'title', 'date'])
                ->map(fn ($m) => ['id' => $m->id, 'label' => trim(($m->number ? $m->number.' · ' : '').$m->title.' · '.bs_date($m->date))])->values() : [],
            'agreements' => Office::uses('agreements') ? OfficeRecord::ofModule('agreements')->latest('date')->limit(500)->get(['id', 'title', 'reference', 'date'])
                ->map(fn ($r) => ['id' => $r->id, 'label' => trim(($r->reference ? $r->reference.' · ' : '').$r->title)])->values() : [],
            // The work-plan records of before, kept readable so nothing is lost.
            'old' => OfficeRecord::ofModule('plans')->latest('date')->latest('id')->limit(500)->get()->map(fn ($r) => [
                'id' => $r->id, 'title' => $r->title, 'responsible' => $r->responsible, 'amount' => $r->amount, 'progress' => $r->progress,
                'status' => OfficeRecord::MODULES['plans']['statuses'][$r->status] ?? [$r->status, $r->status],
                'start' => $r->start_date ? bs_date($r->start_date) : '', 'end' => $r->end_date ? bs_date($r->end_date) : '', 'body' => $r->body,
                'print' => route('accounts.office-records.print', $r),
            ])->values(),
            'statuses' => Budget::PLAN_STATUSES,
            'budgetsUrl' => Office::uses('budgets') && $user->can('budgets:view') ? route('accounts.budgets.index') : null,
            'open' => (int) $request->query('budget'),
            'openProgram' => $request->query('program'),
            'can' => ['create' => $user->can('plans:create'), 'edit' => $user->can('plans:edit')],
        ]);
    }

    /** Keeps the plan of one program of an approved budget. */
    public function store(Request $request, Budget $budget, $program)
    {
        $program = (int) $program;
        $plans = $budget->plans ?? [];
        $this->allow(isset($plans[$program]) ? 'edit' : 'create');
        $w = fn ($ne, $en) => Budget::words($ne, $en);
        $p = $budget->programs[$program] ?? null;
        if ($budget->status !== 'approved' || ! $p) {
            throw ValidationException::withMessages(['plan' => $w('स्वीकृत बजेट वा कार्यक्रम भेटिएन।', 'Approved budget or program not found.')]);
        }

        $data = $request->validate([
            'estimate' => 'required|numeric|min:0',
            'reason' => 'nullable|string|max:1000',
            'location' => 'nullable|string|max:255',
            'responsible' => 'nullable|string|max:255',
            'minute_id' => ['nullable', Rule::exists('minutes', 'id')->where('office_id', Office::currentId())->where('status', 'approved')->whereNull('deleted_at')],
            'agreement_id' => ['nullable', Rule::exists('office_records', 'id')->where('office_id', Office::currentId())->where('module', 'agreements')],
            'start' => 'nullable|date_format:Y-m-d',
            'end' => 'nullable|date_format:Y-m-d|after_or_equal:start',
            'progress' => ['required', Rule::in(array_keys(Budget::PLAN_STATUSES))],
            'percent' => 'nullable|numeric|min:0|max:100',
            'target' => 'nullable|string|max:5000',
        ], [
            'estimate.*' => $w('रकम र प्रगति जाँच्नुहोस्।', 'Check the amount and progress.'),
            'percent.*' => $w('रकम र प्रगति जाँच्नुहोस्।', 'Check the amount and progress.'),
            'end.after_or_equal' => $w('समाप्ति मिति सुरु मितिभन्दा अघि हुन मिल्दैन।', 'The end date cannot be before the start date.'),
            'minute_id.exists' => $w('स्वीकृत हस्ताक्षरयुक्त बैठक निर्णय छान्नुहोस्।', 'Select an approved signed meeting decision.'),
        ]);
        $estimate = round((float) $data['estimate'], 2);
        if (abs($estimate - (float) $p['amount']) > 0.004 && ! trim((string) ($data['reason'] ?? ''))) {
            throw ValidationException::withMessages(['reason' => $w('लागत फरक भए कारण लेख्नुहोस्।', 'Write the reason when the cost differs.')]);
        }

        $plans[$program] = [
            'estimate' => $estimate, 'reason' => trim((string) ($data['reason'] ?? '')),
            'location' => trim((string) ($data['location'] ?? '')), 'responsible' => trim((string) ($data['responsible'] ?? '')),
            'minute_id' => $data['minute_id'] ?? null, 'agreement_id' => $data['agreement_id'] ?? null,
            'start' => $data['start'] ?? null, 'end' => $data['end'] ?? null,
            'progress' => $data['progress'], 'percent' => round((float) ($data['percent'] ?? 0), 2),
            'target' => trim((string) ($data['target'] ?? '')), 'updated_by' => Auth::id(), 'updated_at' => now()->toDateTimeString(),
        ];
        $budget->update(['plans' => $plans]);
        \App\Models\OfficeDraft::mine('plans')->whereKey($request->input('draft_id'))->delete();

        return redirect()->route('accounts.plans.index', ['budget' => $budget->id, 'program' => $program])
            ->with(['alert-type' => 'success', 'message' => $w('कार्ययोजना सुरक्षित भयो।', 'Work plan saved.')]);
    }

    protected function data(Budget $b, array $actuals)
    {
        $plans = $b->plans ?? [];

        return [
            'id' => $b->id, 'year' => $b->fiscal_year, 'title' => $b->title, 'available' => $b->available,
            // For the period filter: when a plan was last kept (else when the budget was).
            'updated' => substr((string) (collect($plans)->pluck('updated_at')->filter()->max() ?? $b->updated_at?->toDateString() ?? ''), 0, 10),
            'programs' => collect($b->programs ?? [])->map(fn ($p, $i) => [
                'index' => $i, 'name' => $p['name'], 'sector' => $b->sectors[$p['sector']]['name'] ?? '', 'amount' => (float) $p['amount'],
                'income' => round($actuals[$i]['income'] ?? 0, 2), 'spent' => round($actuals[$i]['spent'] ?? 0, 2),
                'plan' => $plans[$i] ?? null,
            ])->values(),
            'store' => route('accounts.plans.store', [$b, '__PROGRAM__']),
        ];
    }
}
