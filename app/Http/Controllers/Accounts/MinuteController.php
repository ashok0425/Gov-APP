<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Minute;
use Illuminate\Http\Request;

/** The minute book: decisions the rest of the books can point to. */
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

    public function index(Request $request)
    {
        $this->allow('view');

        $search = trim((string) $request->query('q'));

        $minutes = Minute::withCount('invoices')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('title', 'like', "%{$search}%")
                ->orWhere('number', 'like', "%{$search}%")
                ->orWhere('summary', 'like', "%{$search}%")))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('accounts.minutes.index', compact('minutes'));
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $minute = Minute::create($request->validate([
            'number' => 'required|string|max:50',
            'date' => 'required|date',
            'title' => 'required|string|max:255',
            'summary' => 'nullable|string|max:5000',
        ]));

        // From the "Add decision" popup beside a decision picker: hand it
        // back to be picked there, without leaving the page.
        if ($request->expectsJson()) {
            return response()->json([
                'id' => $minute->id,
                'label' => $minute->label.' ('.bs_date($minute->date).')',
            ], 201);
        }

        return back()->with(['alert-type' => 'success', 'message' => __('Decision saved')]);
    }

    public function update(Request $request, Minute $minute)
    {
        $this->allow('edit');

        $minute->update($request->validate([
            'number' => 'required|string|max:50',
            'date' => 'required|date',
            'title' => 'required|string|max:255',
            'summary' => 'nullable|string|max:5000',
        ]));

        return back()->with(['alert-type' => 'success', 'message' => __('Decision saved')]);
    }

    public function destroy(Minute $minute)
    {
        $this->allow('delete');

        // Entries that pointed to it keep their money; they lose the link.
        $minute->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }
}
