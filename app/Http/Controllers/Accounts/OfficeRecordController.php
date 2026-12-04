<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\OfficeDraft;
use App\Models\OfficeRecord;
use App\Support\Accounts\Approvals;
use App\Support\Accounts\OfficeRecordsHub;
use App\Support\Accounts\ReplaysApprovals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * The office registers of the Nepal Connect design that had no screen:
 * letters in and out, documents and agreements, the work plan, and document
 * writing. One page each in the design (figures, the new-record form, the
 * records with search, filters and CSV), one controller for all four: the
 * register's fields and statuses come from OfficeRecord::MODULES.
 */
class OfficeRecordController extends Controller implements ReplaysApprovals
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = $this->module($request);
            $this->needs($this->permissionGroup);

            return $next($request);
        });
    }

    /** The register: the route's {module}, or the record's own. */
    protected function module(Request $request)
    {
        $record = $request->route('record');
        $module = $record instanceof OfficeRecord ? $record->module : $request->route('module');
        abort_unless(array_key_exists((string) $module, OfficeRecord::MODULES), 404);

        return $module;
    }

    public function page(Request $request, $module)
    {
        $this->allow('view');
        // Letters and agreements are tabs of कार्यालय अभिलेख (Office Records), beside the meetings.
        if (in_array($module, ['letters', 'agreements'], true)) {
            return OfficeRecordsHub::view($module);
        }
        if ($module === 'writing') {
            return $this->writingPage();
        }
        $config = OfficeRecord::MODULES[$module];
        $records = OfficeRecord::ofModule($module)->latest('date')->latest('id')->limit(1000)->get();
        $user = Auth::user();

        return view('accounts.office-records.index', [
            'module' => $module,
            'config' => $config,
            'records' => $records->map(fn ($r) => $this->recordData($r))->values(),
            'programs' => $this->programs(),
            'budgetsUrl' => $module === 'plans' && Office::uses('budgets') && $user->can('budgets:view') ? route('accounts.budgets.index') : null,
            'can' => [
                'create' => $user->can("{$module}:create"),
                'edit' => $user->can("{$module}:edit"),
                'delete' => $user->can("{$module}:delete"),
            ],
        ]);
    }

    public function store(Request $request, $module)
    {
        $this->allow('create');
        $data = $this->validated($request, $module);
        // An agreement written here is the document itself; only an uploaded one needs its copy.
        $composed = $module === 'agreements' && $request->input('document_mode') === 'compose';
        if (! empty(OfficeRecord::MODULES[$module]['files_required']) && ! $composed && ! $request->hasFile('files')) {
            return back()->withInput()->withErrors(['files' => __('भइसकेको सम्झौताको प्रति अपलोड गर्नुहोस्। / Upload the existing agreement.')]);
        }

        $record = DB::transaction(function () use ($module, $data, $request, $composed) {
            $config = OfficeRecord::MODULES[$module];
            $record = new OfficeRecord($data + ['module' => $module, 'created_by' => Auth::id()]);
            $record->status = array_key_first($config['statuses']);
            if ($config['number']) {
                [$record->sequence, $record->number] = OfficeRecord::nextNumber($module, $record->kind, $record->date ?? today());
            }
            $record->data = $this->files($request, $data['data'] ?? [], [], isset($config['actions']) ? 10 : 4);
            if ($module === 'writing' || $composed) {
                // The letterhead as it was when the document was written (the reference's headerSnapshot).
                $record->data = $record->data + ['header' => self::letterhead(false)];
            }
            $record->save();
            $this->dropDraft($request, $module);

            return $record;
        });

        return $this->back($module, __(':name saved', ['name' => $record->number ? $record->number.' '.$record->title : $record->title]), $request->input('after') === 'new', $record);
    }

    public function update(Request $request, OfficeRecord $record)
    {
        $this->allow('edit');
        $config = OfficeRecord::MODULES[$record->module];
        if (in_array($record->status, $config['closed'] ?? [], true)) {
            return $this->back($record->module, __('A completed or cancelled record cannot be changed.'), false, null, 'warning');
        }
        // The Office Records tabs ask why a saved record is being changed, and keep the answer.
        $data = $this->validated($request, $record->module, isset($config['actions']['update'])
            ? ['reason' => [$config['actions']['update'][3] ? 'required' : 'nullable', 'string', 'max:2000']] : []);
        $reason = $request->input('reason');
        $data['data'] = $this->files($request, array_merge($record->data ?? [], $data['data'] ?? []), $request->input('remove_files', []), isset($config['actions']) ? 10 : 4);
        if (isset($config['actions']['update'])) {
            $data['data']['events'] = $this->event($record, 'update', today()->toDateString(), $reason);
        }
        $record->update($data);
        $this->dropDraft($request, $record->module);

        return $this->back($record->module, __(':name saved', ['name' => $record->title]), false, $record);
    }

    /**
     * An action on a saved letter or agreement (completed, cancelled,
     * reviewed, closed): its date, the reason, any evidence, and the record
     * moved to the status the action leads to. As in the reference, it waits
     * for review (स्वीकृति अनुरोध) unless the user may approve the register.
     */
    public function act(Request $request, OfficeRecord $record, $action)
    {
        $this->allow('edit');
        $config = OfficeRecord::MODULES[$record->module];
        abort_unless(isset($config['actions'][$action]) && $action !== 'update', 404);
        [$ne, $en, , $reasonRequired] = $config['actions'][$action];
        if (in_array($record->status, $config['closed'] ?? [], true)) {
            return $this->back($record->module, __('A completed or cancelled record cannot be changed.'), false, null, 'warning');
        }
        $valid = $request->validate([
            'date' => 'required|date',
            'reason' => [$reasonRequired ? 'required' : 'nullable', 'string', 'max:2000'],
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf',
        ]);
        // The evidence is kept now and joined to the record when the action runs.
        $stored = collect($request->file('files', []))->map(fn ($file) => ['name' => $file->getClientOriginalName(), 'path' => $file->store('uploads/office-records', 'public')])->values()->all();
        $done = Approvals::submit($record->module, $action, $record, ['date' => $valid['date'], 'reason' => $valid['reason'] ?? null, 'stored' => $stored], $this,
            label: [$ne, $en], reason: $valid['reason'] ?? null);

        return $done['done']
            ? $this->back($record->module, __(':name saved', ['name' => $record->title]), false, $record)
            : $this->back($record->module, Approvals::flash($done, '')['message'], false, null, 'info');
    }

    /** Moves a record along its statuses (pending → completed...), reviewed as any other action. */
    public function status(Request $request, OfficeRecord $record)
    {
        $this->allow('edit');
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(OfficeRecord::MODULES[$record->module]['statuses']))]]);
        $done = Approvals::submit($record->module, 'status', $record, $data, $this, label: ['अवस्था बदल्ने', 'Change status']);

        return $done['done']
            ? $this->back($record->module, __(':name saved', ['name' => $record->title]))
            : $this->back($record->module, Approvals::flash($done, '')['message'], false, null, 'info');
    }

    /** Runs an action now, or when its approval request is approved. */
    public function replayApproval(string $action, Model $record, array $payload)
    {
        abort_unless($record instanceof OfficeRecord, 404);
        $config = OfficeRecord::MODULES[$record->module];
        if (in_array($record->status, $config['closed'] ?? [], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['approval' => __('A completed or cancelled record cannot be changed.')]);
        }
        if ($action === 'status') {
            return $record->update(['status' => $payload['status']]);
        }
        abort_unless(isset($config['actions'][$action]) && $action !== 'update', 404);
        $data = $record->data ?? [];
        foreach ($payload['stored'] ?? [] as $file) {
            $data['files'][] = $file;
        }
        $data['events'] = $this->event($record, $action, $payload['date'], $payload['reason'] ?? null);

        return $record->update(['status' => $config['actions'][$action][2], 'data' => $data]);
    }

    public function destroy(OfficeRecord $record)
    {
        $this->allow('delete');
        foreach ($record->data['files'] ?? [] as $file) {
            Storage::disk('public')->delete($file['path']);
        }
        $record->delete();

        return $this->back($record->module, __(':name deleted', ['name' => $record->title]));
    }

    /** A record printed: on the office's letterhead for written letters, as a plain sheet otherwise. */
    public function print(OfficeRecord $record)
    {
        $this->allow('view');

        return view('accounts.office-records.print', [
            'record' => $record,
            'config' => OfficeRecord::MODULES[$record->module],
            'settings' => InvoiceSetting::current(),
            'letterhead' => $record->module === 'writing' || $record->isComposed() ? array_merge(self::letterhead(), $record->data['header'] ?? []) : null,
            'doc' => $record->module === 'writing' ? self::document($record) : null,
        ]);
    }

    /**
     * The office's letterhead for document writing: name, address and
     * contacts and the logo (business details), the designed header image
     * and the footer the super admin set on the client form.
     */
    public static function letterhead($images = true)
    {
        $settings = InvoiceSetting::current();
        $office = Office::find(Office::currentId());
        $head = [
            'organization' => $settings->business_name ?: $office?->name, 'address' => $settings->address ?: $office?->address,
            'phone' => $settings->phone ?: $office?->phone, 'email' => $settings->email ?: $office?->email, 'footer' => $office?->letterhead_footer,
        ];

        return $images ? $head + [
            'logo' => $settings->logo ? getImage($settings->logo) : null,
            'headerImage' => $office?->letterhead_image ? asset('storage/'.$office->letterhead_image) : null,
        ] : $head;
    }

    /**
     * A written document's parts. One written before the parts existed
     * reads its number as the letter number, its date as the date line,
     * "To" as the recipient and its title as the subject.
     */
    public static function document(OfficeRecord $r)
    {
        $d = $r->data ?? [];
        $legacy = ! array_key_exists('show_letterhead', $d);
        $ne = str_starts_with(app()->getLocale(), 'ne');

        return [
            'show_letterhead' => $legacy ? true : (bool) $d['show_letterhead'],
            'letter_number' => $legacy ? ($r->number ? ($ne ? 'पत्र संख्या: ' : 'Letter No.: ').$r->number : '') : ($d['letter_number'] ?? ''),
            'reference' => $legacy && $r->reference ? ($ne ? 'चलानी नं.: ' : 'Dispatch No.: ').$r->reference : (string) $r->reference,
            'date_text' => $legacy ? ($r->date ? ($ne ? 'मिति: ' : 'Date: ').bs_date($r->date) : '') : ($d['date_text'] ?? ''),
            'party' => $legacy && $r->party ? ($ne ? 'श्री ' : 'To ').$r->party : (string) $r->party,
            'recipient_office' => $d['recipient_office'] ?? '', 'recipient_address' => $d['recipient_address'] ?? '',
            'subject' => $legacy ? ($r->title ? ($ne ? 'विषय: ' : 'Subject: ').$r->title : '') : ($d['subject'] ?? ''),
            'salutation' => $d['salutation'] ?? '', 'body' => (string) $r->body, 'responsible' => (string) $r->responsible,
            'signatory_post' => $d['signatory_post'] ?? '', 'enclosures' => $d['enclosures'] ?? '', 'copies' => $d['copies'] ?? '',
        ];
    }

    /** कागजात लेखन / प्रिन्ट: the writer, its A4 preview and the saved documents. */
    protected function writingPage()
    {
        $config = OfficeRecord::MODULES['writing'];
        $user = Auth::user();
        $records = OfficeRecord::ofModule('writing')->latest('date')->latest('id')->limit(1000)->get();

        return view('accounts.office-records.writing', [
            'config' => $config,
            'records' => $records->map(fn ($r) => [
                'id' => $r->id, 'code' => 'LTR-'.str_pad($r->id, 4, '0', STR_PAD_LEFT), 'title' => $r->title, 'date' => $r->date?->toDateString(), 'bs' => $r->date ? bs_date($r->date) : '',
                'doc' => self::document($r), 'header' => $r->data['header'] ?? null, 'editable' => array_key_exists('show_letterhead', $r->data ?? []),
                'files' => collect($r->data['files'] ?? [])->map(fn ($f) => ['name' => $f['name'], 'path' => $f['path'], 'url' => asset('storage/'.$f['path'])])->values(),
                'events' => collect($r->data['events'] ?? [])->values(),
                'update' => route('accounts.office-records.update', $r), 'destroy' => route('accounts.office-records.destroy', $r), 'print' => route('accounts.office-records.print', $r),
            ])->values(),
            'letterhead' => self::letterhead(),
            'can' => ['create' => $user->can('writing:create'), 'edit' => $user->can('writing:edit'), 'delete' => $user->can('writing:delete')],
        ]);
    }

    // ------------------------------------------------------------------

    protected function back($module, $message, $new = false, ?OfficeRecord $record = null, $type = 'success')
    {
        $flash = ['alert-type' => $type, 'message' => $message];
        // The form's Print button prints what was just saved.
        if ($record) {
            $flash['saved'] = ['label' => trim(($record->number ?: $record->title)), 'print' => route('accounts.office-records.print', $record)];
        }

        return redirect()->route("accounts.{$module}.index", $new ? ['new' => 1] : [])->with($flash);
    }

    /** The record's history with one more action on it. */
    protected function event(OfficeRecord $record, $action, $date, $reason)
    {
        $events = $record->data['events'] ?? [];
        $events[] = ['action' => $action, 'date' => $date, 'reason' => $reason, 'by' => Auth::user()->name, 'at' => now()->format('Y-m-d H:i')];

        return $events;
    }

    /** A draft the form was opened from is done with once the record is saved. */
    protected function dropDraft(Request $request, $module)
    {
        if ($request->filled('draft_id')) {
            OfficeDraft::mine($module)->whereKey($request->input('draft_id'))->delete();
        }
    }

    protected function validated(Request $request, $module, array $extra = [])
    {
        $config = OfficeRecord::MODULES[$module];
        $rules = $extra;
        foreach ($config['fields'] as $field => [, , $type, $required]) {
            $base = [$required ? 'required' : 'nullable'];
            $rules[$field] = match ($type) {
                'date' => [...$base, 'date'],
                'money' => [...$base, 'numeric', 'min:0'],
                'percent' => [...$base, 'integer', 'min:0', 'max:100'],
                'kind' => [...$base, Rule::in(array_keys($config['kinds'] ?? []))],
                'program' => [...$base, Rule::in(array_keys($this->programs()))],
                'party' => [...$base, 'string', 'max:255'],
                'bool' => [...$base, 'boolean'],
                'textarea' => [...$base, 'string', 'max:20000'],
                default => [...$base, 'string', 'max:255'],
            };
        }
        if (isset($config['fields']['end_date'], $config['fields']['start_date'])) {
            $rules['end_date'][] = 'after_or_equal:start_date';
        }
        // The Office Records tabs (letters, agreements) take five files of 2 MB, and can point to a decision or an agreement.
        $hub = isset($config['actions']);
        $rules['files'] = $hub ? 'nullable|array|max:5' : 'nullable|array|max:4';
        $rules['files.*'] = $hub ? 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf' : 'file|max:5120|mimes:jpg,jpeg,png,webp,gif,pdf';
        if ($hub) {
            $rules['minute_id'] = ['nullable', $this->ours('minutes')];
            $rules['agreement_id'] = ['nullable', Rule::exists('office_records', 'id')->where('office_id', Office::currentId())->where('module', 'agreements')->whereNull('deleted_at')];
            $rules['ref_note'] = 'nullable|string|max:2000';
        }

        // सम्झौता तयार गर्ने: the parties, terms and witnesses; the period and purpose are then required.
        $composed = $module === 'agreements' && $request->input('document_mode') === 'compose';
        if ($module === 'agreements') {
            $rules['document_mode'] = ['nullable', Rule::in(['compose', 'upload'])];
        }
        if ($composed) {
            foreach (OfficeRecord::AGREEMENT_COMPOSE as $key => [, , $area, $required]) {
                $rules[$key] = [$required ? 'required' : 'nullable', 'string', $area ? 'max:20000' : 'max:255'];
            }
            foreach (['start_date', 'end_date', 'body'] as $key) {
                $rules[$key][0] = 'required';
            }
            $rules['show_letterhead'] = 'nullable|boolean';
        }

        $valid = $request->validate($rules);

        // Columns the table has; anything else a register asks for is kept with the record's data.
        $columns = ['kind', 'date', 'title', 'party', 'second_party', 'reference', 'responsible', 'start_date', 'end_date', 'amount', 'progress', 'body'];
        $data = collect($valid)->only($columns)->all();
        $data['data'] = collect($valid)->except([...$columns, 'files', ...array_keys($extra)])->all();
        if ($hub) {
            // Links left empty are taken off.
            foreach (['minute_id', 'agreement_id', 'ref_note'] as $link) {
                $data['data'][$link] = $valid[$link] ?? null;
            }
        }
        if ($module === 'agreements') {
            $data['data']['document_mode'] = $composed ? 'compose' : 'upload';
            if ($composed) {
                $data['data']['show_letterhead'] = $request->boolean('show_letterhead');
                // The parties are the agreement's "person / organization", for the records and the search.
                $data['party'] = $valid['first_party_name'];
                $data['second_party'] = $valid['second_party_name'];
            } else {
                // An agreement uploaded after being written keeps nothing of the written one.
                foreach ([...array_keys(OfficeRecord::AGREEMENT_COMPOSE), 'show_letterhead'] as $key) {
                    $data['data'][$key] = null;
                }
            }
        }
        // A work plan dates itself by when the work starts.
        if (! isset($config['fields']['date'])) {
            $data['date'] = $data['start_date'] ?? today()->toDateString();
        }
        // A written document is named by its subject, else its first line; it is dated the day it is written.
        if ($module === 'writing') {
            $line = collect(preg_split('/\R/', (string) ($valid['body'] ?? '')))->map(fn ($l) => trim($l))->first(fn ($l) => $l !== '');
            $data['title'] = mb_substr(trim((string) ($valid['subject'] ?? '')) ?: ($line ?: 'कागजात'), 0, 120);
            $data['data']['show_letterhead'] = $request->boolean('show_letterhead');
            unset($data['date']);
            if ($request->isMethod('post')) {
                $data['date'] = today()->toDateString();
            }
        }

        return $data;
    }

    /** Stores files picked (up to $limit kept), drops those ticked for removal. */
    protected function files(Request $request, array $data, array $remove = [], $limit = 4)
    {
        $files = collect($data['files'] ?? [])->reject(function ($f) use ($remove) {
            if (in_array($f['path'], $remove, true)) {
                Storage::disk('public')->delete($f['path']);

                return true;
            }

            return false;
        })->values();

        foreach ($request->file('files', []) as $file) {
            $files->push(['name' => $file->getClientOriginalName(), 'path' => $file->store('uploads/office-records', 'public')]);
        }
        $data['files'] = $files->take($limit)->values()->all();

        return $data;
    }

    /** Programs of approved budgets a work-plan task can belong to. */
    protected function programs()
    {
        return Office::uses('budgets') ? Budget::programOptions() : [];
    }

    protected function recordData(OfficeRecord $r)
    {
        return [
            'budget_program' => $r->data['budget_program'] ?? null,
            'id' => $r->id, 'number' => $r->number, 'kind' => $r->kind, 'date' => $r->date?->toDateString(), 'bs' => $r->date ? bs_date($r->date) : null,
            'title' => $r->title, 'party' => $r->party, 'second_party' => $r->second_party, 'reference' => $r->reference, 'responsible' => $r->responsible,
            'start_date' => $r->start_date?->toDateString(), 'end_date' => $r->end_date?->toDateString(),
            'end_bs' => $r->end_date ? bs_date($r->end_date) : null, 'amount' => $r->amount, 'progress' => $r->progress,
            'status' => $r->status, 'body' => $r->body, 'signatory_post' => $r->data['signatory_post'] ?? null,
            'overdue' => $r->end_date && $r->end_date->lt(today()) && ! in_array($r->status, ['resolved', 'completed', 'issued'], true),
            'files' => collect($r->data['files'] ?? [])->map(fn ($f) => ['name' => $f['name'], 'path' => $f['path'], 'url' => asset('storage/'.$f['path'])])->values(),
            'update' => route('accounts.office-records.update', $r), 'statusUrl' => route('accounts.office-records.status', $r),
            'destroy' => route('accounts.office-records.destroy', $r), 'print' => route('accounts.office-records.print', $r),
        ];
    }
}
