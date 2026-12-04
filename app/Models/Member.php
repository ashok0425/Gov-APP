<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A member of the office (a user group, cooperative, committee...): the
 * membership number the office gives, when they joined, until when the
 * membership runs, and a photo for the ID card. Nothing here posts to the
 * books; fees are charged from member dues.
 */
class Member extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const STATUSES = ['active' => ['सक्रिय', 'Active'], 'inactive' => ['निष्क्रिय', 'Inactive']];

    protected $fillable = [
        'membership_no', 'name', 'joined_on', 'phone', 'address', 'valid_until', 'status', 'description', 'photo', 'extra', 'created_by', 'minute_id', 'agreement_id', 'ref_note',
    ];

    protected $casts = [
        'joined_on' => 'date',
        'valid_until' => 'date',
        'extra' => 'array',
    ];

    public function auditLabel()
    {
        return $this->membership_no.' '.$this->name;
    }
}
