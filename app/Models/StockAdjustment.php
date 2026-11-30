<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A stock adjustment asked for, with its reason: the shelf was counted and
 * holds another number (count), or what the stock is worth per unit was
 * wrong (value). Nothing changes until it is approved; then a count posts a
 * stock move for the difference and a value posts the difference in worth.
 */
class StockAdjustment extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const STATUSES = ['pending' => ['स्वीकृति बाँकी', 'Pending'], 'approved' => ['स्वीकृत', 'Approved'], 'rejected' => ['अस्वीकृत', 'Rejected']];

    protected $fillable = [
        'number', 'stock_product_id', 'kind', 'location', 'batch', 'date', 'before', 'after', 'delta', 'value_delta',
        'reason', 'note', 'status', 'review_note', 'requested_by', 'decided_by', 'decided_at',
    ];

    protected $casts = [
        'date' => 'date',
        'before' => 'float',
        'after' => 'float',
        'delta' => 'float',
        'value_delta' => 'float',
        'decided_at' => 'datetime',
    ];

    public function product()
    {
        return $this->belongsTo(StockProduct::class, 'stock_product_id')->withTrashed();
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public static function nextNumber()
    {
        $n = (int) static::withTrashed()->count() + 1;
        do {
            $number = 'ADJ-'.str_pad($n++, 4, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('number', $number)->exists());

        return $number;
    }
}
