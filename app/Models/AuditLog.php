<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** One line of the audit trail: who did what to which record, and when. */
class AuditLog extends Model
{
    use BelongsToOffice;

    public const UPDATED_AT = null;

    /** Fields the books keep up by themselves. */
    protected const QUIET = ['updated_at', 'created_at', 'paid', 'quantity', 'payable', 'remember_token'];

    /** Model => what the trail calls it. */
    public const SUBJECTS = [
        'Invoice' => 'Bill',
        'Payment' => 'Payment',
        'Party' => 'Customer / supplier',
        'AccountItem' => 'Item',
        'AccountCategory' => 'Category',
        'StockProduct' => 'Product',
        'StockMove' => 'Stock adjustment',
        'ProductReturn' => 'Return',
        'ReturnRefund' => 'Return refund',
        'ReturnRequest' => 'Return request',
        'BillDraft' => 'Unfinished entry',
        'CashCount' => 'Cash count',
        'Voucher' => 'Voucher',
        'LedgerAccount' => 'Ledger account',
        'InvoiceSetting' => 'Organization setup',
        'MoneyAccount' => 'Money account',
        'BankReconciliation' => 'Bank reconciliation',
        'TaxRate' => 'Tax rate',
        'Unit' => 'Unit',
        'StockAdjustment' => 'Stock adjustment',
        'Member' => 'Member',
        'Advance' => 'Advance / deposit',
        'Asset' => 'Asset',
        'Budget' => 'Budget',
        'BudgetRevision' => 'Budget revision',
        'OfficeRecord' => 'Office record',
        'RegisterEntry' => 'Register entry',
        'Payroll' => 'Payroll',
        'ApprovalRequest' => 'Approval request',
        'OfficeDraft' => 'Draft',
    ];

    protected $fillable = ['office_id', 'user_id', 'action', 'subject_type', 'subject_id', 'label', 'changes', 'created_at'];

    protected $casts = [
        'changes' => 'array',
        'created_at' => 'datetime',
    ];

    public static function record($action, Model $model)
    {
        if (method_exists($model, 'shouldAudit') && ! $model->shouldAudit()) {
            return null;
        }

        $changes = null;

        if ($action === 'updated') {
            $changes = collect($model->getChanges())
                ->except(self::QUIET)
                ->map(fn ($new, $field) => [self::plain($model->getOriginal($field)), self::plain($new)])
                ->filter(fn ($pair) => (string) $pair[0] !== (string) $pair[1]);

            if ($changes->isEmpty()) {
                return null;
            }
            $changes = $changes->all();
        }

        $officeId = $model->getAttribute('office_id') ?? Office::currentId();

        return static::create([
            'office_id' => $officeId,
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => class_basename($model),
            'subject_id' => $model->getKey(),
            'label' => mb_substr((string) $model->auditLabel(), 0, 255),
            'changes' => $changes,
            'created_at' => now(),
        ]);
    }

    protected static function plain($value)
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return is_array($value) ? json_encode($value) : $value;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getSubjectLabelAttribute()
    {
        return __(self::SUBJECTS[$this->subject_type] ?? $this->subject_type);
    }
}
