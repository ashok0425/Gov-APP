<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/** A day (or half) a worker was present, and whether it has been paid. */
class Attendance extends Model
{
    use BelongsToOffice;

    protected $fillable = ['worker_id', 'date', 'days', 'rate', 'work', 'labour_entry_id'];

    protected $casts = [
        'date' => 'date',
        'days' => 'float',
        'rate' => 'float',
    ];

    public function worker()
    {
        return $this->belongsTo(Worker::class);
    }

    public function entry()
    {
        return $this->belongsTo(LabourEntry::class, 'labour_entry_id');
    }

    /**
     * Not paid yet — or paid on a bill that has since been deleted, which
     * puts the day back to owed.
     */
    public function scopeUnpaid($query)
    {
        return $query->where(fn ($q) => $q->whereNull('labour_entry_id')
            ->orWhereHas('entry', fn ($e) => $e->whereNull('invoice_id')));
    }

    public function getIsPaidAttribute()
    {
        return $this->labour_entry_id && $this->entry?->invoice_id;
    }

    public function getAmountAttribute()
    {
        return round($this->days * $this->rate, 2);
    }
}
