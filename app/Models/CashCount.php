<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/** Cash counted in hand on a day, against the books: the figures as they stood, the difference and its reason. */
class CashCount extends Model
{
    use Audited, BelongsToOffice;

    protected $fillable = ['date', 'opening', 'received', 'paid', 'book', 'counted', 'difference', 'note', 'created_by'];

    protected $casts = ['date' => 'date', 'opening' => 'float', 'received' => 'float', 'paid' => 'float', 'book' => 'float', 'counted' => 'float', 'difference' => 'float'];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
