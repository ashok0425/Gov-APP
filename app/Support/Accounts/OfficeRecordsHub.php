<?php

namespace App\Support\Accounts;

use App\Models\Advance;
use App\Models\Budget;
use App\Models\Minute;
use App\Models\Office;
use App\Models\OfficeDraft;
use App\Models\OfficeRecord;
use App\Models\Party;
use Illuminate\Support\Facades\Auth;

/**
 * कार्यालय अभिलेख (Office Records) of the Nepal Connect reference: one page
 * with three tabs — बैठक / निर्णय पुस्तिका (minutes), पत्र दर्ता / चलानी
 * (letters) and सम्झौता / कागजात (agreements). Each tab keeps its own URL
 * (accounts/minutes, accounts/letters, accounts/agreements); this gathers
 * what the page shows for the tab that is open: the figures, the form's
 * actions, the user's drafts and the records.
 */
class OfficeRecordsHub
{
    public const TABS = [
        'minutes' => ['बैठक / निर्णय पुस्तिका', 'Meetings & Minutes'],
        'letters' => ['पत्र दर्ता / चलानी', 'Letters'],
        'agreements' => ['सम्झौता / कागजात', 'Documents'],
    ];

    /** The meeting book, described the way OfficeRecord::MODULES describes the other two. */
    public const MINUTES = [
        'ne' => 'बैठक / निर्णय पुस्तिका', 'en' => 'Meetings & Minutes',
        'hint' => ['बैठकको नाम/मिति, प्रारम्भिक विवरण, उपस्थिति र प्रस्ताव/निर्णय लेख्नुहोस्। उपस्थितिपाना प्रिन्ट गरी हस्ताक्षर गराउनुहोस् र हस्ताक्षरयुक्त फोटो/PDF जोड्नुहोस्।', 'Write the meeting name/date, opening statement, attendance and proposals/decisions. Print the attendance sheet, have it signed and attach the signed image/PDF.'],
        'statuses' => ['draft' => ['तयारीमा', 'In preparation'], 'recorded' => ['दर्ता भएको', 'Registered'], 'approved' => ['स्वीकृत', 'Approved']],
        'actions' => [
            'attach' => ['हस्ताक्षरयुक्त फोटो / PDF जोड्ने', 'Attach signed image / PDF', 'recorded', false],
            'approve' => ['बैठक निर्णय स्वीकृत गर्ने', 'Approve meeting minutes', 'approved', false],
            'update' => ['बैठक विवरण सच्याउने', 'Edit meeting details', null, false],
        ],
        'closed' => ['approved'],
    ];

    /** What each tab's search box looks through. */
    public const SEARCH = [
        'minutes' => ['बैठकको नाम / कोड / प्रस्ताव / निर्णय', 'Meeting name / code / proposal / decision'],
        'letters' => ['विषय / दर्ता वा चलानी नं. / कार्यालय / सन्दर्भ', 'Subject / register or dispatch no. / office / reference'],
        'agreements' => ['सम्झौताको नाम / नम्बर / पक्ष / सन्दर्भ', 'Agreement name / number / party / reference'],
    ];

    /** The tabs this user may open in this office, with where each lives. */
    public static function tabs()
    {
        $user = Auth::user();

        return collect(self::TABS)
            ->filter(fn ($label, $key) => Office::uses($key) && $user->can("{$key}:view"))
            ->map(fn ($label, $key) => ['key' => $key, 'ne' => $label[0], 'en' => $label[1], 'url' => route("accounts.{$key}.index")])
            ->values()->all();
    }

    /** The first tab this user may open, for the menu; null when none. */
    public static function firstUrl()
    {
        return self::tabs()[0]['url'] ?? null;
    }

    public static function view($tab)
    {
        $user = Auth::user();
        $config = $tab === 'minutes' ? self::MINUTES : OfficeRecord::MODULES[$tab];
        $records = $tab === 'minutes' ? self::minutes() : self::records($tab);

        return view('accounts.office-records.hub', [
            'tab' => $tab,
            'tabs' => self::tabs(),
            'config' => $config,
            'records' => $records,
            'metrics' => self::metrics($tab, $records),
            'drafts' => OfficeDraft::listFor($tab),
            'search' => self::SEARCH[$tab],
            'options' => [
                // Letters and agreements can point to the decision or the agreement behind them.
                'minutes' => $tab !== 'minutes' && Office::uses('minutes')
                    ? Minute::options()->map(fn ($m) => ['id' => $m->id, 'label' => trim($m->number.' · '.$m->title.' · '.($m->date ? bs_date($m->date) : '')), 'print' => route('accounts.minutes.print', $m)])->values() : [],
                'agreements' => $tab !== 'minutes' && Office::uses('agreements')
                    ? OfficeRecord::ofModule('agreements')->latest('date')->limit(500)->get()
                        ->map(fn ($r) => ['id' => $r->id, 'label' => trim(($r->reference ? $r->reference.' · ' : '').$r->title.' · '.($r->date ? bs_date($r->date) : '')), 'print' => route('accounts.office-records.print', $r)])->values() : [],
                'parties' => $tab === 'agreements' ? Party::orderBy('name')->limit(1000)->pluck('name')->unique()->values() : [],
                'programs' => $tab === 'agreements' && Office::uses('budgets') ? (object) Budget::programOptions() : (object) [],
            ],
            'urls' => [
                'store' => $tab === 'minutes' ? route('accounts.minutes.store') : route('accounts.office-records.store', $tab),
                'draft' => route('accounts.office-drafts.store'),
            ],
            'can' => [
                'create' => $user->can("{$tab}:create"),
                'edit' => $user->can("{$tab}:edit"),
                'delete' => $user->can("{$tab}:delete"),
            ],
            'saved' => session('saved'),
            // A written agreement's live preview puts it on the office's letterhead.
            'letterhead' => $tab === 'agreements' ? \App\Http\Controllers\Accounts\OfficeRecordController::letterhead() : null,
        ]);
    }

    /** The meetings, newest first, each with what can still be done to it. */
    protected static function minutes()
    {
        return Minute::with('approver:id,name')->orderByDesc('date')->orderByDesc('id')->get()->map(function ($m) {
            $status = $m->status ?: 'recorded';
            $actions = match ($status) {
                'draft' => ['attach', 'update'],
                'recorded' => ['attach', 'approve', 'update'],
                default => [],
            };

            return [
                'id' => $m->id, 'number' => $m->number, 'title' => $m->title, 'subtitle' => '',
                'date' => $m->date?->toDateString(), 'bs' => $m->date ? bs_date($m->date) : '',
                'status' => $status, 'actions' => $actions, 'signed' => (bool) $m->signed,
                'search' => implode(' ', array_filter([$m->number, $m->title, $m->opening, $m->summary,
                    ...collect($m->agenda ?? [])->flatMap(fn ($a) => [$a['proposal'] ?? '', $a['decision'] ?? ''])->all(),
                    ...collect($m->attendees ?? [])->pluck('name')->all()])),
                'fill' => [
                    'title' => $m->title, 'date' => $m->date?->toDateString(), 'opening' => $m->opening ?? $m->summary,
                    'attendees' => $m->attendees ?? [], 'agenda' => $m->agenda ?? [],
                ],
                'events' => $m->approved_at ? [['action' => 'approve', 'date' => $m->approved_at->toDateString(), 'by' => $m->approver?->name, 'reason' => '']] : [],
                'files' => self::files($m->files ?? []),
                'print' => route('accounts.minutes.print', $m),
                'urls' => [
                    'update' => route('accounts.minutes.update', $m), 'attach' => route('accounts.minutes.evidence', $m),
                    'approve' => route('accounts.minutes.approve', $m), 'destroy' => route('accounts.minutes.destroy', $m),
                ],
                'deletable' => $status !== 'approved',
            ];
        })->values();
    }

    /** The letters or agreements, newest first, each with what can still be done to it. */
    protected static function records($module)
    {
        $config = OfficeRecord::MODULES[$module];
        $programs = $module === 'agreements' && Office::uses('budgets') ? Budget::programOptions() : [];

        return OfficeRecord::ofModule($module)->latest('date')->latest('id')->limit(1000)->get()->map(function ($r) use ($config, $module, $programs) {
            $closed = in_array($r->status, $config['closed'], true);
            $actions = $closed ? [] : collect($config['actions'])->keys()
                ->reject(fn ($a) => $config['actions'][$a][2] === $r->status)->values()->all();
            $fill = collect($config['fields'])->keys()->mapWithKeys(fn ($f) => [$f => match ($f) {
                'date', 'start_date', 'end_date' => $r->{$f}?->toDateString(),
                'budget_program' => $r->data['budget_program'] ?? null,
                default => $r->{$f},
            }])->all();
            $fill += ['minute_id' => $r->data['minute_id'] ?? null, 'agreement_id' => $r->data['agreement_id'] ?? null, 'ref_note' => $r->data['ref_note'] ?? null];
            if ($module === 'agreements') {
                // Written here (सम्झौता तयार गर्ने) or uploaded; a written one brings back its parties and terms.
                $fill['document_mode'] = $r->isComposed() ? 'compose' : 'upload';
                $fill['show_letterhead'] = (bool) ($r->data['show_letterhead'] ?? false);
                foreach (array_keys(OfficeRecord::AGREEMENT_COMPOSE) as $key) {
                    $fill[$key] = $r->data[$key] ?? '';
                }
            }

            return [
                'id' => $r->id, 'number' => $r->number ?: ($r->reference ?: ''), 'title' => $r->title,
                'subtitle' => implode(' · ', array_filter([
                    $r->kind ? ($config['kinds'][$r->kind][0] ?? $r->kind) : null, $r->party,
                    $r->amount ? 'रु. '.number_format($r->amount, 2) : null,
                    $r->end_date ? 'म्याद: '.bs_date($r->end_date) : null,
                    isset($r->data['budget_program'], $programs[$r->data['budget_program']]) ? $programs[$r->data['budget_program']] : null,
                ])),
                'subtitle_en' => implode(' · ', array_filter([
                    $r->kind ? ($config['kinds'][$r->kind][1] ?? $r->kind) : null, $r->party,
                    $r->amount ? 'Rs. '.number_format($r->amount, 2) : null,
                    $r->end_date ? 'Due: '.bs_date($r->end_date) : null,
                    isset($r->data['budget_program'], $programs[$r->data['budget_program']]) ? $programs[$r->data['budget_program']] : null,
                ])),
                'date' => $r->date?->toDateString(), 'bs' => $r->date ? bs_date($r->date) : '',
                'status' => $r->status, 'actions' => $actions, 'kind' => $r->kind,
                'search' => implode(' ', array_filter([$r->number, $r->title, $r->party, $r->second_party, $r->reference, $r->responsible, $r->body, $r->data['terms'] ?? null])),
                'composed' => $r->isComposed(),
                'fill' => $fill,
                'events' => array_values($r->data['events'] ?? []),
                'files' => self::files($r->data['files'] ?? []),
                'print' => route('accounts.office-records.print', $r),
                'urls' => [
                    'update' => route('accounts.office-records.update', $r),
                    'destroy' => route('accounts.office-records.destroy', $r),
                ] + collect($config['actions'])->keys()->reject(fn ($a) => $a === 'update')
                    ->mapWithKeys(fn ($a) => [$a => route('accounts.office-records.act', [$r, $a])])->all(),
                'deletable' => true,
            ];
        })->values();
    }

    /** The three figures over the tab: [ne, en, value, money?]. */
    protected static function metrics($tab, $records)
    {
        $closed = $tab === 'minutes' ? self::MINUTES['closed'] : OfficeRecord::MODULES[$tab]['closed'];

        if ($tab === 'agreements') {
            return [
                ['जम्मा सम्झौता', 'Total agreements', $records->count(), false],
                ['तयार गरिएको', 'Prepared', $records->where('composed', true)->count(), false],
                ['अपलोड / अभिलेख', 'Uploaded / on record', $records->where('composed', false)->count(), false],
            ];
        }

        return [
            ['जम्मा अभिलेख', 'Total records', $records->count(), false],
            ['सक्रिय / खुला', 'Active / open', $records->reject(fn ($r) => in_array($r['status'], $closed, true))->count(), false],
            ['सम्बन्धित बक्यौता', 'Related outstanding', self::outstanding($tab, $records), true],
        ];
    }

    /** Advances and deposits still unsettled that point to these meetings, or to what these letters point to. */
    protected static function outstanding($tab, $records)
    {
        $query = Advance::with('settlements')->whereNull('settled_on');
        if ($tab === 'minutes') {
            $query->whereIn('minute_id', $records->pluck('id'));
        } else {
            $minutes = $records->pluck('fill.minute_id')->filter()->unique();
            $agreements = $records->pluck('fill.agreement_id')->filter()->unique();
            if ($minutes->isEmpty() && $agreements->isEmpty()) {
                return 0.0;
            }
            $query->where(fn ($q) => $q->whereIn('minute_id', $minutes)->orWhereIn('agreement_id', $agreements));
        }

        return round($query->get()->sum(fn ($a) => $a->unsettled()), 2);
    }

    protected static function files(array $files)
    {
        return collect($files)->map(fn ($f) => ['name' => $f['name'], 'path' => $f['path'], 'url' => asset('storage/'.$f['path'])])->values()->all();
    }
}
