<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Concerns\ReturnsToList;
use App\Http\Controllers\Controller;
use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\Party;
use App\Models\Payment;
use App\Support\Accounts\Period;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Income invoices and expense bills — one controller, ?type= says which.
 */
class InvoiceController extends Controller
{
    use GuardsAccounts, ReturnsToList;

    /** Each side of the books only where the office has it switched on. */
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $invoice = $request->route('invoice');
            // Income answers to "income:", expenses to "expense:".
            $this->permissionGroup = $invoice instanceof Invoice ? $invoice->type : $this->pick($request->input('type'), Invoice::TYPES);
            $this->needs($this->permissionGroup);
            // Other income is a module of its own, on the income side.
            $kind = $invoice instanceof Invoice ? $invoice->kind : $request->input('kind');
            if ($this->permissionGroup === 'income' && $kind === 'other') {
                $this->needs('other_income');
            }

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        $type = $this->pick($request->query('type'), Invoice::TYPES);
        $period = Period::fromRequest($request);

        $kind = $this->kind($request, $type);

        $invoices = $this->filtered($request, $type, $period)
            ->with('party')
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $totals = $this->filtered($request, $type, $period)
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(total), 0) as total, COALESCE(SUM(paid), 0) as paid')
            ->first();

        $parties = Party::ofType($type === 'expense' ? 'supplier' : 'customer')->orderBy('name')->get(['id', 'name', 'code']);
        $categories = AccountCategory::ofType($type)->orderBy('name')->get(['id', 'name']);

        return view('accounts.invoices.index', compact('type', 'kind', 'period', 'invoices', 'totals', 'parties', 'categories'));
    }

    public function export(Request $request)
    {
        $this->allow('view');

        $type = $this->pick($request->query('type'), Invoice::TYPES);
        $period = Period::fromRequest($request);

        $invoices = $this->filtered($request, $type, $period)
            ->with(['party', 'lines.category'])
            ->orderBy('date')->orderBy('id')
            ->get();

        $rows = $invoices->map(fn ($invoice) => [
            $invoice->number,
            bs_date($invoice->date),
            $invoice->party?->name ?? __('Walk-in'),
            $invoice->lines->pluck('category.name')->filter()->unique()->implode(', '),
            $invoice->subtotal, $invoice->discount, $invoice->tax_amount, $invoice->total,
            $invoice->paid, $invoice->due,
            __(ucfirst($invoice->status)),
            (bs_date($invoice->due_date) ?: null),
        ]);

        $kind = $this->kind($request, $type);
        $title = $type === 'income' ? ($kind === 'other' ? __('Other income') : __('Sales')) : ($kind ? Invoice::kindLabel($type, $kind, true) : __('Expense & Purchase'));

        return (new SimpleXlsx)
            ->sheet($title, [
                __('Number'), __('Date'), Party::label($type === 'expense' ? 'supplier' : 'customer'), __('Categories'),
                __('Subtotal'), __('Discount'), __('Tax'), __('Total'), __('Paid'), __('Due'), __('Status'), __('Due date'),
            ], $rows, [
                __('Total'), '', '', '',
                (float) $invoices->sum('subtotal'), (float) $invoices->sum('discount'), (float) $invoices->sum('tax_amount'),
                (float) $invoices->sum('total'), (float) $invoices->sum('paid'), (float) $invoices->sum('due'), '', '',
            ])
            ->download(str($title)->slug().'-'.str($period->label())->slug().'.xlsx');
    }

    public function create(Request $request)
    {
        $this->allow('create');

        $type = $this->pick($request->query('type'), Invoice::TYPES);
        $settings = InvoiceSetting::current();

        $invoice = new Invoice([
            'type' => $type,
            'kind' => $type === 'expense'
                ? (in_array($request->query('kind'), Invoice::FORM_KINDS, true) ? $request->query('kind') : 'expense')
                : (in_array($request->query('kind'), Invoice::INCOME_KINDS, true) ? $request->query('kind') : null),
            'party_id' => $request->query('party'),
            'date' => today(),
            'due_date' => $settings->default_due_days ? today()->addDays($settings->default_due_days) : null,
            'tax_percent' => $settings->default_tax_percent,
        ]);
        [, $invoice->number] = Invoice::nextNumber($type);

        return view('accounts.invoices.form', $this->formData($invoice));
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $type = $this->pick($request->input('type'), Invoice::TYPES);
        $data = $this->validated($request, $type);

        $invoice = DB::transaction(function () use ($data, $type, $request) {
            [$sequence, $number] = Invoice::nextNumber($type);

            $invoice = new Invoice([
                'type' => $type,
                'kind' => in_array($request->input('kind'), $type === 'expense' ? Invoice::FORM_KINDS : Invoice::INCOME_KINDS, true) ? $request->input('kind') : null,
                'sequence' => $sequence,
                'number' => $number,
                'created_by' => Auth::id(),
            ]);

            $this->fill($invoice, $data);
            $invoice->syncStock();

            // Money handed over on the spot goes in as the first payment.
            $paidNow = min((float) ($data['paid_now'] ?? 0), $invoice->total);
            if ($paidNow > 0) {
                $invoice->payments()->create([
                    'type' => $type,
                    'party_id' => $invoice->party_id,
                    'date' => $invoice->date,
                    'amount' => $paidNow,
                    'method' => $data['payment_method'] ?? 'cash',
                    'reference' => $data['payment_reference'] ?? null,
                    'created_by' => Auth::id(),
                ]);
            }
            // Works out each line's share, and what the payment paid of it.
            $invoice->refreshPaid();

            $this->attach($invoice, $request, $data);

            return $invoice;
        });

        // "Save & add another" goes straight back to a blank form.
        $next = $request->input('after') === 'new'
            ? route('accounts.invoices.create', ['type' => $type, 'kind' => $invoice->kind])
            : route('accounts.invoices.show', $invoice);

        return redirect()->to($next)->with([
            'alert-type' => 'success',
            'message' => __(':number saved', ['number' => $invoice->number]),
        ]);
    }

    public function show(Invoice $invoice)
    {
        $this->allow('view');

        $invoice->load(['party', 'minute', 'lines.category', 'payments.creator', 'payments.allocations', 'creator', 'attachments']);
        $settings = InvoiceSetting::current();

        return view('accounts.invoices.show', compact('invoice', 'settings'));
    }

    /** The print copy: the same invoice, without the admin around it. */
    public function print(Request $request, Invoice $invoice)
    {
        $this->allow('view');

        $invoice->load(['party', 'lines.item', 'payments.moneyAccount', 'creator']);
        $settings = InvoiceSetting::current();

        // Income and expenses print as the reference's receipt, with the signatures picked on the page.
        if (BillController::isBill($invoice) && in_array(BillController::sideOf($invoice), ['income', 'expenses'], true)) {
            $signs = array_values(array_intersect(explode(',', (string) $request->query('sign', 'prepared,checked,paid,received')), ['prepared', 'checked', 'paid', 'received']));

            return view('accounts.bills.receipt', compact('invoice', 'settings', 'signs'));
        }

        return view('accounts.invoices.print', compact('invoice', 'settings'));
    }

    /**
     * The form as it would print, before anything is saved. Lenient on
     * purpose: a half-filled form still previews, with what it has.
     */
    public function preview(Request $request)
    {
        $this->allow('view');

        $type = $this->pick($request->input('type'), Invoice::TYPES);
        $existing = $request->filled('invoice_id') ? Invoice::find($request->input('invoice_id')) : null;

        $data = $request->only(['party_id', 'date', 'due_date', 'discount', 'tax_percent', 'note']);
        // Several taxes (Sales / Purchases) come as their amount.
        if (is_numeric($request->input('tax_amount'))) {
            $data['tax_amount'] = (float) $request->input('tax_amount');
        }
        $side = array_key_exists((string) $request->input('side'), BillController::SIDES) ? $request->input('side') : null;
        $data['date'] = $data['date'] ?? today()->toDateString();
        $data['lines'] = collect($request->input('lines', []))
            ->filter(fn ($line) => ! empty($line['account_item_id']) || trim($line['description'] ?? '') !== '')
            ->values()->all();

        [$attributes, $lines] = $this->compute($data);

        $invoice = new Invoice(['type' => $type] + $attributes);
        $invoice->kind = $side ? BillController::SIDES[$side][1] : null;
        $invoice->number = $existing?->number ?? Invoice::nextNumber($type, $side)[1];
        $invoice->paid = $existing?->paid ?? min((float) $request->input('paid_now', 0), $attributes['total']);
        $invoice->setRelation('party', Party::find($data['party_id'] ?? null));
        $invoice->setRelation('lines', $lines->map(fn ($line) => new \App\Models\InvoiceLine($line)));
        $invoice->setRelation('payments', collect());

        return view('accounts.invoices.print', [
            'invoice' => $invoice,
            'settings' => InvoiceSetting::current(),
            'preview' => true,
        ]);
    }

    public function edit(Invoice $invoice)
    {
        $this->allow('edit');
        $this->lockedBill($invoice);

        $invoice->load(['lines', 'attachments']);

        return view('accounts.invoices.form', $this->formData($invoice));
    }

    public function update(Request $request, Invoice $invoice)
    {
        $this->allow('edit');
        $this->lockedBill($invoice);

        $data = $this->validated($request, $invoice->type, $invoice);

        DB::transaction(function () use ($invoice, $data, $request) {
            $this->fill($invoice, $data);
            $invoice->syncStock();
            $this->attach($invoice, $request, $data);

            // Payments follow their invoice to whichever party it now names,
            // and are laid over the lines as they now stand.
            $invoice->payments()->update(['party_id' => $invoice->party_id]);
            $invoice->refreshPaid();
        });

        return redirect()->to($this->returnUrl($request, 'accounts.invoices.show', $invoice))->with([
            'alert-type' => 'success',
            'message' => __(':number saved', ['number' => $invoice->number]),
        ]);
    }

    public function destroy(Invoice $invoice)
    {
        $this->allow('delete');

        // Lines and payments go with it (cascade); pictures one by one so
        // their files go too.
        DB::transaction(function () use ($invoice) {
            $invoice->attachments->each->delete();
            $invoice->delete();
        });

        return redirect()->route('accounts.invoices.index', ['type' => $invoice->type, 'kind' => $invoice->kind])->with([
            'alert-type' => 'success',
            'message' => __(':number deleted', ['number' => $invoice->number]),
        ]);
    }

    /**
     * An issued sale or purchase is changed only through a correction the
     * owner approves (Sales / Purchases pages); the owner may still edit it here.
     */
    protected function lockedBill(Invoice $invoice)
    {
        if (BillController::isBill($invoice) && ! Auth::user()->can($invoice->type.':approve')) {
            $page = ['sales' => __('Sales'), 'purchases' => __('Purchases'), 'income' => __('Income'), 'expenses' => __('Expenses')][BillController::sideOf($invoice)];
            abort(403, __('An issued bill is corrected from the :page page, with the owner\'s approval.', ['page' => $page]));
        }
    }

    protected function formData(Invoice $invoice)
    {
        $type = $invoice->type;

        // A saved line carries its id, so the payments put on it stay put.
        $lines = old('lines', $invoice->exists
            ? $invoice->lines->map(fn ($line) => $line->only(['id', 'account_item_id', 'description', 'quantity', 'rate', 'batch']) + ['expiry_date' => $line->expiry_date?->toDateString()])->all()
            : [['account_item_id' => null, 'description' => '', 'quantity' => 1, 'rate' => '']]);

        // One flat, searchable list. The category only matters to reports,
        // so the form never shows it. Items already on this invoice stay
        // pickable even if they have since been switched off.
        $items = AccountItem::with('stockProduct')
            ->whereHas('category', fn ($q) => $q->ofType($type)->active())
            ->where(fn ($q) => $q->active()->orWhereIn('id', collect($lines)->pluck('account_item_id')->filter()))
            ->orderBy('name')
            ->get(['id', 'account_category_id', 'stock_product_id', 'name', 'rate', 'unit']);

        $parties = Party::ofType($type === 'expense' ? 'supplier' : 'customer')
            ->where(fn ($q) => $q->active()->orWhere('id', $invoice->party_id))
            ->orderBy('name')->get(['id', 'name', 'code', 'phone']);

        return [
            'invoice' => $invoice,
            'type' => $type,
            'kind' => $invoice->kind,
            'items' => $items,
            // Only for the "+ New item" box, which files the new item somewhere.
            'categories' => AccountCategory::ofType($type)->active()->orderBy('name')->get(['id', 'name']),
            'parties' => $parties,
            'lines' => $lines,
            'settings' => InvoiceSetting::current(),
            // Offices without categories type each line, and so does every
            // expense: items are what is sold and bought. Without parties
            // every entry is a walk-in.
            'useItems' => Office::uses('categories') && ! ($type === 'expense' && $invoice->kind === 'expense') && $invoice->kind !== 'other',
            'useParties' => Office::uses($this->moduleFor($type === 'expense' ? 'supplier' : 'customer')),
        ];
    }

    /**
     * Header fields and lines in, totals worked out. Lines already saved
     * are updated where they are, so payments made on them keep pointing at
     * them; new ones are added, and lines left off the form go.
     */
    protected function fill(Invoice $invoice, array $data)
    {
        [$attributes, $lines] = $this->compute($data);

        $invoice->fill($attributes);
        $invoice->save();

        $existing = $invoice->lines()->get()->keyBy('id');
        $kept = [];

        foreach ($lines as $row) {
            $line = $existing->get(Arr::pull($row, 'id'));
            if ($line) {
                $line->update($row);
            } else {
                $line = $invoice->lines()->create($row);
            }
            $kept[] = $line->id;
        }

        $invoice->lines()->whereNotIn('id', $kept)->delete();
        $invoice->unsetRelation('lines');

        return $invoice;
    }

    /** Renames kept pictures, drops the ticked ones, stores the new ones. */
    protected function attach(Invoice $invoice, Request $request, array $data)
    {
        // The supplier's bill, photographed: kept with the other pictures.
        if ($file = $request->file('bill_photo')) {
            $invoice->attachments()->create([
                'name' => __('Bill photo').($invoice->bill_number ? ' '.$invoice->bill_number : ''),
                'path' => $file->store('uploads/invoices', 'public'),
            ]);
        }

        $kept = $invoice->attachments()->get()->keyBy('id');

        foreach ($data['remove_attachments'] ?? [] as $id) {
            $kept->pull($id)?->delete();
        }

        foreach ($data['attachments'] ?? [] as $id => $fields) {
            $name = trim($fields['name'] ?? '');
            if ($name !== '' && ($attachment = $kept->get($id))) {
                $attachment->update(['name' => $name]);
            }
        }

        // A picture row with no file picked is not a picture.
        foreach ($request->file('new_attachments', []) as $i => $fields) {
            if (! ($file = $fields['file'] ?? null)) {
                continue;
            }
            $invoice->attachments()->create([
                'name' => trim((string) $request->input("new_attachments.$i.name")) ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'path' => $file->store('uploads/invoices', 'public'),
            ]);
        }
    }

    /** The header attributes and line rows a form's data comes to. */
    protected function compute(array $data)
    {
        $items = AccountItem::whereIn('id', collect($data['lines'])->pluck('account_item_id')->filter())->get()->keyBy('id');

        $lines = collect($data['lines'])->map(function ($line) use ($items) {
            $item = $items->get($line['account_item_id'] ?? null);
            $quantity = round((float) ($line['quantity'] ?? 0), 3);
            $rate = round((float) ($line['rate'] ?? 0), 2);

            return [
                'id' => $line['id'] ?? null,
                'account_item_id' => $item?->id,
                'account_category_id' => $item?->account_category_id,
                'description' => trim($line['description'] ?? '') ?: ($item?->name ?? ''),
                'quantity' => $quantity,
                'rate' => $rate,
                'batch' => trim((string) ($line['batch'] ?? '')) ?: null,
                'expiry_date' => ($line['expiry_date'] ?? null) ?: null,
                'amount' => round($quantity * $rate, 2),
            ];
        });

        $subtotal = round($lines->sum('amount'), 2);
        $discount = min(round((float) ($data['discount'] ?? 0), 2), $subtotal);
        $taxPercent = (float) ($data['tax_percent'] ?? 0);
        // Several taxes, or a compound one (Sales / Purchases), come as their exact amount.
        $taxAmount = isset($data['tax_amount']) ? round((float) $data['tax_amount'], 2) : round(($subtotal - $discount) * $taxPercent / 100, 2);

        return [[
            'party_id' => ($data['party_id'] ?? null) ?: null,
            'bill_number' => trim((string) ($data['bill_number'] ?? '')) ?: null,
            'minute_id' => ($data['minute_id'] ?? null) ?: null,
            'date' => $data['date'],
            'due_date' => ($data['due_date'] ?? null) ?: null,
            'note' => $data['note'] ?? null,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax_percent' => $taxPercent,
            'tax_amount' => $taxAmount,
            'total' => round($subtotal - $discount + $taxAmount, 2),
        ], $lines];
    }

    protected function validated(Request $request, $type, ?Invoice $invoice = null)
    {
        // Rows the form left completely blank are not lines.
        $request->merge([
            'lines' => collect($request->input('lines', []))
                ->filter(fn ($line) => ! empty($line['account_item_id']) || trim($line['description'] ?? '') !== '')
                ->values()->all(),
        ]);

        $data = $request->validate([
            'party_id' => ['nullable', $this->ours('parties')->where('type', $type === 'expense' ? 'supplier' : 'customer')],
            'date' => 'required|date',
            'due_date' => 'nullable|date|after_or_equal:date',
            'discount' => 'nullable|numeric|min:0',
            'tax_percent' => 'nullable|numeric|min:0|max:100',
            'note' => 'nullable|string',
            'lines' => 'required|array|min:1',
            'lines.*.id' => 'nullable|integer',
            'lines.*.account_item_id' => ['nullable', $this->ours('account_items')],
            'lines.*.description' => 'nullable|string|max:255',
            'lines.*.quantity' => 'required|numeric|min:0.01',
            'lines.*.rate' => 'required|numeric|min:0',
            'lines.*.batch' => 'nullable|string|max:60',
            'lines.*.expiry_date' => 'nullable|date',
            'bill_number' => 'nullable|string|max:60',
            'bill_photo' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
            'paid_now' => 'nullable|numeric|min:0',
            'payment_method' => ['nullable', Rule::in(Payment::METHODS)],
            'payment_reference' => 'nullable|string|max:100',
            'minute_id' => ['nullable', $this->ours('minutes')],
            'attachments' => 'nullable|array',
            'attachments.*.name' => 'nullable|string|max:255',
            'remove_attachments' => 'nullable|array',
            'remove_attachments.*' => 'integer',
            'new_attachments' => 'nullable|array|max:20',
            // Pictures, or a PDF (the reference's "प्रमाण छान्नुहोस्"), 5 MB each.
            'new_attachments.*.file' => 'nullable|file|mimes:jpeg,png,jpg,gif,webp,pdf|max:5120',
            'new_attachments.*.name' => 'nullable|string|max:255',
        ], [
            'lines.required' => __('Add at least one line.'),
        ]);

        // An invoice cannot shrink below what has already been paid on it.
        if ($invoice && $invoice->paid > 0) {
            $subtotal = collect($data['lines'])->sum(fn ($l) => round($l['quantity'] * $l['rate'], 2));
            $discount = min((float) ($data['discount'] ?? 0), $subtotal);
            $total = round(($subtotal - $discount) * (1 + ($data['tax_percent'] ?? 0) / 100), 2);

            if ($total + 0.001 < $invoice->paid) {
                throw ValidationException::withMessages([
                    'lines' => __('The total cannot be less than the :paid already paid. Remove a payment first.', ['paid' => money($invoice->paid)]),
                ]);
            }
        }

        return $data;
    }

    /** Expense or purchase, from ?kind=; null for income, or for both kinds at once. */
    protected function kind(Request $request, $type)
    {
        $kind = $request->input('kind');

        // Income: "sale" for sales only, "other" for other income, none for both.
        if ($type === 'income') {
            return in_array($kind, ['sale', ...Invoice::INCOME_KINDS], true) ? $kind : null;
        }

        return in_array($kind, Invoice::KINDS, true) ? $kind : null;
    }

    protected function filtered(Request $request, $type, Period $period)
    {
        $search = trim((string) $request->query('q'));

        return $period->apply(Invoice::ofType($type)->ofKind($this->kind($request, $type)))
            ->when($request->filled('party'), fn ($q) => $q->where('party_id', $request->query('party')))
            ->when($request->filled('category'), fn ($q) => $q->whereHas('lines', fn ($l) => $l->where('account_category_id', $request->query('category'))))
            ->when($request->filled('status'), fn ($q) => $q->withStatus($request->query('status')))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('number', 'like', "%{$search}%")
                        ->orWhere('note', 'like', "%{$search}%")
                        ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$search}%"));
                });
            });
    }
}
