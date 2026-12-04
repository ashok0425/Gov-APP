<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\InvoiceSetting;
use App\Models\Minute;
use App\Models\OfficeDraft;
use App\Support\Accounts\Approvals;
use App\Support\Accounts\OfficeRecordsHub;
use App\Support\Accounts\ReplaysApprovals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Meetings & minutes (बैठक / निर्णय पुस्तिका) in the Nepal Connect design:
 * a meeting's name, date and opening statement, who attended and in what
 * post, the proposals with the decision on each, the signed copy, and the
 * minutes' approval. Bills, advances and register entries point to the
 * decision behind them.
 *
 * As in the reference, attaching the signed copy and approving the minutes
 * wait for review (स्वीकृति अनुरोध) unless the user may approve meetings.
 */
class MinuteController extends Controller implements ReplaysApprovals
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'minutes';
            $this->needs('minutes');

            return $next($request);
        });
    }

    /** The meetings tab of कार्यालय अभिलेख (Office Records). */
    public function index()
    {
        $this->allow('view');

        return OfficeRecordsHub::view('minutes');
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $data = $this->validated($request);
        if ($request->boolean('full')) {
            $request->validate(['files' => 'nullable|array|max:5', 'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf']);
            // With the signed copy it is registered; without, it is still being prepared.
            $data['files'] = $this->stored($request);
            $data['signed'] = $data['files'] !== [];
            $data['status'] = $data['signed'] ? 'recorded' : 'draft';
        }
        $data['number'] ??= $this->nextNumber();
        $minute = Minute::create($data);
        if ($request->filled('draft_id')) {
            OfficeDraft::mine('minutes')->whereKey($request->input('draft_id'))->delete();
        }

        // From the "Add decision" popup beside a decision picker: hand it
        // back to be picked there, without leaving the page.
        if ($request->expectsJson()) {
            return response()->json(['id' => $minute->id, 'label' => $minute->label.' ('.bs_date($minute->date).')'], 201);
        }

        return back()->with(['alert-type' => 'success', 'message' => __('Decision saved'), 'saved' => ['label' => $minute->number, 'print' => route('accounts.minutes.print', $minute)]]);
    }

    public function update(Request $request, Minute $minute)
    {
        $this->allow('edit');
        if ($minute->status === 'approved') {
            return back()->with(['alert-type' => 'warning', 'message' => __('Approved minutes cannot be changed.')]);
        }

        $data = $this->validated($request);
        $data['number'] ??= $minute->number;
        $minute->update($data);
        if ($request->filled('draft_id')) {
            OfficeDraft::mine('minutes')->whereKey($request->input('draft_id'))->delete();
        }

        return back()->with(['alert-type' => 'success', 'message' => __('Decision saved'), 'saved' => ['label' => $minute->number, 'print' => route('accounts.minutes.print', $minute)]]);
    }

    /** The signed copy of the minutes: photos or PDFs, and whether they carry the signatures. */
    public function evidence(Request $request, Minute $minute)
    {
        $this->allow('edit');
        $request->validate([
            'files' => 'required|array|max:5',
            'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf',
            'signed' => 'nullable|boolean',
            'date' => 'nullable|date',
        ]);
        if ($minute->status === 'approved') {
            return back()->with(['alert-type' => 'warning', 'message' => __('Approved minutes cannot be changed.')]);
        }
        // Kept now; joined to the minutes when it runs (at once, or once approved).
        $done = Approvals::submit('minutes', 'evidence', $minute, ['stored' => $this->stored($request)], $this,
            label: ['हस्ताक्षरयुक्त फोटो / PDF जोड्ने', 'Attach the signed copy']);

        return back()->with(Approvals::flash($done, __('Signed copy attached')) + ($done['done'] ? ['saved' => ['label' => $minute->number, 'print' => route('accounts.minutes.print', $minute)]] : []));
    }

    /** Approved: the decisions stand and the minutes are locked. */
    public function approve(Minute $minute)
    {
        $this->allow('edit');
        if ($minute->status === 'draft') {
            return back()->with(['alert-type' => 'warning', 'message' => __('हस्ताक्षरयुक्त फोटो / PDF जोडेपछि मात्र स्वीकृत गर्न मिल्छ। / Attach the signed copy before approving.')]);
        }
        if ($minute->status === 'approved') {
            return back()->with(['alert-type' => 'warning', 'message' => __('Approved minutes cannot be changed.')]);
        }
        $done = Approvals::submit('minutes', 'approve', $minute, ['minute' => $minute->id], $this, label: ['बैठक निर्णय स्वीकृत गर्ने', 'Approve the meeting decision']);

        return back()->with(Approvals::flash($done, __('Minutes approved')));
    }

    /** Runs an action now, or when its approval request is approved. */
    public function replayApproval(string $action, Model $record, array $payload)
    {
        abort_unless($record instanceof Minute && in_array($action, ['evidence', 'approve'], true), 404);
        if ($record->status === 'approved') {
            throw \Illuminate\Validation\ValidationException::withMessages(['approval' => __('Approved minutes cannot be changed.')]);
        }
        if ($action === 'evidence') {
            $files = collect($record->files ?? [])->concat($payload['stored'] ?? [])->values()->all();
            // The signed attendance sheet / minutes: the meeting is now registered.
            return $record->update(['files' => $files, 'signed' => true, 'status' => 'recorded']);
        }
        if ($record->status === 'draft') {
            throw \Illuminate\Validation\ValidationException::withMessages(['approval' => __('हस्ताक्षरयुक्त फोटो / PDF जोडेपछि मात्र स्वीकृत गर्न मिल्छ। / Attach the signed copy before approving.')]);
        }

        return $record->update(['status' => 'approved', 'approved_at' => now(), 'approved_by' => Auth::id()]);
    }

    public function print(Minute $minute)
    {
        $this->allow('view');

        return view('accounts.minutes.print', ['minute' => $minute, 'settings' => InvoiceSetting::current()]);
    }

    public function destroy(Minute $minute)
    {
        $this->allow('delete');
        if ($minute->status === 'approved') {
            return back()->with(['alert-type' => 'warning', 'message' => __('Approved minutes cannot be changed.')]);
        }

        // Entries that pointed to it keep their money; they lose the link.
        $minute->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }

    /** The meeting as sent: number and name always, the rest when the full form sends it. */
    protected function validated(Request $request)
    {
        $data = $request->validate([
            // Left empty, the next MIN-0001 style number is given.
            'number' => [$request->boolean('full') ? 'nullable' : 'required', 'string', 'max:50'],
            'date' => 'required|date',
            'title' => 'required|string|max:255',
            'summary' => 'nullable|string|max:5000',
            'opening' => [$request->boolean('full') ? 'required' : 'nullable', 'string', 'max:10000'],
            'attendees' => 'nullable|array|max:200',
            'attendees.*.name' => 'nullable|string|max:255',
            'attendees.*.post' => 'nullable|string|max:255',
            'attendees.*.address' => 'nullable|string|max:255',
            'attendees.*.contact' => 'nullable|string|max:50',
            'agenda' => 'nullable|array|max:100',
            'agenda.*.proposal' => 'nullable|string|max:5000',
            'agenda.*.decision' => 'nullable|string|max:5000',
        ]);
        if ($request->boolean('full')) {
            $data['attendees'] = collect($data['attendees'] ?? [])->filter(fn ($a) => trim((string) ($a['name'] ?? '')) !== '')
                ->map(fn ($a) => ['name' => trim($a['name']), 'post' => trim((string) ($a['post'] ?? '')),
                    'address' => trim((string) ($a['address'] ?? '')), 'contact' => trim((string) ($a['contact'] ?? ''))])->values()->all();
            $data['agenda'] = collect($data['agenda'] ?? [])->filter(fn ($a) => trim((string) ($a['proposal'] ?? '')) !== '' || trim((string) ($a['decision'] ?? '')) !== '')
                ->map(fn ($a) => ['proposal' => trim((string) ($a['proposal'] ?? '')), 'decision' => trim((string) ($a['decision'] ?? ''))])->values()->all();
            if (! collect($data['agenda'])->contains(fn ($a) => $a['decision'] !== '')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['agenda' => __('कम्तीमा एउटा प्रस्ताव र निर्णय लेख्नुहोस्। / Write at least one proposal and its decision.')]);
            }
            // The decisions, written out, for pickers and search elsewhere.
            $data['summary'] = collect($data['agenda'])->pluck('decision')->filter()->implode("\n") ?: ($data['summary'] ?? null);
        } else {
            unset($data['attendees'], $data['agenda'], $data['opening']);
        }

        if (blank($data['number'] ?? null)) {
            unset($data['number']);
        }

        return $data;
    }

    /** The files picked, stored. */
    protected function stored(Request $request)
    {
        return collect($request->file('files', []))->map(fn ($f) => [
            'name' => $f->getClientOriginalName(), 'path' => $f->store('uploads/minutes', 'public'),
        ])->values()->all();
    }

    /** MIN-0001, MIN-0002 … in this office's book. */
    protected function nextNumber()
    {
        $n = Minute::withTrashed()->where('number', 'like', 'MIN-%')->count() + 1;
        while (Minute::withTrashed()->where('number', $number = 'MIN-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT))->exists()) {
            $n++;
        }

        return $number;
    }
}
