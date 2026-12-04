<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Minute;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\StockAdjustment;
use App\Models\StockMove;
use App\Models\StockProduct;
use App\Support\Accounts\Ledger;
use App\Support\Accounts\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Stock management (स्टक व्यवस्थापन) in the Nepal Connect design: the
 * stock on hand (saleable and damaged), every movement, batches and expiry,
 * and adjustments — asked for with a reason, dated today, one at a time per
 * product, and applied only when someone else who may approve reviews it
 * with a decision note (nobody approves their own request; the super admin
 * may when there is no other approver in the office). A request made
 * against stock that has changed since is refused: count again.
 */
class StockController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'stock';
            $this->needs('inventory');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');
        $user = Auth::user();

        // Products not kept in stock (स्टकमा राख्ने off) have no count here.
        $products = StockProduct::with('items.category:id,name,type')->where('keep_stock', true)->orderBy('name')->get();
        $kept = $products->modelKeys();
        $costs = (new Ledger)->averageCosts();
        $revalued = StockAdjustment::where('kind', 'value')->where('status', 'approved')->selectRaw('stock_product_id, SUM(value_delta) as v')->groupBy('stock_product_id')->pluck('v', 'stock_product_id');
        $batches = Stock::batches();
        $expiryDays = 30;

        $category = fn ($p) => $p->items->first(fn ($i) => $i->category?->type === 'income')?->category?->name ?? $p->items->first()?->category?->name;
        $rows = $products->map(function ($p) use ($costs, $revalued, $batches, $category) {
            $cost = (float) ($costs[$p->id] ?? $p->cost ?? 0);

            return [
                'id' => $p->id, 'code' => $p->sku ?: 'P-'.$p->id, 'name' => $p->name, 'unit' => $p->unit, 'category' => $category($p),
                'stock' => $p->quantity + 0, 'damaged' => $p->damaged + 0, 'min' => $p->min_stock + 0, 'cost' => round($cost, 2),
                'value' => round(max(0, $p->quantity) * $cost + (float) ($revalued[$p->id] ?? 0), 2),
                'active' => $p->items->contains(fn ($i) => $i->status) || $p->items->isEmpty(),
                'lots' => collect($batches[$p->id] ?? [])->map(fn ($b) => [
                    'batch' => $b['batch'], 'expiry' => $b['expiry_date']?->toDateString(), 'qty' => $b['quantity'] + 0, 'invoice' => $b['number'] ?? null,
                ])->values(),
            ];
        })->values();

        $moves = StockMove::with(['product:id,name,unit,sku', 'invoice:id,number,type,kind', 'creator:id,name'])->whereIn('stock_product_id', $kept)->orderByDesc('date')->orderByDesc('id')->limit(2000)->get()
            ->map(fn ($m) => [
                'id' => $m->id, 'date' => $m->date?->toDateString(), 'bs' => $m->date ? bs_date($m->date) : '', 'product' => $m->stock_product_id,
                'name' => $m->product?->name, 'unit' => $m->product?->unit, 'code' => $m->product?->sku ?: 'P-'.$m->stock_product_id, 'qty' => $m->quantity + 0, 'location' => $m->location,
                'type' => match (true) {
                    (bool) $m->invoice_id => $m->invoice?->type === 'income' ? 'sale' : 'purchase',
                    (bool) $m->return_id => $m->quantity < 0 ? 'purchase-return' : 'sale-return',
                    (bool) $m->adjustment_id => 'count-adjustment',
                    default => $m->quantity > 0 && in_array($m->note, ['Opening stock', 'सुरुको मौज्दात', __('Opening stock')], true) ? 'opening' : 'count-adjustment',
                },
                'source' => $m->invoice?->number ?? $m->note, 'by' => $m->creator?->name,
            ]);

        $adjustments = StockAdjustment::with(['product:id,name,unit,sku', 'requester:id,name', 'decider:id,name', 'minute:id,number,title,date', 'agreement:id,title,reference,date'])->latest('id')->get()->map(fn ($a) => [
            'id' => $a->id, 'number' => $a->number, 'product' => $a->stock_product_id, 'name' => $a->product?->name, 'unit' => $a->product?->unit,
            'code' => $a->product?->sku ?: 'P-'.$a->stock_product_id, 'kind' => $a->kind, 'location' => $a->location, 'batch' => $a->batch,
            'date' => $a->date?->toDateString(), 'bs' => $a->date ? bs_date($a->date) : '', 'before' => $a->before + 0, 'after' => $a->after + 0, 'delta' => $a->delta + 0,
            'valueDelta' => $a->value_delta, 'reason' => $a->reason, 'note' => $a->note, 'status' => $a->status, 'reviewNote' => $a->review_note,
            'by' => $a->requester?->name, 'byMe' => (int) $a->requested_by === (int) $user->id, 'decidedBy' => $a->decider?->name, 'decidedAt' => $a->decided_at?->toDateTimeString(),
            'minute' => $a->minute ? ['label' => $this->minuteLabel($a->minute), 'print' => route('accounts.minutes.print', $a->minute)] : null,
            'agreement' => $a->agreement ? ['label' => $this->agreementLabel($a->agreement), 'print' => route('accounts.office-records.print', $a->agreement)] : null,
            'referenceNote' => $a->reference_note,
            'approve' => route('accounts.stock.adjustments.approve', $a), 'reject' => route('accounts.stock.adjustments.reject', $a),
        ]);

        return view('accounts.stock.index', [
            'products' => $rows,
            'moves' => $moves,
            'adjustments' => $adjustments,
            'expiryDays' => $expiryDays,
            'view' => in_array($request->query('view'), ['stock', 'movements', 'lots', 'adjustments'], true) ? $request->query('view') : 'stock',
            'can' => ['request' => $user->can('stock:create'), 'approve' => $user->can('stock:approve'), 'selfApprove' => $this->maySelfApprove()],
            // What a request can point to: the decision or the agreement behind it.
            'decisions' => Office::uses('minutes') ? Minute::options()->map(fn ($m) => ['id' => $m->id, 'label' => $this->minuteLabel($m), 'print' => route('accounts.minutes.print', $m)])->values() : [],
            'agreements' => Office::uses('agreements') ? OfficeRecord::ofModule('agreements')->latest('date')->limit(500)->get()
                ->map(fn ($r) => ['id' => $r->id, 'label' => $this->agreementLabel($r), 'print' => route('accounts.office-records.print', $r)])->values() : [],
        ]);
    }

    /**
     * An adjustment asked for. It is always a request — nothing changes
     * until someone reviews it — dated today, and one per product at a time.
     */
    public function requestAdjustment(Request $request)
    {
        $this->allow('create');
        $data = $request->validate([
            'product_id' => ['required', $this->ours('stock_products')],
            'kind' => ['required', Rule::in(['count', 'value'])],
            'location' => ['required', Rule::in(['saleable', 'damaged'])],
            'batch' => 'nullable|string|max:60',
            'date' => 'required|date',
            'actual' => 'required|numeric|min:0',
            'reason' => 'required|string|max:255',
            'note' => 'nullable|string|max:255',
            'minute_id' => ['nullable', $this->ours('minutes')],
            'agreement_id' => ['nullable', Rule::exists('office_records', 'id')->where('office_id', Office::currentId())->where('module', 'agreements')->whereNull('deleted_at')],
            'reference_note' => 'nullable|string|max:4000',
        ]);
        $today = today()->toDateString();
        if (substr($data['date'], 0, 10) !== $today) {
            throw ValidationException::withMessages(['date' => "नयाँ दर्ता वा कारोबारको मिति आजकै ({$today}) राख्नुहोस्। म्याद र योजनाको अवधि छुट्टै हो। / New entries must use today's Nepal date ({$today}). Due dates and planned periods may differ."]);
        }
        $product = StockProduct::findOrFail($data['product_id']);
        if (! $product->keep_stock) {
            throw ValidationException::withMessages(['product_id' => 'यो सामान स्टकमा राखिँदैन। / This product is not kept in stock.']);
        }
        if (StockAdjustment::where('stock_product_id', $product->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['product_id' => 'यो सामानको एउटा अनुरोध स्वीकृत हुन बाँकी छ। / This product already has a pending request.']);
        }

        if ($data['kind'] === 'count') {
            $before = $data['location'] === 'damaged' ? $product->damaged : $product->quantity;
            $after = round((float) $data['actual'], 3);
            $delta = round($after - $before, 3);
            $valueDelta = 0;
        } else {
            // A cost per unit corrected: the stock on hand is worth the difference more or less.
            $before = $this->costOf($product);
            $after = round((float) $data['actual'], 2);
            $delta = round($after - $before, 2);
            $valueDelta = round($delta * max(0, $product->quantity), 2);
            $data['location'] = 'saleable';
            $data['batch'] = null;
        }
        if (abs($delta) < 0.0005) {
            throw ValidationException::withMessages(['actual' => 'फरक छैन; समायोजन आवश्यक छैन। / No difference; no adjustment needed.']);
        }

        $adjustment = StockAdjustment::create([
            'number' => StockAdjustment::nextNumber(), 'stock_product_id' => $product->id, 'kind' => $data['kind'], 'location' => $data['location'],
            'batch' => $data['batch'] ?? null, 'date' => $today, 'before' => $before, 'after' => $after, 'delta' => $delta, 'value_delta' => $valueDelta,
            'reason' => $data['reason'], 'note' => $data['note'] ?? null, 'status' => 'pending', 'requested_by' => Auth::id(),
            'minute_id' => $data['minute_id'] ?? null, 'agreement_id' => $data['agreement_id'] ?? null,
            'reference_note' => trim((string) ($data['reference_note'] ?? '')) ?: null, 'snapshot' => StockAdjustment::snapshotOf($product),
        ]);

        return $this->back('adjustments', __(':number sent for approval', ['number' => $adjustment->number]));
    }

    public function approve(Request $request, StockAdjustment $adjustment)
    {
        $note = $this->review($request, $adjustment);

        $product = StockProduct::find($adjustment->stock_product_id);
        $now = ! $product ? null : ($adjustment->kind === 'value' ? $this->costOf($product) : ($adjustment->location === 'damaged' ? $product->damaged : $product->quantity));
        if (! $product || ! $product->keep_stock || ($adjustment->snapshot && $adjustment->snapshot !== StockAdjustment::snapshotOf($product))) {
            throw ValidationException::withMessages(['approval' => 'सामानको स्टक/विवरण बदलिएको छ। नयाँ गन्तीसहित अनुरोध फेरि दिनुहोस्। / Product or stock changed. Recount and submit a fresh request.']);
        }
        if (abs((float) $now - (float) $adjustment->before) >= 0.0005) {
            throw ValidationException::withMessages(['approval' => 'स्टक बदलिएको छ। फेरि गन्नुहोस्। / Stock changed. Recount.']);
        }
        $this->apply($adjustment, $note);

        return $this->back('adjustments', __(':number approved', ['number' => $adjustment->number]));
    }

    public function reject(Request $request, StockAdjustment $adjustment)
    {
        $note = $this->review($request, $adjustment);
        $adjustment->update(['status' => 'rejected', 'review_note' => $note, 'decided_by' => Auth::id(), 'decided_at' => now()]);

        return $this->back('adjustments', __(':number rejected', ['number' => $adjustment->number]));
    }

    /** Stock in, or out — never more out than there is. Kept for registers that count by hand. */
    public function move(Request $request, StockProduct $product)
    {
        $this->allow('create');

        $data = $request->validate([
            'direction' => ['required', Rule::in(['in', 'out'])],
            'quantity' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'reason' => 'nullable|string|max:60',
            'note' => 'nullable|string|max:255',
            'minute_id' => ['nullable', $this->ours('minutes')],
        ]);
        $data['note'] = trim(implode(' — ', array_filter([$data['reason'] ?? null, $data['note'] ?? null]))) ?: null;

        if ($data['direction'] === 'out' && $data['quantity'] > $product->quantity + 0.001) {
            throw ValidationException::withMessages([
                'quantity' => __('Only :quantity :unit in stock.', ['quantity' => $product->quantity + 0, 'unit' => $product->unit]),
            ]);
        }

        DB::transaction(function () use ($product, $data) {
            $product->moves()->create([
                'date' => $data['date'],
                'quantity' => $data['direction'] === 'out' ? -$data['quantity'] : $data['quantity'],
                'note' => $data['note'] ?? null,
                'minute_id' => $data['minute_id'] ?? null,
                'created_by' => Auth::id(),
            ]);
            $product->refreshQuantity();
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Stock updated')]);
    }

    /** A product counted by hand (a register office's timber, firewood...), with its opening count. */
    public function store(Request $request)
    {
        $this->allow('create');

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|string|max:30',
            'opening' => 'nullable|numeric|min:0',
        ]);

        DB::transaction(function () use ($data) {
            $product = StockProduct::create(['name' => $data['name'], 'unit' => $data['unit']]);

            if (($data['opening'] ?? 0) > 0) {
                $product->moves()->create(['date' => today(), 'quantity' => $data['opening'], 'note' => __('Opening stock'), 'created_by' => Auth::id()]);
                $product->refreshQuantity();
            }
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    public function update(Request $request, StockProduct $product)
    {
        $this->allow('edit');

        $product->update($request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|string|max:30',
        ]));

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    // ------------------------------------------------------------------

    /** Applies an approved adjustment: a count posts a move for the difference; a value posts in the books by itself (Ledger). */
    protected function apply(StockAdjustment $adjustment, $note)
    {
        DB::transaction(function () use ($adjustment, $note) {
            $product = StockProduct::lockForUpdate()->findOrFail($adjustment->stock_product_id);
            if ($adjustment->kind === 'count') {
                // Checked on approval to still stand where it did when asked.
                $now = $adjustment->location === 'damaged' ? $product->damaged : $product->quantity;
                $delta = round($adjustment->after - $now, 3);
                if (abs($delta) >= 0.0005) {
                    $product->moves()->create([
                        'adjustment_id' => $adjustment->id, 'date' => $adjustment->date, 'quantity' => $delta, 'location' => $adjustment->location,
                        'note' => $adjustment->number.' — '.$adjustment->reason, 'created_by' => $adjustment->requested_by,
                    ]);
                    $product->refreshQuantity();
                }
                $adjustment->delta = $delta;
                $adjustment->before = $now;
            }
            $adjustment->fill(['status' => 'approved', 'review_note' => $note, 'decided_by' => Auth::id(), 'decided_at' => now()])->save();
        });
    }

    /**
     * The checks every decision passes: still pending, may approve, not
     * one's own request (unless the super admin, when nobody else in the
     * office may approve), and a decision note. Returns the note.
     */
    protected function review(Request $request, StockAdjustment $adjustment)
    {
        $this->allow('approve');
        abort_unless($adjustment->status === 'pending', 404);
        if ((int) $adjustment->requested_by === (int) Auth::id() && ! $this->maySelfApprove()) {
            throw ValidationException::withMessages(['approval' => 'आफ्नै अनुरोध आफैँ स्वीकृत गर्न मिल्दैन। / Self approval is not allowed.']);
        }
        $note = trim((string) $request->input('note'));
        if ($note === '') {
            throw ValidationException::withMessages(['note' => 'निर्णय टिप्पणी राख्नुहोस्। / Enter a decision note.']);
        }

        return mb_substr($note, 0, 255);
    }

    /** The super admin decides their own request only when no one else in the office may approve stock. */
    protected function maySelfApprove()
    {
        $user = Auth::user();
        if (! $user || ! $user->isSuperAdmin()) {
            return false;
        }
        $office = Office::current();

        return ! $office || ! $office->users()->where('id', '!=', $user->id)->where('status', 1)->get()->contains(fn ($u) => $u->can('stock:approve'));
    }

    /** The product's cost per unit as the books have it now. */
    protected function costOf(StockProduct $product)
    {
        return round((float) ((new Ledger)->averageCosts()[$product->id] ?? $product->cost ?? 0), 2);
    }

    protected function minuteLabel($m)
    {
        return trim(implode(' · ', array_filter([$m->number, $m->title, $m->date ? bs_date($m->date) : null])));
    }

    protected function agreementLabel($r)
    {
        return trim(implode(' · ', array_filter([$r->reference, $r->title, $r->date ? bs_date($r->date) : null])));
    }

    protected function back($view, $message)
    {
        return redirect()->route('accounts.stock.index', ['view' => $view])->with(['alert-type' => 'success', 'message' => $message]);
    }
}
