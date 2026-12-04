<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetEvent;
use App\Models\Budget;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Minute;
use App\Models\MoneyAccount;
use App\Models\Office;
use App\Models\OfficeDraft;
use App\Models\OfficeRecord;
use App\Models\Party;
use App\Models\Payment;
use App\Support\Accounts\Approvals;
use App\Support\Accounts\ReplaysApprovals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Assets & supplies (सम्पत्ति / जिन्सी) in the Nepal Connect design: one page
 * with the figures, "new registration / action" (register, or pick a record
 * and what to do to it), and the records with search, filters and CSV.
 * Registering moves no money; the actions post to the books (AssetEvent).
 */
class AssetController extends Controller implements ReplaysApprovals
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'assets';
            $this->needs('assets');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');
        $user = Auth::user();

        $assets = Asset::with(['events.invoice', 'events.party:id,name', 'events.creator:id,name'])->latest('date')->latest('id')->get();

        return view('accounts.assets.index', [
            'records' => $assets->map(fn ($a) => $this->data($a))->values(),
            'suppliers' => Party::ofType('supplier')->active()->orderBy('name')->get(['id', 'name'])->map(fn ($p) => [$p->id, $p->name]),
            'moneyAccounts' => MoneyAccount::active()->orderBy('name')->get()->map(fn ($a) => [$a->id, $a->label, $a->kind]),
            'programs' => Office::uses('budgets') ? Budget::programOptions() : [],
            'agreements' => Office::uses('agreements') ? OfficeRecord::ofModule('agreements')->latest('date')->get(['id', 'title', 'reference'])->map(fn ($r) => [$r->id, trim(($r->reference ? $r->reference.' · ' : '').$r->title), route('accounts.office-records.print', $r)]) : [],
            'minutes' => Office::uses('minutes') ? Minute::options()->map(fn ($m) => [$m->id, trim($m->number.' · '.$m->title.' · '.($m->date ? bs_date($m->date) : ''), ' ·'), route('accounts.minutes.print', $m)])->values() : [],
            'funds' => $this->funds(),
            'methods' => Payment::METHODS,
            'focus' => (int) $request->query('asset'),
            'can' => ['create' => $user->can('assets:create'), 'edit' => $user->can('assets:edit'), 'delete' => $user->can('assets:delete'), 'approve' => Approvals::canApprove('assets')],
        ]);
    }

    /** A new registration: nothing posted yet. */
    public function store(Request $request)
    {
        $this->allow('create');
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'date' => 'required|date',
            'kind' => ['required', Rule::in(array_keys(Asset::KINDS))],
            'cost' => 'required|numeric|min:0',
            'quantity' => 'required|numeric|gt:0',
            'unit' => 'required|string|max:40',
            'location' => 'nullable|string|max:255',
            'reference' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:5000',
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xlsx',
        ] + $this->linkRules());

        $asset = DB::transaction(function () use ($data, $request) {
            $asset = new Asset(collect($data)->except('files')->all() + ['status' => 'active', 'created_by' => Auth::id()]);
            $asset->code = Asset::nextCode();
            $asset->files = $this->storeFiles($request);
            $asset->save();
            // Saved for real: the draft it came from is done with.
            OfficeDraft::mine('assets')->whereKey($request->input('draft_id'))->delete();

            return $asset;
        });

        return $this->back($this->w($asset->code.' '.$asset->name.' दर्ता भयो', $asset->code.' '.$asset->name.' saved'), $asset);
    }

    /**
     * One of the actions on a record (AssetEvent::ACTIONS). As the reference's
     * NCAccess: every posting (acquire, pay, depreciate, issue, dispose,
     * reverse) — and an edit once the asset is in the books — waits as a
     * request (APR-…) unless the user may approve assets. A request is tried
     * first and rolled back, so what would be refused is refused at once.
     */
    public function act(Request $request, Asset $asset, $action)
    {
        abort_unless(array_key_exists($action, AssetEvent::ACTIONS), 404);
        $this->allow('edit');
        $asset->load('events.invoice');

        $data = $request->validate($this->rulesFor($action, $asset));
        if (in_array($action, ['acquire', 'dispose'], true)) {
            $data['stored_files'] = $this->storeFiles($request);
        }
        $posted = (bool) $asset->acquisition();
        if (Approvals::needsReview('assets', $action, $posted) && ! Approvals::canApprove('assets')) {
            DB::beginTransaction();
            try {
                $this->replayApproval($action, $asset, $data);
            } finally {
                DB::rollBack();
            }
            $asset->refresh()->load('events.invoice');
        }
        $label = AssetEvent::ACTIONS[$action];
        $done = DB::transaction(fn () => Approvals::submit('assets', $action, $asset, $data, $this, posted: $posted, label: $label,
            reason: $data['description'] ?? $data['reason'] ?? null));

        return redirect()->route('accounts.assets.index', ['asset' => $asset->id])
            ->with(Approvals::flash($done, $done['done'] ? (string) $done['result'] : ''));
    }

    /** Runs an action now, or later when its approval request is approved — with exactly the payload filed. */
    public function replayApproval(string $action, Model $record, array $payload)
    {
        $record->load('events.invoice');

        return $this->{'do'.ucfirst($action)}($payload, $record);
    }

    public function destroy(Asset $asset)
    {
        $this->allow('delete');
        if ($asset->events()->get()->contains(fn ($e) => $e->counts())) {
            return back()->with(['alert-type' => 'error', 'message' => $this->w('यस सम्पत्तिको हिसाब चढेको छ; पहिले ती रद्द गर्नुहोस्।', 'This asset has postings in the books: cancel them first.')]);
        }
        foreach ($asset->files ?? [] as $file) {
            Storage::disk('public')->delete($file['path']);
        }
        $asset->delete();

        return $this->back($this->w($asset->code.' '.$asset->name.' हटाइयो', $asset->code.' '.$asset->name.' deleted'));
    }

    // ------------------------------------------------------------------ the actions

    protected function doAcquire(array $data, Asset $asset)
    {
        $this->refuse($asset->status === 'disposed', $this->w('यो सम्पत्ति पहिले नै बिक्री / हटाइएको छ।', 'This asset is already sold / removed.'));
        $this->refuse((bool) $asset->acquisition(), $this->w('यो सम्पत्ति पहिले नै हिसाबमा आइसकेको छ।', 'This asset is already in the books.'));
        $this->refuse($asset->cost <= 0, $this->w('हिसाबमा ल्याउनुअघि अभिलेखमा लागत राख्नुहोस्।', 'Enter the cost on the record before bringing it into the books.'));

        $event = new AssetEvent([
            'action' => 'acquire', 'basis' => $data['basis'], 'date' => $data['date'], 'amount' => $asset->cost,
            'party_id' => $data['party_id'] ?? null, 'description' => $data['description'],
            'agreement_id' => $data['agreement_id'] ?? null, 'fund' => $data['fund'] ?? null, 'files' => $data['stored_files'] ?? [], 'created_by' => Auth::id(),
        ]);
        if (! empty($data['program'])) {
            [$event->budget_id, $event->budget_program] = array_map('intval', explode(':', $data['program']));
        }

        if ($data['basis'] === 'purchase') {
            $invoice = Invoice::record('expense', [
                'kind' => 'asset',
                'party_id' => $data['party_id'] ?? null,
                'date' => $data['date'],
                'due_date' => $data['due'] ?? null,
                'note' => $asset->code.' — '.$data['description'],
            ], [[$asset->name, 1, $asset->cost]]);
            $event->invoice_id = $invoice->id;
        }
        $asset->events()->save($event);
        $asset->update(['status' => 'in-use']);

        return $this->w($asset->code.' हिसाबमा ल्याइयो', $asset->code.' brought into the books').(isset($invoice) ? ' · '.$invoice->number : '');
    }

    protected function doPay(array $data, Asset $asset)
    {
        $invoice = $asset->acquisition()?->invoice;
        $this->refuse(! $invoice, $this->w('यस सम्पत्तिको तिर्न बाँकी खरिद बिल छैन।', 'There is no purchase bill on this asset to pay.'));
        $this->refuse($data['amount'] > $invoice->due + 0.001, $this->w('भुक्तानी बाँकी रकमभन्दा बढी भयो; बाँकी रु. '.number_format($invoice->due, 2).' मात्र।', 'The payment is more than what is due: only Rs. '.number_format($invoice->due, 2).'.'));

        $payment = $invoice->payments()->create([
            'type' => 'expense', 'party_id' => $invoice->party_id, 'date' => $data['date'], 'amount' => round($data['amount'], 2),
            'method' => $data['method'], 'money_account_id' => $data['money_account_id'] ?? null,
            'note' => $asset->code.' — '.$data['description'], 'created_by' => Auth::id(),
        ]);
        $invoice->refreshPaid();
        $asset->events()->create([
            'action' => 'pay', 'date' => $data['date'], 'amount' => $payment->amount, 'invoice_id' => $invoice->id, 'payment_id' => $payment->id,
            'method' => $data['method'], 'money_account_id' => $data['money_account_id'] ?? null, 'description' => $data['description'], 'created_by' => Auth::id(),
        ]);

        return $this->w('भुक्तानी चढाइयो', 'Payment recorded');
    }

    protected function doDepreciate(array $data, Asset $asset)
    {
        $this->refuse($asset->kind !== 'asset', $this->w('स्थिर सम्पत्तिको मात्र मूल्यह्रास हुन्छ।', 'Only fixed assets are depreciated.'));
        $this->refuse(! $asset->acquisition(), $this->w('पहिले सम्पत्ति हिसाबमा ल्याउनुहोस्।', 'Bring the asset into the books first.'));
        $this->refuse((bool) $asset->disposal(), $this->w('यो सम्पत्ति पहिले नै बिक्री / हटाइएको छ।', 'This asset is already sold / removed.'));
        $this->refuse($asset->live()->where('action', 'depreciate')->contains('period', $data['period']), $this->w($data['period'].' को मूल्यह्रास पहिले नै चढेको छ।', 'Depreciation for '.$data['period'].' is already posted.'));
        $this->refuse($data['amount'] > $asset->bookValue() + 0.001, $this->w('मूल्यह्रास किताबी मूल्य (रु. '.number_format($asset->bookValue(), 2).') भन्दा बढी हुन सक्दैन।', 'Depreciation cannot be more than the book value (Rs. '.number_format($asset->bookValue(), 2).').'));

        $asset->events()->create($data + ['action' => 'depreciate', 'created_by' => Auth::id()]);

        return $this->w('मूल्यह्रास चढाइयो', 'Depreciation posted');
    }

    protected function doIssue(array $data, Asset $asset)
    {
        $this->refuse($asset->kind !== 'supply', $this->w('प्रयोग सामग्री मात्र निकासा गरिन्छ।', 'Only office supplies are issued for use.'));
        $this->refuse(! $asset->acquisition(), $this->w('पहिले सामग्री हिसाबमा ल्याउनुहोस्।', 'Bring the supplies into the books first.'));
        $this->refuse((bool) $asset->disposal(), $this->w('यो सम्पत्ति पहिले नै बिक्री / हटाइएको छ।', 'This asset is already sold / removed.'));
        $left = round($asset->quantity - $asset->issued(), 3);
        $this->refuse($data['quantity'] > $left + 0.0001, $this->w(($left + 0).' '.$asset->unit.' मात्र बाँकी छ।', 'Only '.($left + 0).' '.$asset->unit.' left.'));

        $asset->events()->create($data + ['action' => 'issue', 'amount' => round($data['quantity'] * $asset->unitCost(), 2), 'created_by' => Auth::id()]);

        return $this->w('सामग्री निकासा भयो', 'Supplies issued');
    }

    protected function doDispose(array $data, Asset $asset)
    {
        $this->refuse($asset->status === 'disposed', $this->w('यो सम्पत्ति पहिले नै बिक्री / हटाइएको छ।', 'This asset is already sold / removed.'));
        $this->refuse($asset->due() > 0.004, $this->w('बिक्री / हटाउनुअघि खरिद बिल तिर्नुहोस् वा रद्द गर्नुहोस्।', 'Pay or cancel the purchase bill before selling or removing the asset.'));

        $asset->events()->create([
            'action' => 'dispose', 'date' => $data['date'], 'amount' => round((float) ($data['amount'] ?? 0), 2),
            'method' => $data['method'] ?? 'cash', 'money_account_id' => $data['money_account_id'] ?? null,
            'description' => $data['description'], 'files' => $data['stored_files'] ?? [], 'created_by' => Auth::id(),
        ]);
        $asset->update(['status' => 'disposed']);

        return $this->w($asset->code.' बिक्री / हटाइयो', $asset->code.' sold / removed');
    }

    /** Takes back one posting; the latest ones first where later ones lean on it. */
    protected function doReverse(array $data, Asset $asset)
    {
        $event = $asset->events->firstWhere('id', (int) $data['event_id']);
        $this->refuse(! $event || ! $event->counts(), $this->w('त्यो कारोबार पहिले नै रद्द भइसकेको छ।', 'That posting is already cancelled.'));
        $live = $asset->live();
        $this->refuse($event->action !== 'dispose' && $live->contains('action', 'dispose'), $this->w('पहिले बिक्री / हटाउने कारोबार रद्द गर्नुहोस्।', 'Cancel the sale / removal first.'));
        if ($event->action === 'acquire') {
            $this->refuse($live->whereIn('action', ['pay', 'depreciate', 'issue'])->isNotEmpty(), $this->w('पहिले यसमा भएका भुक्तानी, मूल्यह्रास र निकासा रद्द गर्नुहोस्।', 'Cancel the payments, depreciation and supplies issued on it first.'));
            $event->invoice?->delete();
        }
        if ($event->action === 'pay' && $event->payment_id) {
            Payment::find($event->payment_id)?->delete();
            $event->invoice?->refreshPaid();
        }
        $event->update(['reversed_at' => now()]);
        $asset->events()->create(['action' => 'reverse', 'reverses_id' => $event->id, 'date' => $data['date'], 'amount' => $event->amount, 'description' => $data['description'], 'created_by' => Auth::id()]);

        $asset->load('events.invoice');
        $asset->update(['status' => $asset->disposal() ? 'disposed' : ($asset->acquisition() ? 'in-use' : 'active')]);

        return $this->w('कारोबार रद्द भयो', 'Posting cancelled');
    }

    /** Details corrected; cost, quantity and kind only while nothing is posted. */
    protected function doUpdate(array $data, Asset $asset)
    {
        $posted = (bool) $asset->acquisition();
        $asset->update(collect($data)->except('reason')->all());
        $asset->events()->create(['action' => 'update', 'date' => today(), 'description' => $data['reason'] ?? null, 'created_by' => Auth::id()]);

        return $this->w($asset->code.' '.$asset->name.' सच्याइयो', $asset->code.' '.$asset->name.' saved');
    }

    // ------------------------------------------------------------------

    /** What each action asks for (AssetEvent::ACTIONS). */
    protected function rulesFor($action, Asset $asset)
    {
        if ($action === 'acquire') {
            return [
                'basis' => ['required', Rule::in(array_keys(AssetEvent::BASES))],
                'party_id' => ['nullable', $this->ours('parties')],
                'date' => 'required|date',
                'due' => 'nullable|date|after_or_equal:date',
                'description' => 'required|string|max:2000',
                'program' => ['nullable', Rule::in(array_keys(Office::uses('budgets') ? Budget::programOptions() : []))],
                'agreement_id' => ['nullable', $this->ours('office_records')],
                'fund' => $this->fundRule(),
            ];
        }
        if ($action === 'pay') {
            return [
                'amount' => 'required|numeric|min:0.01',
                'method' => ['required', Rule::in(Payment::METHODS)],
                'money_account_id' => ['nullable', $this->ours('money_accounts')],
                'date' => 'required|date',
                'description' => 'required|string|max:2000',
            ];
        }
        if ($action === 'depreciate') {
            return [
                'period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
                'amount' => 'required|numeric|min:0.01',
                'date' => 'required|date',
                'description' => 'required|string|max:2000',
                'fund' => $this->fundRule(),
            ];
        }
        if ($action === 'issue') {
            return [
                'quantity' => 'required|numeric|gt:0',
                'date' => 'required|date',
                'description' => 'required|string|max:2000',
                'fund' => $this->fundRule(),
            ];
        }
        if ($action === 'dispose') {
            return [
                'amount' => 'nullable|numeric|min:0',
                'method' => ['nullable', 'required_with:amount', Rule::in(Payment::METHODS)],
                'money_account_id' => ['nullable', $this->ours('money_accounts')],
                'date' => 'required|date',
                'description' => 'required|string|max:2000',
            ];
        }
        if ($action === 'reverse') {
            return [
                'event_id' => ['required', Rule::exists('asset_events', 'id')->where('asset_id', $asset->id)],
                'date' => 'required|date',
                'description' => 'required|string|max:2000',
            ];
        }
        if ($action === 'update') {
            $posted = (bool) $asset->acquisition();

            return [
                'name' => 'required|string|max:255',
                'date' => 'required|date',
                'location' => 'nullable|string|max:255',
                'reference' => 'nullable|string|max:255',
                'description' => 'nullable|string|max:5000',
                'reason' => 'nullable|string|max:2000',
            ] + $this->linkRules() + ($posted ? [] : [
                'kind' => ['required', Rule::in(array_keys(Asset::KINDS))],
                'cost' => 'required|numeric|min:0',
                'quantity' => 'required|numeric|gt:0',
                'unit' => 'required|string|max:40',
            ]);
        }

        return [];
    }

    /** The page's language decides the wording: Nepali, or English. */
    protected function w($ne, $en)
    {
        return str_starts_with(app()->getLocale(), 'ne') ? $ne : $en;
    }

    /** The funds income is split into (Fund split settings): "कोष — आवश्यक भए". */
    protected function funds()
    {
        return Office::uses('funds') ? collect(InvoiceSetting::current()->funds ?? [])->pluck('name')->filter()->values()->all() : [];
    }

    protected function fundRule()
    {
        return ['nullable', 'string', Rule::in($this->funds())];
    }

    /** "आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्" on the registration. */
    protected function linkRules()
    {
        return [
            'ref_minute_id' => ['nullable', $this->ours('minutes')],
            'ref_agreement_id' => ['nullable', Rule::exists('office_records', 'id')->where('office_id', Office::currentId())->where('module', 'agreements')],
            'ref_note' => 'nullable|string|max:500',
        ];
    }

    protected function refuse($when, $message)
    {
        if ($when) {
            throw ValidationException::withMessages(['action' => $message]);
        }
    }

    protected function back($message, ?Asset $asset = null)
    {
        return redirect()->route('accounts.assets.index', $asset ? ['asset' => $asset->id] : [])->with(['alert-type' => 'success', 'message' => $message]);
    }

    protected function storeFiles(Request $request)
    {
        $request->validate(['files' => 'nullable|array|max:5', 'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xlsx']);

        return collect($request->file('files', []))->take(5)->map(fn ($file) => [
            'name' => $file->getClientOriginalName(), 'path' => $file->store('uploads/assets', 'public'),
        ])->values()->all();
    }

    protected function data(Asset $a)
    {
        $acq = $a->acquisition();
        $files = fn ($list) => collect($list ?? [])->map(fn ($f) => ['name' => $f['name'], 'url' => asset('storage/'.$f['path'])])->values();

        return [
            'id' => $a->id, 'code' => $a->code, 'kind' => $a->kind, 'name' => $a->name, 'date' => $a->date?->toDateString(), 'bs' => $a->date ? bs_date($a->date) : '',
            'cost' => $a->cost, 'quantity' => $a->quantity + 0, 'unit' => $a->unit, 'location' => $a->location, 'reference' => $a->reference, 'description' => $a->description,
            'ref_minute_id' => $a->ref_minute_id, 'ref_agreement_id' => $a->ref_agreement_id, 'ref_note' => $a->ref_note,
            'status' => $a->status, 'posted' => (bool) $acq, 'basis' => $acq?->basis, 'bookValue' => $a->bookValue(), 'depreciated' => $a->depreciated(),
            'left' => $a->kind === 'supply' ? round($a->quantity - $a->issued(), 3) : null, 'due' => $a->due(),
            'invoice' => $acq?->invoice ? ['number' => $acq->invoice->number, 'url' => route('accounts.invoices.show', $acq->invoice)] : null,
            'periods' => $a->live()->where('action', 'depreciate')->pluck('period')->values(),
            'files' => $files($a->files),
            'events' => $a->events->map(fn ($e) => [
                'id' => $e->id, 'action' => $e->action, 'date' => $e->date?->toDateString(), 'bs' => $e->date ? bs_date($e->date) : '', 'amount' => $e->amount,
                'quantity' => $e->quantity !== null ? $e->quantity + 0 : null, 'period' => $e->period, 'basis' => $e->basis, 'party' => $e->party?->name,
                'description' => $e->description, 'fund' => $e->fund, 'reversed' => (bool) $e->reversed_at, 'reverses' => $e->reverses_id, 'counts' => $e->counts(),
                'by' => $e->creator?->name, 'files' => $files($e->files),
            ])->values(),
            'act' => route('accounts.assets.act', [$a, '__ACTION__']),
            'destroy' => route('accounts.assets.destroy', $a),
        ];
    }
}
