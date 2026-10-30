<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\InvoiceSetting;
use App\Models\Party;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SettingController extends Controller
{
    use GuardsAccounts;

    /**
     * The settings page has a tab per concern: who the office is (business),
     * and how its invoices are numbered and printed (invoice). Each tab is
     * its own form and saves only its own fields.
     */
    public const TABS = ['business', 'invoice'];

    protected const RULES = [
        'business' => [
            'business_name' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'tax_number' => 'nullable|string|max:50',
            'logo' => 'nullable|image|max:2048',
            'currency' => 'required|string|max:20',
            'default_tax_percent' => 'nullable|numeric|min:0|max:100',
            'customer_label' => 'required|string|max:30',
            'customer_label_plural' => 'required|string|max:30',
            'supplier_label' => 'required|string|max:30',
            'supplier_label_plural' => 'required|string|max:30',
        ],
        'invoice' => [
            'income_prefix' => 'nullable|string|max:20',
            'expense_prefix' => 'nullable|string|max:20',
            'number_padding' => 'required|integer|min:1|max:10',
            'default_due_days' => 'nullable|integer|min:0|max:365',
            'terms' => 'nullable|string',
            'footer_note' => 'nullable|string|max:255',
        ],
    ];

    public function edit(Request $request)
    {
        $this->allow('edit', 'settings');

        return view('accounts.settings', [
            'settings' => InvoiceSetting::current(),
            'tab' => $this->pick($request->query('tab'), self::TABS),
        ]);
    }

    /**
     * A sample invoice printed with the settings as they stand in the form,
     * saved or not. Uses the latest real income invoice when there is one,
     * so the preview looks like the office's own paperwork.
     */
    public function preview(Request $request)
    {
        $this->allow('edit', 'settings');

        $settings = InvoiceSetting::current()->replicate();
        $settings->fill(collect($request->only([
            'business_name', 'address', 'phone', 'email', 'tax_number', 'currency',
            'income_prefix', 'expense_prefix', 'number_padding', 'default_tax_percent',
            'customer_label', 'customer_label_plural', 'supplier_label', 'supplier_label_plural',
            'terms', 'footer_note',
        ]))->map(fn ($value) => $value ?? '')->all());
        $settings->number_padding = max(1, min(10, (int) $settings->number_padding));
        if ($request->input('tab') === 'invoice') {
            $settings->show_signature = $request->boolean('show_signature');
        }

        // A logo picked but not yet saved is shown straight from the upload.
        $logoUrl = null;
        if ($request->boolean('remove_logo')) {
            $settings->logo = null;
        }
        if (($file = $request->file('logo')) && $file->isValid() && str_starts_with((string) $file->getMimeType(), 'image/')) {
            $logoUrl = 'data:'.$file->getMimeType().';base64,'.base64_encode($file->get());
        }

        InvoiceSetting::pretend($settings);

        $invoice = Invoice::with(['party', 'lines'])->ofType('income')->latest('date')->latest('id')->first()
            ?? $this->sampleInvoice($settings);

        // The number as the next invoice would get it under these settings.
        $invoice->number = $settings->income_prefix
            .str_pad((int) Invoice::ofType('income')->max('sequence') + 1, $settings->number_padding, '0', STR_PAD_LEFT);

        return view('accounts.invoices.print', [
            'invoice' => $invoice,
            'settings' => $settings,
            'logoUrl' => $logoUrl,
            'preview' => __('Settings preview — not saved yet. Sample invoice.'),
        ]);
    }

    protected function sampleInvoice(InvoiceSetting $settings)
    {
        $lines = collect([
            ['description' => __('Monthly fee'), 'quantity' => 1, 'rate' => 2500],
            ['description' => __('Admission / registration'), 'quantity' => 1, 'rate' => 1000],
            ['description' => __('Books and stationery'), 'quantity' => 2, 'rate' => 450],
        ])->map(fn ($line) => new InvoiceLine($line + ['amount' => $line['quantity'] * $line['rate']]));

        $subtotal = $lines->sum('amount');
        $tax = round($subtotal * $settings->default_tax_percent / 100, 2);

        $invoice = new Invoice([
            'type' => 'income',
            'date' => today(),
            'due_date' => $settings->default_due_days ? today()->addDays($settings->default_due_days) : null,
            'subtotal' => $subtotal,
            'discount' => 0,
            'tax_percent' => $settings->default_tax_percent,
            'tax_amount' => $tax,
            'total' => $subtotal + $tax,
            'paid' => 1000,
            'note' => null,
        ]);
        $invoice->setRelation('party', new Party([
            'type' => 'customer',
            'name' => __('Sample :name', ['name' => Party::label('customer')]),
            'code' => '001',
            'address' => $settings->address,
            'phone' => '98XXXXXXXX',
        ]));
        $invoice->setRelation('lines', $lines);
        $invoice->setRelation('payments', collect());

        return $invoice;
    }

    public function update(Request $request)
    {
        $this->allow('edit', 'settings');

        $tab = $this->pick($request->input('tab'), self::TABS);
        $settings = InvoiceSetting::current();
        $data = $request->validate(self::RULES[$tab]);

        if ($tab === 'business') {
            unset($data['logo']);
            $data['default_tax_percent'] = $data['default_tax_percent'] ?? 0;

            if ($request->boolean('remove_logo') || $request->hasFile('logo')) {
                if ($settings->logo && Storage::disk('public')->exists($settings->logo)) {
                    Storage::disk('public')->delete($settings->logo);
                }
                $data['logo'] = $request->file('logo')?->store('uploads', 'public');
            }
        } else {
            $data['income_prefix'] = $data['income_prefix'] ?? '';
            $data['expense_prefix'] = $data['expense_prefix'] ?? '';
            $data['default_due_days'] = $data['default_due_days'] ?? 0;
            $data['show_signature'] = $request->boolean('show_signature');
        }

        $settings->update($data);
        InvoiceSetting::forget();

        return redirect()->route('accounts.settings.edit', ['tab' => $tab])->with([
            'alert-type' => 'success',
            'message' => __('Settings saved'),
        ]);
    }
}
