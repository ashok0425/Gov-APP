<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A kind of business — Shop, Government office, School. The super admin
 * sets which modules it comes with; a business added under it starts with
 * those switched on, and the sidebar lists businesses by their type.
 */
class BusinessType extends Model
{
    /** Icons offered on the type form. */
    public const ICONS = [
        'fas fa-store' => 'Shop',
        'fas fa-landmark' => 'Government',
        'fas fa-school' => 'School',
        'fas fa-hospital' => 'Health',
        'fas fa-hands-helping' => 'Organisation',
        'fas fa-industry' => 'Industry',
        'fas fa-hotel' => 'Hotel',
        'fas fa-briefcase' => 'Office',
        'fas fa-building' => 'Other',
    ];

    protected $fillable = ['name', 'icon', 'description', 'modules', 'sort', 'status'];

    protected $casts = [
        'modules' => 'array',
        'status' => 'boolean',
    ];

    public function offices()
    {
        return $this->hasMany(Office::class);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort')->orderBy('name');
    }

    /** The icon, or a building when none is picked. */
    public function iconClass()
    {
        return $this->icon ?: 'fas fa-building';
    }

    /** Its modules, or every module when none were saved. */
    public function moduleKeys()
    {
        return $this->modules ?? array_keys(Office::MODULES);
    }
}
