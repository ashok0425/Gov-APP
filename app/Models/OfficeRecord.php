<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use App\Support\Bs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A record in one of the office registers of the Nepal Connect design:
 * letters in and out, documents and agreements, the work plan, and letters
 * written and printed here. MODULES says, per register, its name, the fields
 * its form asks for, its statuses and how it numbers its records.
 */
class OfficeRecord extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    /**
     * register => [
     *   ne, en, hint ne, hint en,
     *   fields: field => [ne, en, type, required],
     *   statuses: code => [ne, en],
     *   kinds: code => [ne, en] (letters only),
     *   number: label [ne, en] of the number it gives each record, or null,
     * ]
     */
    public const MODULES = [
        'letters' => [
            'ne' => 'पत्र दर्ता / चलानी', 'en' => 'Letters register',
            'hint' => ['आएको पत्रको दर्ता र पठाएको पत्रको चलानी, नम्बरसहित।', 'Letters received (registered) and sent (dispatched), numbered.'],
            'kinds' => ['incoming' => ['दर्ता — आएको पत्र', 'Incoming'], 'outgoing' => ['चलानी — पठाएको पत्र', 'Outgoing']],
            'number' => ['दर्ता / चलानी नं.', 'Register / dispatch no.'],
            'fields' => [
                'kind' => ['प्रकार', 'Type', 'kind', true],
                'date' => ['मिति', 'Date', 'date', true],
                'title' => ['विषय', 'Subject', 'text', true],
                'party' => ['पठाउने / प्राप्त गर्ने पक्ष', 'Sender / recipient', 'text', false],
                'reference' => ['सन्दर्भ / पत्र नम्बर', 'Reference / letter number', 'text', false],
                'responsible' => ['जिम्मेवार व्यक्ति', 'Responsible person', 'text', false],
                'body' => ['विवरण / प्रयोजन', 'Description / purpose', 'textarea', false],
            ],
            'statuses' => ['active' => ['काम बाँकी', 'Pending'], 'registered' => ['दर्ता भएको', 'Registered'], 'resolved' => ['काम सम्पन्न', 'Completed']],
        ],
        'agreements' => [
            'ne' => 'सम्झौता / कागजात', 'en' => 'Documents & agreements',
            'hint' => ['सम्झौता, करार र महत्त्वपूर्ण कागजातको अभिलेख, अवधि र रकमसहित।', 'Agreements, contracts and important documents, with their term and amount.'],
            'number' => null,
            'fields' => [
                'title' => ['सम्झौता / कागजातको नाम', 'Agreement / document name', 'text', true],
                'reference' => ['सम्झौता नं.', 'Agreement no.', 'text', false],
                'date' => ['मिति', 'Date', 'date', true],
                'party' => ['पहिलो पक्ष', 'First party', 'text', false],
                'second_party' => ['दोस्रो पक्ष', 'Second party', 'text', false],
                'start_date' => ['सुरु मिति', 'Start date', 'date', false],
                'end_date' => ['अन्तिम मिति', 'End date', 'date', false],
                'amount' => ['रकम (रु.)', 'Amount (Rs.)', 'money', false],
                'body' => ['सर्त / विवरण', 'Terms / description', 'textarea', false],
            ],
            'statuses' => ['active' => ['दर्ता भएको', 'Registered'], 'approved' => ['समीक्षा भएको', 'Reviewed'], 'resolved' => ['सम्पन्न / बन्द', 'Completed / closed']],
        ],
        'plans' => [
            'ne' => 'कार्ययोजना', 'en' => 'Work plan',
            'hint' => ['गर्नुपर्ने काम, जिम्मेवारी, अवधि, बजेट र प्रगति।', 'Work to do: who is responsible, when, the budget and progress.'],
            'number' => null,
            'fields' => [
                'title' => ['काम / क्रियाकलाप', 'Task / activity', 'text', true],
                'budget_program' => ['सम्बन्धित बजेट / कार्यक्रम — भए मात्र', 'Related budget / program — optional', 'program', false],
                'responsible' => ['जिम्मेवार व्यक्ति / पद', 'Responsible person / post', 'text', false],
                'start_date' => ['सुरु मिति', 'Start date', 'date', true],
                'end_date' => ['सम्पन्न गर्नुपर्ने मिति', 'Due date', 'date', false],
                'amount' => ['बजेट (रु.)', 'Budget (Rs.)', 'money', false],
                'progress' => ['प्रगति (%)', 'Progress (%)', 'percent', false],
                'body' => ['विवरण', 'Description', 'textarea', false],
            ],
            'statuses' => ['draft' => ['तयारीमा', 'Draft'], 'assigned' => ['जिम्मेवारी तोकिएको', 'Assigned'], 'in-progress' => ['काम भइरहेको', 'In progress'], 'completed' => ['काम सम्पन्न', 'Completed']],
        ],
        'writing' => [
            'ne' => 'कागजात लेखन / प्रिन्ट', 'en' => 'Document writing / print',
            'hint' => ['लेटरहेडमा पत्र वा कागजात लेख्ने, सुरक्षित गर्ने र प्रिन्ट गर्ने।', 'Write letters and documents on the letterhead, keep them and print them.'],
            'number' => ['पत्र संख्या', 'Letter no.'],
            'fields' => [
                'date' => ['मिति', 'Date', 'date', true],
                'title' => ['विषय', 'Subject', 'text', true],
                'party' => ['श्री (प्राप्त गर्ने)', 'To', 'text', false],
                'reference' => ['चलानी नं.', 'Dispatch no.', 'text', false],
                'body' => ['पत्रको व्यहोरा', 'Letter text', 'textarea', true],
                'responsible' => ['हस्ताक्षर गर्ने', 'Signed by', 'text', false],
                'signatory_post' => ['पद', 'Post', 'text', false],
            ],
            'statuses' => ['draft' => ['मस्यौदा', 'Draft'], 'issued' => ['जारी भएको', 'Issued']],
        ],
    ];

    protected $fillable = [
        'module', 'number', 'sequence', 'kind', 'date', 'title', 'party', 'second_party', 'reference', 'responsible',
        'start_date', 'end_date', 'amount', 'progress', 'status', 'body', 'data', 'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'start_date' => 'date',
        'end_date' => 'date',
        'amount' => 'float',
        'progress' => 'integer',
        'data' => 'array',
    ];

    public function scopeOfModule($query, $module)
    {
        return $query->where('module', $module);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The next number in this register for the BS fiscal year (from 1
     * Shrawan) of $date: letters count incoming and outgoing apart.
     *
     * @return array{0: int, 1: string} [sequence, number]
     */
    public static function nextNumber($module, $kind, $date)
    {
        [$year, $month] = Bs::parts($date);
        $fy = $month >= 4 ? $year : $year - 1;
        $start = Bs::toAd($fy, 4, 1);
        $end = Bs::toAd($fy + 1, 4, 1)->subDay();

        $sequence = (int) static::withTrashed()->ofModule($module)
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->max('sequence') + 1;

        $label = $fy.'/'.substr((string) ($fy + 1), -2);

        return [$sequence, $label.'-'.$sequence];
    }

    public function auditLabel()
    {
        return trim(($this->number ? $this->number.' ' : '').$this->title);
    }
}
