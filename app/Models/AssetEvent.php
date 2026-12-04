<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * One thing done to an asset, and what it posts (see Ledger::assets):
 *
 *   acquire, purchase   a bill to the supplier (kind asset): Dr Fixed assets / Supplies, Cr Payable
 *   acquire, opening    owned before the books began:        Dr Fixed assets / Supplies, Cr Opening equity
 *   pay                 a payment on that bill:              Dr Payable, Cr Cash / Bank
 *   depreciate          for a month (period YYYY-MM):        Dr Depreciation, Cr Accumulated depreciation
 *   issue               supplies taken for use:              Dr Supplies used, Cr Supplies
 *   dispose             sold or removed:  Dr Cash (received) + Accumulated depreciation, Cr the asset, the rest to loss / gain
 *   update              details corrected: posts nothing
 *
 * An acquisition, depreciation or supplies issue may name the fund (कोष) it
 * is charged to, from the office's Fund split.
 *   reverse             takes back one of the above (reversed_at set on it)
 */
class AssetEvent extends Model
{
    use BelongsToOffice;

    public const ACTIONS = [
        'acquire' => ['खरिद / सुरु सम्पत्ति हिसाबमा ल्याउने', 'Recognize acquisition / opening asset'],
        'pay' => ['सम्पत्ति खरिदको भुक्तानी', 'Pay acquisition invoice'],
        'depreciate' => ['मूल्यह्रास लागू गर्ने', 'Post depreciation'],
        'issue' => ['प्रयोग सामग्री निकासा', 'Issue supplies for use'],
        'dispose' => ['सम्पत्ति बिक्री / हटाउने', 'Dispose / sell asset'],
        'reverse' => ['गलत चढेको हिसाब रद्द गर्ने', 'Cancel an incorrect posting'],
        'update' => ['दर्ता विवरण सच्याउने', 'Edit registered details'],
    ];

    public const BASES = [
        'purchase' => ['खरिद — तिर्न बाँकीमा जोड्ने', 'Purchase — link to payable'],
        'opening' => ['सुरु सम्पत्ति — पूँजीसँग जोड्ने', 'Opening asset — equity counterpart'],
    ];

    protected $fillable = [
        'asset_id', 'action', 'date', 'amount', 'quantity', 'basis', 'period', 'party_id', 'invoice_id', 'payment_id',
        'method', 'money_account_id', 'budget_id', 'budget_program', 'agreement_id', 'reverses_id', 'reversed_at', 'description', 'files', 'created_by', 'fund',
    ];

    protected $casts = [
        'date' => 'date',
        'amount' => 'float',
        'quantity' => 'float',
        'reversed_at' => 'datetime',
        'files' => 'array',
    ];

    public function asset()
    {
        return $this->belongsTo(Asset::class)->withTrashed();
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Still standing and something that counts: not reversed, not a reversal or an edit. */
    public function counts()
    {
        return ! $this->reversed_at && ! in_array($this->action, ['reverse', 'update'], true);
    }
}
