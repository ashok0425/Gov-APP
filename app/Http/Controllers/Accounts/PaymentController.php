<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Money received or paid out. Recorded from an invoice, it settles that
 * invoice. Recorded from a party's page, it settles their oldest unpaid
 * invoices first, and whatever is left over counts against their opening
 * balance or sits as an advance.
 */
class PaymentController extends Controller
{
    use GuardsAccounts;

    /** Money in is "income:create", money out "expense:create". */
    public function store(Request $request)
    {
        abort_unless($request->user()->canAny(['income:create', 'expense:create']), 403);

        $data = $request->validate([
            'invoice_id' => ['nullable', 'required_without:party_id', $this->ours('invoices')],
            'party_id' => ['nullable', 'required_without:invoice_id', $this->ours('parties')],
            'date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'method' => ['required', Rule::in(Payment::METHODS)],
            'reference' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:255',
            // Invoice line id => the part of this payment that goes to it.
            'lines' => 'nullable|array',
            'lines.*' => 'nullable|numeric|min:0',
        ]);

        $amount = round((float) $data['amount'], 2);
        $parts = collect($data['lines'] ?? [])->map(fn ($part) => round((float) $part, 2))->filter(fn ($part) => $part > 0);
        $common = [
            'date' => $data['date'],
            'method' => $data['method'],
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
            'created_by' => Auth::id(),
        ];

        if (! empty($data['invoice_id'])) {
            $invoice = Invoice::findOrFail($data['invoice_id']);
            $this->needs($invoice->type);
            $this->allow('create', $invoice->type);

            // Paying item by item: the amount is what the items add up to.
            if ($parts->isNotEmpty()) {
                $this->needs('item_payments');
                $lines = $invoice->lines()->get()->keyBy('id');

                foreach ($parts as $lineId => $part) {
                    $line = $lines->get($lineId);
                    if (! $line) {
                        throw ValidationException::withMessages(['lines' => __('That item is not on this invoice.')]);
                    }
                    if ($part > $line->due + 0.001) {
                        throw ValidationException::withMessages([
                            'lines' => __('Only :due is due on :item.', ['due' => money($line->due), 'item' => $line->description]),
                        ]);
                    }
                }

                $amount = round($parts->sum(), 2);
            }

            if ($amount > $invoice->due + 0.001) {
                throw ValidationException::withMessages([
                    'amount' => __('Only :due is due on this invoice.', ['due' => money($invoice->due)]),
                ]);
            }

            DB::transaction(function () use ($invoice, $amount, $common, $parts) {
                $payment = $invoice->payments()->create($common + [
                    'type' => $invoice->type,
                    'party_id' => $invoice->party_id,
                    'amount' => $amount,
                ]);
                foreach ($parts as $lineId => $part) {
                    $payment->allocations()->create(['invoice_line_id' => $lineId, 'amount' => $part]);
                }
                $invoice->refreshPaid();
            });

            return back()->with(['alert-type' => 'success', 'message' => __('Payment recorded')]);
        }

        $party = Party::findOrFail($data['party_id']);
        $type = $party->invoiceType();
        $this->allow('create', $type);

        DB::transaction(function () use ($party, $type, $amount, $common) {
            $left = $amount;

            $open = $party->invoices()->whereColumn('paid', '<', 'total')
                ->orderBy('date')->orderBy('id')->lockForUpdate()->get();

            foreach ($open as $invoice) {
                if ($left <= 0) {
                    break;
                }

                $part = min($left, $invoice->due);
                $invoice->payments()->create($common + ['type' => $type, 'party_id' => $party->id, 'amount' => $part]);
                $invoice->refreshPaid();
                $left = round($left - $part, 2);
            }

            if ($left > 0) {
                Payment::create($common + ['type' => $type, 'party_id' => $party->id, 'amount' => $left]);
            }
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Payment recorded')]);
    }

    public function destroy(Payment $payment)
    {
        $this->allow('delete', $payment->type);

        DB::transaction(function () use ($payment) {
            $invoice = $payment->invoice;
            $payment->delete();
            $invoice?->refreshPaid();
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Payment removed')]);
    }
}
