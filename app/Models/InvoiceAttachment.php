<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A named picture kept with an invoice: a bill, a receipt, a cheque. */
class InvoiceAttachment extends Model
{
    use SoftDeletes;

    use BelongsToOffice;

    protected $fillable = ['name', 'path'];

    protected static function booted()
    {
        static::creating(fn ($attachment) => $attachment->office_id ??= $attachment->invoice?->office_id);

        // The file goes with its row.
        static::forceDeleted(fn ($attachment) => Storage::disk('public')->delete($attachment->path));
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function getUrlAttribute()
    {
        return getImage($this->path);
    }
}
