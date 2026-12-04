<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\OfficeDraft;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * मस्यौदा (drafts): a module's form kept as it was left, by and for the one
 * writing it — the Office Records tabs, and any other module whose page
 * shows the drafts fold (accounts/partials/drafts.blade.php). The form's
 * "मस्यौदामा राख्नुहोस्" button posts here with draft_module (its permission
 * group) and draft_id (the draft being continued, if any).
 * Files are not kept with a draft; they are picked when it is finished.
 */
class OfficeDraftController extends Controller
{
    use GuardsAccounts;

    /** Fields of the form that are not the user's writing. */
    protected const SKIP = ['_token', '_method', '_action', '_record', 'files', 'remove_files', 'draft_id', 'draft_module', 'after', 'full', 'rec_action', 'rec_record'];

    public function store(Request $request)
    {
        $module = $request->input('draft_module');
        abort_unless(OfficeDraft::allowed($module), 404);
        if ($officeModule = OfficeDraft::officeModule($module)) {
            $this->needs($officeModule);
        }
        abort_unless(Auth::user()->can("{$module}:create") || Auth::user()->can("{$module}:edit"), 403);

        $data = collect($request->except(self::SKIP))
            ->reject(fn ($v) => $v instanceof \Illuminate\Http\UploadedFile)
            ->map(fn ($v) => is_array($v) ? array_values($v) : $v)->all();
        // A date, a kind or the record being edited alone is not something written.
        $filled = collect($data)->except(['date', 'kind', 'editing', 'rec_action', 'rec_record'])->flatten()->filter(fn ($v) => trim((string) $v) !== '')->isNotEmpty();
        if (! $filled) {
            throw ValidationException::withMessages(['draft' => __('मस्यौदामा राख्न केही विवरण लेख्नुहोस्। / Fill in something before keeping it as a draft.')]);
        }
        // Back on the page, the form keeps its action and record.
        foreach (['_action', '_record', 'rec_action', 'rec_record'] as $key) {
            if ($request->filled($key)) {
                $data[$key] = $request->input($key);
            }
        }

        $draft = $request->filled('draft_id') ? OfficeDraft::mine($module)->find($request->input('draft_id')) : null;
        $draft ? $draft->update(['data' => $data]) : OfficeDraft::create(['module' => $module, 'data' => $data, 'created_by' => Auth::id()]);

        return redirect()->to(OfficeDraft::pageUrl($module))->with(['alert-type' => 'success', 'message' => __('मस्यौदामा राखियो। / Kept as a draft.')]);
    }

    public function destroy(OfficeDraft $draft)
    {
        abort_unless($draft->created_by === Auth::id(), 403);
        $module = $draft->module;
        $draft->delete();

        return redirect()->to(OfficeDraft::pageUrl($module))->with(['alert-type' => 'success', 'message' => __('मस्यौदा हटाइयो। / Draft removed.')]);
    }
}
