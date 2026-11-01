<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;

/**
 * Writes who created, changed or deleted the row to the audit trail. Only
 * fields that really changed are kept; running totals the books work out
 * by themselves (paid, quantity) are not news.
 */
trait Audited
{
    public static function bootAudited()
    {
        static::created(fn ($model) => AuditLog::record('created', $model));
        static::updated(fn ($model) => AuditLog::record('updated', $model));
        static::deleted(fn ($model) => AuditLog::record('deleted', $model));
    }

    /** What the trail calls this row: its number, else its name. */
    public function auditLabel()
    {
        return $this->number ?? $this->name ?? $this->description ?? '#'.$this->getKey();
    }
}
