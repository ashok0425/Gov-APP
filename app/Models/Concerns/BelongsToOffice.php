<?php

namespace App\Models\Concerns;

use App\Models\Office;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Rows kept per office. Behind a login, every query sees only the current
 * office's rows — none at all when no office is open — and new rows are
 * filed under it. Without a login (console, a queue) nothing is filtered
 * unless Office::within() names an office.
 */
trait BelongsToOffice
{
    public static function bootBelongsToOffice()
    {
        static::addGlobalScope('office', function (Builder $query) {
            $id = Office::currentId();

            if ($id) {
                $query->where($query->qualifyColumn('office_id'), $id);
            } elseif (Auth::check()) {
                $query->whereRaw('1 = 0');
            }
        });

        static::creating(function ($model) {
            $model->office_id ??= Office::currentId();
        });
    }

    public function office()
    {
        return $this->belongsTo(Office::class);
    }
}
