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

    public const TYPES = [
        'receipt' => ['Receipt voucher', 'RV-', 'Money received into cash or bank'],
        'payment' => ['Payment voucher', 'PV-', 'Money paid out of cash or bank'],
        'journal' => ['Journal voucher', 'JV-', 'Adjustment that moves no cash'],
        'contra' => ['Contra voucher', 'CV-', 'Money moved between cash and bank'],
    ];

    protected $fillable = ['type', 'number', 'date', 'narration', 'amount', 'minute_id', 'created_by'];

    protected $casts = [
        'date' => 'date',
        'amount' => 'float',
    ];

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

    public function getTypeLabelAttribute()
    {
        return __(self::TYPES[$this->type][0] ?? $this->type);
    }

    public static function nextNumber($type)
    {
        $prefix = self::TYPES[$type][1] ?? 'V-';
        $count = static::where('type', $type)->count() + 1;

        do {
            $number = $prefix.str_pad($count++, 3, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('number', $number)->exists());

        return $number;
    }
}
