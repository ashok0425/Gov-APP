<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use App\Support\Bs;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A period's pay for one staff member (तलब गणना), worked out from the
 * attendance in that period — the reference's staffPayroll():
 *
 *   credited = full days + half days / 2 + paid leave (+ weekly days off for monthly staff)
 *   earnings = daily rate × credited, or monthly salary ÷ days in the period × credited
 *   gross    = earnings + overtime hours × hourly rate + allowance
 *   net      = gross − other deductions
 *
 * Approved, it goes into the books as a salary bill for the net, unpaid —
 * paid later from Receivables / Payables — with a journal moving the
 * deductions from salary expense to a liability, so salary expense is the
 * gross. Reversing it (while nothing is paid) cancels the bill and the
 * journal and frees the attendance; the record stays.
 */
class Payroll extends Model
{
    use Audited, BelongsToOffice;

    /** A period is at most this many days (the reference's 62). */
    public const MAX_DAYS = 62;

    /** status => [ne, en] (approved splits by what has been paid). */
    public const STATUSES = [
        'pending' => ['स्वीकृतिको प्रतीक्षामा', 'Awaiting approval'],
        'approved' => ['स्वीकृत — भुक्तानी बाँकी', 'Approved — unpaid'],
        'part-paid' => ['आंशिक भुक्तानी भएको', 'Partly paid'],
        'paid' => ['भुक्तानी भइसकेको', 'Paid'],
        'reversed' => ['रद्द गरिएको', 'Reversed'],
    ];

    protected $fillable = [
        'worker_id', 'number', 'start_date', 'end_date', 'period_days', 'recorded_days', 'full_days', 'half_days', 'paid_leave', 'unpaid_days',
        'credited_days', 'pay_type', 'base', 'earned', 'overtime_hours', 'overtime_rate', 'overtime_amount', 'allowance', 'deduction', 'gross', 'net',
        'date', 'due_date', 'description', 'fund', 'budget_program', 'agreement_id', 'minute_id', 'ref_note', 'invoice_id', 'voucher_id',
        'status', 'reversed_on', 'reversal_reason', 'reversed_by', 'created_by',
    ];

    protected $casts = [
        'start_date' => 'date', 'end_date' => 'date', 'date' => 'date', 'due_date' => 'date', 'reversed_on' => 'date',
        'full_days' => 'float', 'half_days' => 'float', 'paid_leave' => 'float', 'unpaid_days' => 'float', 'credited_days' => 'float',
        'base' => 'float', 'earned' => 'float', 'overtime_hours' => 'float', 'overtime_rate' => 'float', 'overtime_amount' => 'float',
        'allowance' => 'float', 'deduction' => 'float', 'gross' => 'float', 'net' => 'float',
    ];

    public function worker()
    {
        return $this->belongsTo(Worker::class)->withTrashed();
    }

    /** The salary bill, even once cancelled. */
    public function invoice()
    {
        return $this->belongsTo(Invoice::class)->withTrashed();
    }

    public function voucher()
    {
        return $this->belongsTo(Voucher::class)->withTrashed();
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class)->orderBy('date');
    }

    public function auditLabel()
    {
        return trim($this->number.' '.$this->worker?->name.' '.$this->period_label);
    }

    /** Standing: approved, not reversed, its bill not deleted. */
    public function scopeActive($query)
    {
        return $query->where('status', 'approved')->whereHas('invoice', fn ($q) => $q->withoutTrashed());
    }

    public function scopeOverlapping($query, $from, $to)
    {
        return $query->whereDate('start_date', '<=', Carbon::parse($to)->toDateString())
            ->whereDate('end_date', '>=', Carbon::parse($from)->toDateString());
    }

    public function getIsActiveAttribute()
    {
        return $this->status === 'approved' && $this->invoice && ! $this->invoice->trashed();
    }

    public function getPaidAttribute()
    {
        return $this->is_active ? round((float) $this->invoice->paid, 2) : 0.0;
    }

    public function getOutstandingAttribute()
    {
        return $this->is_active ? round(max(0, (float) $this->invoice->total - (float) $this->invoice->paid), 2) : 0.0;
    }

    /** approved | part-paid | paid | reversed */
    public function getStateAttribute()
    {
        if (! $this->is_active) {
            return 'reversed';
        }

        return $this->outstanding <= 0 ? 'paid' : ($this->paid > 0 ? 'part-paid' : 'approved');
    }

    /** "2026-11-01 – 2026-11-30" in BS. */
    public function getPeriodLabelAttribute()
    {
        return $this->start_date ? bs_date($this->start_date).' – '.bs_date($this->end_date) : '';
    }

    /**
     * The payroll (or pending approval request) already covering any day
     * from $start to $end, as the reference's staffPayrollStatus(): status
     * pending | approved | part-paid | paid, with its figures. Null: none.
     */
    public static function statusFor(Worker $worker, $start, $end, bool $includePending = true): ?array
    {
        $payroll = static::active()->with('invoice')->where('worker_id', $worker->id)->overlapping($start, $end)->orderBy('start_date')->first();
        if ($payroll) {
            return [
                'status' => $payroll->state, 'id' => $payroll->id, 'number' => $payroll->number,
                'start' => $payroll->start_date->toDateString(), 'end' => $payroll->end_date->toDateString(), 'period' => $payroll->period_label,
                'net' => $payroll->net, 'paid' => $payroll->paid, 'remaining' => $payroll->outstanding,
            ];
        }

        if ($includePending) {
            $from = Carbon::parse($start)->toDateString();
            $to = Carbon::parse($end)->toDateString();
            $request = ApprovalRequest::pending()->where('module', 'labour')->where('action', 'payroll')
                ->where('record_type', $worker->getMorphClass())->where('record_id', $worker->id)->get()
                ->first(fn ($r) => ($r->payload['start_date'] ?? '9') <= $to && ($r->payload['end_date'] ?? '0') >= $from);
            if ($request) {
                return ['status' => 'pending', 'request' => $request->number, 'start' => $request->payload['start_date'], 'end' => $request->payload['end_date']];
            }
        }

        return null;
    }

    /**
     * Works the pay out (the live panel and the posting use the same). Throws
     * a ValidationException ("ne / en") when it cannot be paid: no or
     * incomplete attendance, a period already paid, overtime without a rate,
     * nothing left after deductions.
     *
     * @param  array  $input  start_date, end_date, overtime_rate, allowance, deduction
     */
    public static function calculate(Worker $worker, array $input): array
    {
        $fail = fn ($message) => throw ValidationException::withMessages(['payroll' => $message]);

        try {
            $start = Carbon::parse($input['start_date'] ?? '')->startOfDay();
            $end = Carbon::parse($input['end_date'] ?? '')->startOfDay();
        } catch (\Throwable $e) {
            $fail('तलब अवधिको सुरु र अन्तिम मिति छान्नुहोस्। / Select payroll start and end dates.');
        }
        if (empty($input['start_date']) || empty($input['end_date'])) {
            $fail('तलब अवधिको सुरु र अन्तिम मिति छान्नुहोस्। / Select payroll start and end dates.');
        }
        $days = (int) $start->diffInDays($end, false) + 1;
        if ($days < 1 || $days > self::MAX_DAYS) {
            $fail('तलब अवधि मिलाउनुहोस् (६२ दिनभित्र)। / Select a payroll period within 62 days.');
        }
        if ($end->gt(today())) {
            $fail('भविष्यको दिनको तलब गणना गर्न मिल्दैन। / The period cannot end in the future.');
        }
        if (static::statusFor($worker, $start, $end, false)) {
            $fail('यस अवधिको तलब हिसाब भइसकेको छ। पुरानो हिसाब हेर्नुहोस्। / Payroll already exists for this period; open the existing record.');
        }
        if ($worker->paidTheOldWay($start, $end)) {
            $fail('यस अवधिका केही दिनको तलब / ज्याला पहिले नै भुक्तानी भइसकेको छ। / Some days in this period were already paid on an earlier salary bill.');
        }

        $rows = $worker->dayStatuses($start, $end);
        if (! $rows) {
            $fail('छानिएको अवधिमा यस कर्मचारीको हाजिरी भेटिएन। हाजिरी राख्नुहोस् वा अवधि जाँच्नुहोस्। / No attendance found for this employee and period. Record attendance or check the dates.');
        }
        $monthly = $worker->isMonthly();
        if ($monthly && count($rows) !== $days) {
            $fail('छानिएको अवधिका सबै दिनको हाजिरी पूरा छैन। छुटेको दिनको हाजिरी वा बिदा राख्नुहोस्। / Attendance is incomplete for this period. Record missing attendance or leave.');
        }

        $full = $half = $paidLeave = $unpaid = $off = 0;
        $hours = 0.0;
        foreach ($rows as $row) {
            match ($row['status']) {
                'present' => $full++,
                'half' => $half++,
                'paid-leave' => $paidLeave++,
                'off' => $off++,
                default => $unpaid++,
            };
            $hours += (float) $row['overtime'];
        }

        $money = fn ($key) => round(max(0, (float) ($input[$key] ?? 0)), 2);
        $credited = $full + $half / 2 + $paidLeave + $off;
        $base = round((float) $worker->rate, 2);
        $earned = round(($monthly ? $base / $days : $base) * $credited, 2);
        $rate = $money('overtime_rate');
        if ($hours > 0 && $rate <= 0) {
            $fail('ओभरटाइमको प्रतिघण्टा दर राख्नुहोस्। / Enter the overtime hourly rate.');
        }
        $overtime = round($hours * $rate, 2);
        $allowance = $money('allowance');
        $deduction = $money('deduction');
        $gross = round($earned + $overtime + $allowance, 2);
        $net = round($gross - $deduction, 2);
        if ($net <= 0) {
            $fail('कट्टीपछि तलब शून्यभन्दा बढी हुनुपर्छ। / Net pay must be positive.');
        }

        return [
            'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'period_days' => $days, 'recorded_days' => count($rows),
            'full_days' => $full, 'half_days' => $half, 'paid_leave' => $paidLeave, 'unpaid_days' => $unpaid, 'off_days' => $off,
            'credited_days' => $credited, 'pay_type' => $monthly ? 'monthly' : 'daily', 'base' => $base, 'earned' => $earned,
            'overtime_hours' => round($hours, 2), 'overtime_rate' => $rate, 'overtime_amount' => $overtime,
            'allowance' => $allowance, 'deduction' => $deduction, 'gross' => $gross, 'net' => $net,
        ];
    }

    /**
     * Approves the pay into the books: the payroll, its salary bill (unpaid,
     * to the staff member as a payee) and the deductions journal; the
     * attendance and leave of the period point to it.
     */
    public static function post(Worker $worker, array $input): self
    {
        $c = static::calculate($worker, $input);

        return DB::transaction(function () use ($worker, $input, $c) {
            $date = Carbon::parse($input['date'] ?? today())->startOfDay();
            $last = static::pluck('number')->map(fn ($n) => (int) substr((string) $n, 4))->max() ?? 0;
            $number = 'PAY-'.str_pad($last + 1, 4, '0', STR_PAD_LEFT);
            $span = bs_date($c['start_date']).' – '.bs_date($c['end_date']);
            $party = $worker->payee();

            // The budget programme the pay is spent from, as bills keep it.
            $pos = ['payroll' => $number];
            if (! empty($input['budget_program'])) {
                $label = Budget::programOptions()[$input['budget_program']] ?? null;
                [$budgetId, $index] = array_map('intval', explode(':', $input['budget_program']) + [1 => 0]);
                $pos['budget'] = ['budget_id' => $budgetId, 'program' => $index, 'label' => $label];
            }
            if (! empty($input['fund'])) {
                $pos['fund'] = $input['fund'];
            }

            // One line for the earnings as worked out (days × a monthly day-rate would drift a paisa).
            $lines = [['तलब / ज्याला — '.$worker->name.' ('.$span.' · '.($c['credited_days'] + 0).' दिन)', 1, $c['earned']]];
            if ($c['overtime_amount'] > 0) {
                $lines[] = ['ओभरटाइम — '.$worker->name, $c['overtime_hours'], $c['overtime_rate']];
            }
            if ($c['allowance'] > 0) {
                $lines[] = ['थप भत्ता — '.$worker->name, 1, $c['allowance']];
            }

            $invoice = Invoice::record('expense', [
                'kind' => 'salary',
                'party_id' => $party->id,
                'minute_id' => $input['minute_id'] ?? null,
                'due_date' => $input['due_date'] ?? null,
                'note' => trim(($input['description'] ?? '').' · '.$number),
                'pos' => $pos,
            ], $lines, 0);
            // The deductions come off what is owed: the bill is for the net.
            $invoice->forceFill([
                'date' => $date, 'subtotal' => $c['gross'], 'discount' => $c['deduction'], 'total' => $c['net'],
            ])->save();
            $invoice->refreshPaid();

            $voucher = null;
            if ($c['deduction'] > 0) {
                $voucher = Voucher::create([
                    'type' => 'journal', 'status' => 'posted', 'number' => Voucher::nextNumber('journal'), 'date' => $date,
                    'narration' => 'तलब कट्टी / Salary deductions — '.$worker->name.' ('.$span.') · '.$number,
                    'reference' => $invoice->number, 'amount' => $c['deduction'], 'minute_id' => $input['minute_id'] ?? null, 'created_by' => Auth::id(),
                ]);
                LedgerAccount::ensureSystem();
                // ensureSystem remembers an office per process; make sure the salary account is there.
                $salary = LedgerAccount::where('system', 'salary')->value('id')
                    ?? LedgerAccount::forceCreate(['office_id' => Office::currentId(), 'code' => LedgerAccount::SYSTEM['salary'][0], 'name' => LedgerAccount::SYSTEM['salary'][1], 'type' => 'expense', 'system' => 'salary', 'status' => true])->id;
                $voucher->entries()->createMany([
                    ['ledger_account_id' => $salary, 'debit' => $c['deduction'], 'credit' => 0],
                    ['ledger_account_id' => static::deductionsAccount()->id, 'debit' => 0, 'credit' => $c['deduction']],
                ]);
            }

            $payroll = static::create(collect($c)->except('off_days')->all() + [
                'worker_id' => $worker->id, 'number' => $number, 'date' => $date, 'due_date' => $input['due_date'] ?? null,
                'description' => $input['description'] ?? null, 'fund' => $input['fund'] ?? null, 'budget_program' => $input['budget_program'] ?? null,
                'agreement_id' => $input['agreement_id'] ?? null, 'minute_id' => $input['minute_id'] ?? null, 'ref_note' => $input['ref_note'] ?? null,
                'invoice_id' => $invoice->id, 'voucher_id' => $voucher?->id, 'status' => 'approved', 'created_by' => Auth::id(),
            ]);

            $worker->attendances()->whereDate('date', '>=', $c['start_date'])->whereDate('date', '<=', $c['end_date'])->update(['payroll_id' => $payroll->id]);
            $worker->leaves()->getQuery()->overlapping($c['start_date'], $c['end_date'])->whereNull('payroll_id')->update(['payroll_id' => $payroll->id]);
            StaffEvent::log($worker, 'payroll', $date, ['payroll' => $number, 'period' => $span, 'invoice' => $invoice->number, 'gross' => $c['gross'], 'deduction' => $c['deduction']],
                $input['description'] ?? null, $c['net'], $payroll->id);

            return $payroll;
        });
    }

    /**
     * स्वीकृत तलब हिसाब रद्द: refused once anything is paid on the bill. The
     * bill is cancelled (kept, deleted from the books), the journal reversed,
     * the attendance and leave freed; the payroll stays, marked reversed.
     */
    public function reverse(string $reason, $date = null): self
    {
        if (! $this->is_active) {
            throw ValidationException::withMessages(['payroll' => 'उल्ट्याउन मिल्ने लागू कारोबार छान्नुहोस्। / Select an unreversed posting.']);
        }
        if ($this->invoice->payments()->exists() || $this->invoice->paid > 0) {
            throw ValidationException::withMessages(['payroll' => 'यो बिलमा प्राप्ति/भुक्तानी छ। पहिले त्यसलाई उल्ट्याउनुहोस्। / Reverse allocations first.']);
        }

        return DB::transaction(function () use ($reason, $date) {
            $date = Carbon::parse($date ?? today())->startOfDay();
            if ($this->voucher && $this->voucher->status === 'posted') {
                $this->voucher->reverse($reason, $date);
            }
            $this->invoice->delete();
            Attendance::where('payroll_id', $this->id)->update(['payroll_id' => null]);
            StaffLeave::where('payroll_id', $this->id)->update(['payroll_id' => null]);
            $this->update(['status' => 'reversed', 'reversed_on' => $date, 'reversal_reason' => $reason, 'reversed_by' => Auth::id()]);
            StaffEvent::log($this->worker, 'reverse', $date, ['payroll' => $this->number, 'period' => $this->period_label, 'invoice' => $this->invoice->number], $reason, $this->net, $this->id);

            return $this;
        });
    }

    /** The liability the deductions go to (made once per office). */
    public static function deductionsAccount(): LedgerAccount
    {
        $name = 'कर्मचारी तलब कट्टी तिर्न बाँकी / Staff salary deductions payable';
        $account = LedgerAccount::where('name', $name)->first();
        if ($account) {
            return $account;
        }
        $code = 2103;
        while (LedgerAccount::where('code', (string) $code)->exists()) {
            $code++;
        }

        return LedgerAccount::create(['code' => (string) $code, 'name' => $name, 'type' => 'liability', 'status' => true]);
    }

    /** The BS months (Y-m) any day from $start to $end falls in. */
    public static function bsMonths($start, $end): array
    {
        $keys = [];
        for ($m = Bs::startOfMonth(Carbon::parse($start)), $n = 0; $m->lte(Carbon::parse($end)) && $n < 6; $m = Bs::addMonths($m, 1), $n++) {
            $keys[] = Bs::format($m, 'Y-m');
        }

        return $keys;
    }
}
