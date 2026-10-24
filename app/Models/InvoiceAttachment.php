<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A named picture kept with an invoice: a bill, a receipt, a cheque. */
class InvoiceAttachment extends Model
{
    protected $fillable = ['name', 'path'];

    protected static function booted()
    {
        // The file goes with its row.
        static::deleted(fn ($attachment) => Storage::disk('public')->delete($attachment->path));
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
