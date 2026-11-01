<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A decision in the office's minute book. Money in and out, advances,
 * wages and register entries can point to the decision behind them.
 */
class Minute extends Model
{
    use SoftDeletes;

    use BelongsToOffice;

    protected $fillable = ['number', 'date', 'title', 'summary'];

    protected $casts = ['date' => 'date'];

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    /** "Decision 4 — Fire line budget", for pickers and links. */
    public function getLabelAttribute()
    {
        return trim($this->number.' — '.$this->title, ' —');
    }

    /** The picker's list: newest decision first. */
    public static function options()
    {
        return static::orderByDesc('date')->orderByDesc('id')->get(['id', 'number', 'title', 'date']);
    }
}
