<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use App\Support\Accounts\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

/**
 * A form kept unfinished (मस्यौदा) by the one writing it — a meeting,
 * letter or agreement, a member, an asset, an advance… any module whose
 * page shows the drafts fold (accounts/partials/drafts.blade.php). Only its
 * writer sees it; it never counts as a record.
 */
class OfficeDraft extends Model
{
    use BelongsToOffice;

    /** The Office Records tabs (the first modules that kept drafts). */
    public const MODULES = ['minutes', 'letters', 'agreements'];

    protected $fillable = ['module', 'data', 'created_by'];

    protected $casts = ['data' => 'array'];

    public function scopeMine($query, $module)
    {
        return $query->where('module', $module)->where('created_by', auth()->id());
    }

    /**
     * May a module keep drafts? Any permission group of the books that adds
     * or edits records ("members", "advances", "assets", "plans"…).
     */
    public static function allowed($module): bool
    {
        $group = Permissions::GROUPS[$module] ?? null;

        return is_string($module) && $group && (in_array('create', $group[2], true) || in_array('edit', $group[2], true));
    }

    /** The office module a draft's permission group belongs to (null: always on). */
    public static function officeModule($module): ?string
    {
        return Permissions::GROUPS[$module][1] ?? null;
    }

    /** Where to go back to after keeping or removing a draft. */
    public static function pageUrl($module): string
    {
        return Route::has("accounts.{$module}.index") ? route("accounts.{$module}.index") : url()->previous();
    }

    /** The signed-in user's drafts of a module, as the drafts partial and NCDrafts read them. */
    public static function listFor($module, int $limit = 100): array
    {
        return static::mine($module)->latest('updated_at')->limit($limit)->get()
            ->map(fn ($d) => ['id' => $d->id, 'data' => $d->data, 'at' => $d->updated_at?->format('Y-m-d H:i'), 'destroy' => route('accounts.office-drafts.destroy', $d)])
            ->values()->all();
    }
}
