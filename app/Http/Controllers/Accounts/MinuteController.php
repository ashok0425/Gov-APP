<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\InvoiceSetting;
use App\Models\Minute;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Meetings & minutes (बैठक / निर्णय पुस्तिका) in the Nepal Connect design:
 * a meeting's name, date and opening statement, who attended and in what
 * post, the proposals with the decision on each, the signed copy, and the
 * minutes' approval. Bills, advances and register entries point to the
 * decision behind them.
 */
class MinuteController extends Controller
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

    public function index()
    {
        $this->allow('view');
        $user = Auth::user();

        $minutes = Minute::withCount('invoices')->with('approver:id,name')->orderByDesc('date')->orderByDesc('id')->get();

        return view('accounts.minutes.index', [
            'records' => $minutes->map(fn ($m) => [
                'id' => $m->id, 'number' => $m->number, 'title' => $m->title, 'date' => $m->date?->toDateString(), 'bs' => $m->date ? bs_date($m->date) : '',
                'opening' => $m->opening ?? $m->summary, 'attendees' => $m->attendees ?? [], 'agenda' => $m->agenda ?? [],
                'status' => $m->status, 'signed' => $m->signed, 'approvedBy' => $m->approver?->name, 'approvedAt' => $m->approved_at?->toDateString(),
                'files' => collect($m->files ?? [])->map(fn ($f) => ['name' => $f['name'], 'url' => asset('storage/'.$f['path'])])->values(),
                'links' => $m->invoices_count,
                'update' => route('accounts.minutes.update', $m), 'destroy' => route('accounts.minutes.destroy', $m),
                'evidence' => route('accounts.minutes.evidence', $m), 'approve' => route('accounts.minutes.approve', $m), 'print' => route('accounts.minutes.print', $m),
            ])->values(),
            'next' => (string) ((int) Minute::withTrashed()->max('id') + 1),
            'can' => ['create' => $user->can('minutes:create'), 'edit' => $user->can('minutes:edit'), 'delete' => $user->can('minutes:delete')],
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $minute = Minute::create($this->validated($request));

        // From the "Add decision" popup beside a decision picker: hand it
        // back to be picked there, without leaving the page.
        if ($request->expectsJson()) {
            return response()->json(['id' => $minute->id, 'label' => $minute->label.' ('.bs_date($minute->date).')'], 201);
        }

        return back()->with(['alert-type' => 'success', 'message' => __('Decision saved')]);
    }

    public function update(Request $request, Minute $minute)
    {
        $this->allow('edit');
        if ($minute->status === 'approved') {
            return back()->with(['alert-type' => 'warning', 'message' => __('Approved minutes cannot be changed.')]);
        }

        $minute->update($this->validated($request));

        return back()->with(['alert-type' => 'success', 'message' => __('Decision saved')]);
    }

    /** The signed copy of the minutes: photos or PDFs, and whether they carry the signatures. */
    public function evidence(Request $request, Minute $minute)
    {
        $this->allow('edit');
        $request->validate([
            'files' => 'required|array|max:5',
            'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf',
            'signed' => 'nullable|boolean',
        ]);
        $files = collect($minute->files ?? [])->concat(collect($request->file('files'))->map(fn ($f) => [
            'name' => $f->getClientOriginalName(), 'path' => $f->store('uploads/minutes', 'public'),
        ]))->values()->all();
        $minute->update(['files' => $files, 'signed' => $minute->signed || $request->boolean('signed')]);

        return back()->with(['alert-type' => 'success', 'message' => __('Signed copy attached')]);
    }

    /** Approved: the decisions stand and the minutes are locked. */
    public function approve(Minute $minute)
    {
        $this->allow('edit');
        $minute->update(['status' => 'approved', 'approved_at' => now(), 'approved_by' => Auth::id()]);

        return back()->with(['alert-type' => 'success', 'message' => __('Minutes approved')]);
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
            'number' => 'required|string|max:50',
            'date' => 'required|date',
            'title' => 'required|string|max:255',
            'summary' => 'nullable|string|max:5000',
            'opening' => [$request->boolean('full') ? 'required' : 'nullable', 'string', 'max:10000'],
            'attendees' => 'nullable|array|max:200',
            'attendees.*.name' => 'nullable|string|max:255',
            'attendees.*.post' => 'nullable|string|max:255',
            'agenda' => 'nullable|array|max:100',
            'agenda.*.proposal' => 'nullable|string|max:5000',
            'agenda.*.decision' => 'nullable|string|max:5000',
        ]);
        if ($request->boolean('full')) {
            $data['attendees'] = collect($data['attendees'] ?? [])->filter(fn ($a) => trim((string) ($a['name'] ?? '')) !== '')
                ->map(fn ($a) => ['name' => trim($a['name']), 'post' => trim((string) ($a['post'] ?? ''))])->values()->all();
            $data['agenda'] = collect($data['agenda'] ?? [])->filter(fn ($a) => trim((string) ($a['proposal'] ?? '')) !== '' || trim((string) ($a['decision'] ?? '')) !== '')
                ->map(fn ($a) => ['proposal' => trim((string) ($a['proposal'] ?? '')), 'decision' => trim((string) ($a['decision'] ?? ''))])->values()->all();
            // The decisions, written out, for pickers and search elsewhere.
            $data['summary'] = collect($data['agenda'])->pluck('decision')->filter()->implode("\n") ?: ($data['summary'] ?? null);
        } else {
            unset($data['attendees'], $data['agenda'], $data['opening']);
        }

        return $data;
    }
}
