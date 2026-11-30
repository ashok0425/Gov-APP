<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A unit an office counts its products and items in: kg, packet, bottle... */
class Unit extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    /** What a new office starts with. */
    public const DEFAULTS = ['pcs', 'packet', 'kg', 'gram', 'litre', 'ml', 'bottle', 'carton', 'dozen', 'sack', 'box', 'metre'];

    protected $fillable = ['name', 'active', 'description'];

    protected $casts = ['active' => 'boolean'];

    /** The current office's units by name; the usual ones when it has none yet. */
    public static function names()
    {
        if (! Office::currentId()) {
            return collect(self::DEFAULTS);
        }

        if (! static::withTrashed()->exists()) {
            // Quietly: the usual list is not news for the audit trail.
            static::withoutEvents(function () {
                foreach (self::DEFAULTS as $name) {
                    static::forceCreate(['name' => $name, 'office_id' => Office::currentId()]);
                }
            });
        }

        return static::orderBy('name')->pluck('name');
    }

    /** Keeps a unit typed or picked on a form in the office's list. */
    public static function remember(?string $name)
    {
        $name = trim((string) $name);
        if ($name === '' || mb_strlen($name) > 30 || ! Office::currentId()) {
            return;
        }

        $unit = static::withTrashed()->where('name', $name)->first();
        if (! $unit) {
            static::create(['name' => $name]);
        } elseif ($unit->trashed()) {
            $unit->restore();
        }
    }
}
