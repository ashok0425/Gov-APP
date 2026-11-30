<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetEvent;
use App\Models\Budget;
use App\Models\Invoice;
use App\Models\MoneyAccount;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\Party;
use App\Models\Payment;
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
class AssetController extends Controller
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
            'agreements' => Office::uses('agreements') ? OfficeRecord::ofModule('agreements')->latest('date')->get(['id', 'title', 'reference'])->map(fn ($r) => [$r->id, trim(($r->reference ? $r->reference.' · ' : '').$r->title)]) : [],
            'methods' => Payment::METHODS,
            'focus' => (int) $request->query('asset'),
            'can' => ['create' => $user->can('assets:create'), 'edit' => $user->can('assets:edit'), 'delete' => $user->can('assets:delete')],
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
            'files.*' => 'file|max:5120|mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xlsx',
        ]);

        $asset = DB::transaction(function () use ($data, $request) {
            $asset = new Asset(collect($data)->except('files')->all() + ['status' => 'active', 'created_by' => Auth::id()]);
            $asset->code = Asset::nextCode();
            $asset->files = $this->storeFiles($request);
            $asset->save();

            return $asset;
        });

        return $this->back(__(':name saved', ['name' => $asset->code.' '.$asset->name]), $asset);
    }

    /** One of the actions on a record (AssetEvent::ACTIONS). */
    public function act(Request $request, Asset $asset, $action)
    {
        abort_unless(array_key_exists($action, AssetEvent::ACTIONS), 404);
        $this->allow('edit');
        $asset->load('events.invoice');

        $message = DB::transaction(fn () => $this->{'do'.ucfirst($action)}($request, $asset));

        return $this->back($message, $asset);
    }

    public function destroy(Asset $asset)
    {
        $this->allow('delete');
        if ($asset->events()->get()->contains(fn ($e) => $e->counts())) {
            return back()->with(['alert-type' => 'error', 'message' => __('This asset has postings in the books: cancel them first.')]);
        }
        foreach ($asset->files ?? [] as $file) {
            Storage::disk('public')->delete($file['path']);
        }
        $asset->delete();

        return $this->back(__(':name deleted', ['name' => $asset->code.' '.$asset->name]));
    }

    // ------------------------------------------------------------------ the actions

    protected function doAcquire(Request $request, Asset $asset)
    {
        $data = $request->validate([
            'basis' => ['required', Rule::in(array_keys(AssetEvent::BASES))],
            'party_id' => ['nullable', $this->ours('parties')],
            'date' => 'required|date',
            'due' => 'nullable|date|after_or_equal:date',
            'description' => 'required|string|max:2000',
            'program' => ['nullable', Rule::in(array_keys(Office::uses('budgets') ? Budget::programOptions() : []))],
            'agreement_id' => ['nullable', $this->ours('office_records')],
        ]);
        $this->refuse($asset->status === 'disposed', __('This asset is already sold / removed.'));
        $this->refuse((bool) $asset->acquisition(), __('This asset is already in the books.'));
        $this->refuse($asset->cost <= 0, __('Enter the cost on the record before bringing it into the books.'));

        $event = new AssetEvent([
            'action' => 'acquire', 'basis' => $data['basis'], 'date' => $data['date'], 'amount' => $asset->cost,
            'party_id' => $data['party_id'] ?? null, 'description' => $data['description'],
            'agreement_id' => $data['agreement_id'] ?? null, 'files' => $this->storeFiles($request), 'created_by' => Auth::id(),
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

        return __(':name brought into the books', ['name' => $asset->code]).(isset($invoice) ? ' · '.$invoice->number : '');
    }

    protected function doPay(Request $request, Asset $asset)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'method' => ['required', Rule::in(Payment::METHODS)],
            'money_account_id' => ['nullable', $this->ours('money_accounts')],
            'date' => 'required|date',
            'description' => 'required|string|max:2000',
        ]);
        $invoice = $asset->acquisition()?->invoice;
        $this->refuse(! $invoice, __('There is no purchase bill on this asset to pay.'));
        $this->refuse($data['amount'] > $invoice->due + 0.001, __('Only :due is due on this invoice.', ['due' => money($invoice->due)]));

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

        return __('Payment recorded');
    }

    protected function doDepreciate(Request $request, Asset $asset)
    {
        $data = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'description' => 'required|string|max:2000',
        ]);
        $this->refuse($asset->kind !== 'asset', __('Only fixed assets are depreciated.'));
        $this->refuse(! $asset->acquisition(), __('Bring the asset into the books first.'));
        $this->refuse((bool) $asset->disposal(), __('This asset is already sold / removed.'));
        $this->refuse($asset->live()->where('action', 'depreciate')->contains('period', $data['period']), __('Depreciation for :period is already posted.', ['period' => $data['period']]));
        $this->refuse($data['amount'] > $asset->bookValue() + 0.001, __('Depreciation cannot be more than the book value (:value).', ['value' => money($asset->bookValue())]));

        $asset->events()->create($data + ['action' => 'depreciate', 'created_by' => Auth::id()]);

        return __('Depreciation posted');
    }

    protected function doIssue(Request $request, Asset $asset)
    {
        $data = $request->validate([
            'quantity' => 'required|numeric|gt:0',
            'date' => 'required|date',
            'description' => 'required|string|max:2000',
        ]);
        $this->refuse($asset->kind !== 'supply', __('Only office supplies are issued for use.'));
        $this->refuse(! $asset->acquisition(), __('Bring the supplies into the books first.'));
        $this->refuse((bool) $asset->disposal(), __('This asset is already sold / removed.'));
        $left = round($asset->quantity - $asset->issued(), 3);
        $this->refuse($data['quantity'] > $left + 0.0001, __('Only :left :unit left.', ['left' => $left + 0, 'unit' => $asset->unit]));

        $asset->events()->create($data + ['action' => 'issue', 'amount' => round($data['quantity'] * $asset->unitCost(), 2), 'created_by' => Auth::id()]);

        return __('Supplies issued');
    }

    protected function doDispose(Request $request, Asset $asset)
    {
        $data = $request->validate([
            'amount' => 'nullable|numeric|min:0',
            'method' => ['nullable', 'required_with:amount', Rule::in(Payment::METHODS)],
            'money_account_id' => ['nullable', $this->ours('money_accounts')],
            'date' => 'required|date',
            'description' => 'required|string|max:2000',
        ]);
        $this->refuse($asset->status === 'disposed', __('This asset is already sold / removed.'));
        $this->refuse($asset->due() > 0.004, __('Pay or cancel the purchase bill before selling or removing the asset.'));

        $asset->events()->create([
            'action' => 'dispose', 'date' => $data['date'], 'amount' => round((float) ($data['amount'] ?? 0), 2),
            'method' => $data['method'] ?? 'cash', 'money_account_id' => $data['money_account_id'] ?? null,
            'description' => $data['description'], 'files' => $this->storeFiles($request), 'created_by' => Auth::id(),
        ]);
        $asset->update(['status' => 'disposed']);

        return __(':name sold / removed', ['name' => $asset->code]);
    }

    /** Takes back one posting; the latest ones first where later ones lean on it. */
    protected function doReverse(Request $request, Asset $asset)
    {
        $data = $request->validate([
            'event_id' => ['required', Rule::exists('asset_events', 'id')->where('asset_id', $asset->id)],
            'date' => 'required|date',
            'description' => 'required|string|max:2000',
        ]);
        $event = $asset->events->firstWhere('id', (int) $data['event_id']);
        $this->refuse(! $event || ! $event->counts(), __('That posting is already cancelled.'));
        $live = $asset->live();
        $this->refuse($event->action !== 'dispose' && $live->contains('action', 'dispose'), __('Cancel the sale / removal first.'));
        if ($event->action === 'acquire') {
            $this->refuse($live->whereIn('action', ['pay', 'depreciate', 'issue'])->isNotEmpty(), __('Cancel the payments, depreciation and supplies issued on it first.'));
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

        return __('Posting cancelled');
    }

    /** Details corrected; cost, quantity and kind only while nothing is posted. */
    protected function doUpdate(Request $request, Asset $asset)
    {
        $posted = (bool) $asset->acquisition();
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'date' => 'required|date',
            'location' => 'nullable|string|max:255',
            'reference' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:5000',
            'reason' => 'nullable|string|max:2000',
        ] + ($posted ? [] : [
            'kind' => ['required', Rule::in(array_keys(Asset::KINDS))],
            'cost' => 'required|numeric|min:0',
            'quantity' => 'required|numeric|gt:0',
            'unit' => 'required|string|max:40',
        ]));
        $asset->update(collect($data)->except('reason')->all());
        $asset->events()->create(['action' => 'update', 'date' => today(), 'description' => $data['reason'] ?? null, 'created_by' => Auth::id()]);

        return __(':name saved', ['name' => $asset->code.' '.$asset->name]);
    }

    // ------------------------------------------------------------------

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
            'status' => $a->status, 'posted' => (bool) $acq, 'basis' => $acq?->basis, 'bookValue' => $a->bookValue(), 'depreciated' => $a->depreciated(),
            'left' => $a->kind === 'supply' ? round($a->quantity - $a->issued(), 3) : null, 'due' => $a->due(),
            'invoice' => $acq?->invoice ? ['number' => $acq->invoice->number, 'url' => route('accounts.invoices.show', $acq->invoice)] : null,
            'periods' => $a->live()->where('action', 'depreciate')->pluck('period')->values(),
            'files' => $files($a->files),
            'events' => $a->events->map(fn ($e) => [
                'id' => $e->id, 'action' => $e->action, 'date' => $e->date?->toDateString(), 'bs' => $e->date ? bs_date($e->date) : '', 'amount' => $e->amount,
                'quantity' => $e->quantity !== null ? $e->quantity + 0 : null, 'period' => $e->period, 'basis' => $e->basis, 'party' => $e->party?->name,
                'description' => $e->description, 'reversed' => (bool) $e->reversed_at, 'reverses' => $e->reverses_id, 'counts' => $e->counts(),
                'by' => $e->creator?->name, 'files' => $files($e->files),
            ])->values(),
            'act' => route('accounts.assets.act', [$a, '__ACTION__']),
            'destroy' => route('accounts.assets.destroy', $a),
        ];
    }
}
