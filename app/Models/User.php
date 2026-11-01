<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable implements MustVerifyEmail
{
    use SoftDeletes;

    use HasApiTokens;
    use HasFactory;
    use HasProfilePhoto;
    use Notifiable;
    use TwoFactorAuthenticatable;
    use HasRoles {
        checkPermissionTo as protected rolesCheckPermissionTo;
    }

    /**
     * An office login uses the shared website only where its office has
     * that part switched on (posts, or the menu categories); whatever was
     * ticked for it stays off otherwise.
     */
    public function checkPermissionTo($permission, $guardName = null): bool
    {
        if (is_string($permission) && $this->office_id) {
            $office = $this->homeOffice();
            $module = Office::WEBSITE_MODULES[strstr($permission, ':', true)] ?? null;
            if ($module && $office && ! $office->hasModule($module)) {
                return false;
            }

            // The office's admin: everything its office has switched on.
            if ($this->is_office_admin && $office && \App\Http\Controllers\OfficeController::adminPermissions($office)->contains($permission)) {
                return true;
            }
        }

        return $this->rolesCheckPermissionTo($permission, $guardName);
    }

    /** The office this login belongs to (the one open, when it is the same). */
    public function homeOffice()
    {
        if (! $this->office_id) {
            return null;
        }

        return $this->office_id === Office::currentId() ? Office::current() : Office::find($this->office_id);
    }


    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'business_id',
        'address',
       'role',
       'is_owner',
       'status'
    ];

    protected $casts = [
        'is_office_admin' => 'boolean',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];


    public function business(){
        return $this->belongsTo(Business::class);
    }

    /** The office whose books this login keeps. None for a super admin. */
    public function office()
    {
        return $this->belongsTo(Office::class);
    }

    /** The menu nodes this employee is pinned to. */
    public function categories()
    {
        return $this->belongsToMany(Category::class);
    }

    /** Super admins run the whole site: every menu node, every post. */
    public function isSuperAdmin()
    {
        return $this->role == 1 || $this->can('do:anything');
    }

    /**
     * The nodes this user is confined to — exactly what was ticked on the
     * employee form, every level included. They may file posts only at
     * them (the post list itself shows only their own posts). Empty means
     * unrestricted: super admins, and anyone with nothing assigned.
     */
    public function scopedCategories()
    {
        if ($this->isSuperAdmin()) {
            return collect();
        }

        return $this->categories;
    }

    /** Whether this user is confined to part of the menu. */
    public function isPinned()
    {
        return $this->scopedCategories()->isNotEmpty();
    }

    /**
     * The pinned nodes as readable paths, one per branch: a node that has a
     * pinned node beneath it is already named by that deeper path.
     */
    public function pinnedPaths()
    {
        $categories = $this->categories;
        $onTheWay = $categories->flatMap(fn ($node) => $node->ancestors()->pluck('id'));

        return $categories
            ->reject(fn ($node) => $onTheWay->contains($node->id))
            ->map->pathName();
    }
}
