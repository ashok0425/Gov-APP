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
    /**
     * सम्झौता तयार गर्ने, as in the reference: an agreement written here (not
     * uploaded) — both parties, the terms, payment terms and witnesses, kept
     * with the record's data and printed as the agreement itself.
     * [ne, en, textarea?, required?]
     */
    public const AGREEMENT_COMPOSE = [
        'first_party_name' => ['प्रथम पक्षको नाम', 'First party name', false, true],
        'first_party_address' => ['प्रथम पक्षको ठेगाना', 'First party address', true, false],
        'first_party_representative' => ['प्रथम पक्षको प्रतिनिधि', 'First party representative', false, false],
        'first_party_position' => ['प्रथम पक्षको प्रतिनिधिको पद', 'First party representative position', false, false],
        'second_party_name' => ['द्वितीय पक्षको नाम', 'Second party name', false, true],
        'second_party_address' => ['द्वितीय पक्षको ठेगाना', 'Second party address', true, false],
        'second_party_representative' => ['द्वितीय पक्षको प्रतिनिधि', 'Second party representative', false, false],
        'second_party_position' => ['द्वितीय पक्षको प्रतिनिधिको पद', 'Second party representative position', false, false],
        'terms' => ['सर्तहरू — प्रत्येक सर्त नयाँ लाइनमा', 'Terms — one term per line', true, true],
        'payment_terms' => ['भुक्तानीका सर्त — भएमा', 'Payment terms — optional', true, false],
        'witness_one' => ['प्रथम पक्षको साक्षी / रोहबर — आवश्यक भएमा', 'First party witness — optional', false, false],
        'witness_two' => ['द्वितीय पक्षको साक्षी / रोहबर — आवश्यक भएमा', 'Second party witness — optional', false, false],
    ];

    /** Whether an agreement was written here (सम्झौता तयार गर्ने) rather than uploaded. */
    public function isComposed(): bool
    {
        return $this->module === 'agreements' && ($this->data['document_mode'] ?? 'upload') === 'compose';
    }

    public const MODULES = [
        'letters' => [
            'ne' => 'पत्र दर्ता / चलानी', 'en' => 'Letters register',
            'hint' => ['आएका र पठाएका पत्र, सन्दर्भ र सम्बन्धित कागजात।', 'Incoming/outgoing letters, references and linked documents.'],
            'kinds' => ['incoming' => ['दर्ता — आएको पत्र', 'Incoming'], 'outgoing' => ['चलानी — पठाएको पत्र', 'Outgoing']],
            'number' => ['दर्ता / चलानी नं.', 'Register / dispatch no.'],
            'fields' => [
                'title' => ['नाम / विषय', 'Name / subject', 'text', true],
                'date' => ['मिति', 'Date', 'date', true],
                'kind' => ['प्रकार', 'Type', 'kind', true],
                'party' => ['पठाउने / प्राप्त गर्ने पक्ष', 'Sender / recipient', 'text', true],
                'reference' => ['सन्दर्भ / पत्र नम्बर', 'Reference / letter number', 'text', false],
                'responsible' => ['जिम्मेवार व्यक्ति', 'Responsible person', 'text', false],
                'body' => ['विवरण / प्रयोजन', 'Description / purpose', 'textarea', false],
            ],
            'placeholders' => [
                'title' => ['पत्रको विषय लेख्नुहोस्। जस्तै: अनुदान मागसम्बन्धी पत्र।', 'Write the subject. E.g. Letter requesting a grant.'],
                'kind' => ['दर्ता गर्न लागेको अभिलेखको प्रकार छान्नुहोस्।', 'Choose the type of record being registered.'],
                'party' => ['पत्र पठाउने वा प्राप्त गर्ने व्यक्ति/संस्थाको नाम लेख्नुहोस्।', 'Name of the person/organization sending or receiving the letter.'],
                'reference' => ['सम्बन्धित पत्र, बिल, निर्णय वा सम्झौताको नम्बर भए राख्नुहोस्।', 'Number of a related letter, bill, decision or agreement, if any.'],
                'responsible' => ['यो काम पूरा गर्ने जिम्मा पाएको व्यक्ति वा पद लेख्नुहोस्।', 'The person or post responsible for completing this.'],
                'body' => ['यो दर्ता वा कारोबार केका लागि हो, छोटकरीमा लेख्नुहोस्।', 'Briefly, what this record is for.'],
            ],
            'statuses' => ['active' => ['काम बाँकी', 'Pending'], 'registered' => ['दर्ता भएको', 'Registered'], 'resolved' => ['काम सम्पन्न', 'Completed'], 'cancelled' => ['रद्द', 'Cancelled']],
            // Actions on a saved letter: [ne, en, status it moves to, reason required].
            'actions' => [
                'resolve' => ['पत्रको काम सम्पन्न', 'Mark correspondence completed', 'resolved', true],
                'update' => ['दर्ता विवरण सच्याउने', 'Edit registered details', null, false],
                'cancel' => ['गलत चढेको हिसाब रद्द गर्ने', 'Cancel an incorrect posting', 'cancelled', true],
            ],
            'closed' => ['resolved', 'cancelled'],
        ],
        'agreements' => [
            'ne' => 'सम्झौता / कागजात', 'en' => 'Agreements & documents',
            'hint' => ['सहीछाप भएका सम्झौता / कागजात अपलोड गरी अभिलेख राख्नुहोस्।', 'Upload and archive signed agreements / documents.'],
            'number' => null,
            // An agreement is its signed copy: it is not saved without one.
            'files_required' => true,
            'fields' => [
                'title' => ['सम्झौताको शीर्षक', 'Agreement title', 'text', true],
                'date' => ['मिति', 'Date', 'date', true],
                'party' => ['व्यक्ति / संस्था', 'Person / organization', 'party', false],
                'start_date' => ['सुरु मिति', 'Start date', 'date', false],
                'end_date' => ['अन्तिम मिति', 'End date', 'date', false],
                'amount' => ['रकम (रु.)', 'Amount (Rs.)', 'money', false],
                'budget_program' => ['सम्बन्धित बजेट / कार्यक्रम — भए मात्र', 'Related budget / program — optional', 'program', false],
                'reference' => ['सम्झौता नम्बर — भएमा', 'Agreement number — if any', 'text', false],
                'body' => ['विवरण / प्रयोजन', 'Description / purpose', 'textarea', false],
            ],
            'placeholders' => [],
            'statuses' => ['active' => ['दर्ता भएको', 'Registered'], 'approved' => ['समीक्षा भएको', 'Reviewed'], 'resolved' => ['सम्पन्न / बन्द', 'Completed / closed']],
            'actions' => [
                'update' => ['विवरण / कागजात सम्पादन', 'Edit details / documents', null, true],
                'review' => ['सम्झौता अभिलेख समीक्षा', 'Review the agreement record', 'approved', true],
                'close' => ['सम्झौता सम्पन्न / बन्द', 'Agreement completed / closed', 'resolved', true],
            ],
            'closed' => ['resolved'],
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
        // कागजात लेखन / प्रिन्ट: every part optional — only what is written prints, an empty part is left out.
        // The record's date is the day it was written; the date printed is the free text "मिति".
        'writing' => [
            'ne' => 'कागजात लेखन / प्रिन्ट', 'en' => 'Document Writing / Print',
            'hint' => ['लेखेको पाठ मात्र प्रिन्ट हुन्छ। खाली छोडेको भाग देखिँदैन।', 'Only entered text is printed. Empty sections are omitted.'],
            // The letter number is typed (पत्र संख्या); records written before keep the number they were given.
            'number' => null,
            'fields' => [
                'show_letterhead' => ['लेटरहेड राख्ने', 'Use letterhead', 'bool', false],
                'letter_number' => ['पत्र संख्या', 'Letter number', 'text', false],
                'reference' => ['चलानी नम्बर', 'Dispatch number', 'text', false],
                'date_text' => ['मिति', 'Date', 'text', false],
                'party' => ['प्राप्त गर्ने पदाधिकारी', 'Recipient designation', 'text', false],
                'recipient_office' => ['कार्यालय / संस्था', 'Office / organization', 'text', false],
                'recipient_address' => ['ठेगाना', 'Address', 'textarea', false],
                'subject' => ['विषय', 'Subject', 'text', false],
                'salutation' => ['सम्बोधन', 'Salutation', 'text', false],
                'body' => ['व्यहोरा', 'Body', 'textarea', false],
                'responsible' => ['हस्ताक्षरकर्ताको नाम', 'Signatory name', 'textarea', false],
                'signatory_post' => ['हस्ताक्षरकर्ताको पद', 'Signatory position', 'text', false],
                'enclosures' => ['संलग्न कागजात', 'Enclosures', 'textarea', false],
                'copies' => ['बोधार्थ', 'Copies', 'textarea', false],
            ],
            'placeholders' => [
                'letter_number' => ['पत्र संख्या: २०८३/८४', 'Letter No.: 2083/84'],
                'reference' => ['चलानी नं.: ०१', 'Dispatch No.: 01'],
                'date_text' => ['मिति: २०८३/०८/०६', 'Date: 2026-11-22'],
                'party' => ['श्री कार्यालय प्रमुखज्यू,', 'To the Office Chief,'],
                'recipient_office' => ['नगरपालिकाको कार्यालय', 'Municipality Office'],
                'recipient_address' => ['बारबर्दिया, बर्दिया', 'Barbardiya, Bardiya'],
                'subject' => ['विषय: आवश्यक सहयोग सम्बन्धमा।', 'Subject: Request for assistance.'],
                'salutation' => ['महोदय,', 'Dear Sir/Madam,'],
                'body' => ['यहाँ पत्र, निवेदन, सूचना वा सम्झौताको व्यहोरा लेख्नुहोस्।', 'Write your letter, application, notice or agreement here.'],
                'responsible' => ['नाम: रामबहादुर थापा', 'Name: Ram Bahadur Thapa'],
                'signatory_post' => ['पद: अध्यक्ष', 'Position: Chairperson'],
                'enclosures' => ["संलग्न कागजातहरू:\n१. निर्णयको प्रतिलिपि\n२. आवश्यक प्रमाण", "Enclosures:\n1. Decision copy\n2. Supporting evidence"],
                'copies' => ["बोधार्थ:\nश्री सम्बन्धित कार्यालय।", "Copies to:\nThe relevant office."],
            ],
            // No status workflow (the archive filters "सबै अवस्था" only); older records keep theirs.
            'statuses' => ['saved' => ['सुरक्षित', 'Saved'], 'draft' => ['मस्यौदा', 'Draft'], 'issued' => ['जारी भएको', 'Issued']],
            // Opening a saved document to edit it, with an optional note kept in its history.
            'actions' => [
                'update' => ['खोल्नुहोस् / सम्पादन', 'Open / Edit', null, false],
            ],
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
