<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A voucher: an entry made straight to the ledger, its debits equal to its
 * credits. Receipt: money comes into cash or bank. Payment: money goes out.
 * Journal: an adjustment with no cash. Contra: money moved between cash and
 * bank.
 */
class Voucher extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    /**
     * type => [name, number prefix, hint]. Numbers run VCHR-00001 as in the
     * Nepal Connect reference; vouchers numbered before (RV-001 …) keep
     * their numbers.
     */
    public const TYPES = [
        'receipt' => ['Receipt voucher', 'VCHR-', 'Money received into cash or bank'],
        'payment' => ['Payment voucher', 'VCHP-', 'Money paid out of cash or bank'],
        'journal' => ['Journal voucher', 'VCHJ-', 'Adjustment that moves no cash'],
        'contra' => ['Transfer voucher', 'VCHT-', 'Money moved between cash and bank'],
    ];

    /** posted: in the books; draft: written down, posts nothing; reversed: taken back by an opposite voucher. */
    public const STATUSES = ['posted' => ['लागू', 'Posted'], 'draft' => ['मस्यौदा', 'Draft'], 'reversed' => ['उल्टाइएको', 'Reversed']];

    protected $fillable = [
        'type', 'party_id', 'status', 'number', 'date', 'narration', 'reference', 'attachment', 'attachment_name', 'files', 'amount', 'minute_id',
        'agreement_id', 'reference_note',
        'reversal_of', 'reversal_reason', 'reversed_at', 'reversed_by', 'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'amount' => 'float',
        'reversed_at' => 'datetime',
        'files' => 'array',
    ];

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    protected $attributes = ['status' => 'posted'];

    public function reverser()
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /** The voucher this one takes back, when it is a reversal. */
    public function original()
    {
        return $this->belongsTo(self::class, 'reversal_of');
    }

    /**
     * Takes a posted voucher back: an opposite voucher dated $date, and this
     * one marked reversed with the reason. Both stay in the books, netting
     * to nothing.
     */
    public function reverse($reason, $date = null)
    {
        $reversal = static::create([
            'type' => $this->type, 'status' => 'posted', 'number' => static::nextNumber($this->type), 'date' => $date ?? today(),
            'narration' => __('Reversal of :number', ['number' => $this->number]).' — '.$reason, 'amount' => $this->amount,
            'reversal_of' => $this->id, 'created_by' => auth()->id(),
        ]);
        $reversal->entries()->createMany($this->entries->map(fn ($e) => [
            'ledger_account_id' => $e->ledger_account_id, 'debit' => $e->credit, 'credit' => $e->debit,
        ])->all());
        $this->update(['status' => 'reversed', 'reversal_reason' => $reason, 'reversed_at' => now(), 'reversed_by' => auth()->id()]);

        return $reversal;
    }

    public function entries()
    {
        return $this->hasMany(VoucherEntry::class)->orderBy('id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }

    /** The signed agreement (an "agreements" office record) it was made under. */
    public function agreement()
    {
        return $this->belongsTo(OfficeRecord::class, 'agreement_id');
    }

    public function getTypeLabelAttribute()
    {
        return __(self::TYPES[$this->type][0] ?? $this->type);
    }

    public static function nextNumber($type)
    {
        $prefix = self::TYPES[$type][1] ?? 'VCHJ-';
        // Next after the highest of this prefix, whatever the older numbers were.
        $count = static::withTrashed()->where('number', 'like', $prefix.'%')->pluck('number')
            ->map(fn ($n) => (int) substr($n, strlen($prefix)))->max() + 1;

        do {
            $number = $prefix.str_pad($count++, 5, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('number', $number)->exists());

        return $number;
    }
}
