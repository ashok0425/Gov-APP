<?php

namespace App\Http\Controllers;

use App\Models\BusinessType;
use App\Models\Office;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * The kinds of business the service runs — Shop, Government office... The
 * super admin picks each kind's modules; businesses are then added inside
 * a kind and start with them.
 */
class BusinessTypeController extends Controller
{
    public function index()
    {
        $this->allow();

        return view('business-types.index', [
            'types' => BusinessType::withCount('offices')->ordered()->get(),
        ]);
    }

    public function create()
    {
        $this->allow();

        return view('business-types.form', ['type' => new BusinessType(['status' => true, 'icon' => 'fas fa-store'])]);
    }

    public function store(Request $request)
    {
        $this->allow();

        $type = BusinessType::create($this->validated($request));

        return redirect()->route('business-types.index')->with([
            'alert-type' => 'success',
            'message' => __(':name added. Now add businesses inside it.', ['name' => $type->name]),
        ]);
    }

    public function edit(BusinessType $businessType)
    {
        $this->allow();

        return view('business-types.form', ['type' => $businessType->loadCount('offices')]);
    }

    /**
     * Saves the type. With "apply" ticked its businesses get exactly its
     * modules too, and their admins the permissions of any part switched on.
     */
    public function update(Request $request, BusinessType $businessType)
    {
        $this->allow();

        $businessType->update($this->validated($request));

        $applied = 0;
        if ($request->boolean('apply')) {
            foreach ($businessType->offices as $office) {
                $before = OfficeController::adminPermissions($office);
                $office->update(['modules' => $businessType->moduleKeys()]);
                $added = OfficeController::adminPermissions($office->fresh())->diff($before)->values();
                if ($added->isNotEmpty()) {
                    $permissions = \Spatie\Permission\Models\Permission::whereIn('name', $added)->get();
                    OfficeController::officeAdmins($office)->each->givePermissionTo($permissions);
                }
                $applied++;
            }
        }

        return redirect()->route('business-types.index')->with([
            'alert-type' => 'success',
            'message' => $applied
                ? __(':name saved and applied to :count businesses', ['name' => $businessType->name, 'count' => $applied])
                : __(':name saved', ['name' => $businessType->name]),
        ]);
    }

    public function destroy(BusinessType $businessType)
    {
        $this->allow();

        if ($businessType->offices()->exists()) {
            return back()->with([
                'alert-type' => 'error',
                'message' => __(':name still has businesses. Move or delete them first.', ['name' => $businessType->name]),
            ]);
        }

        $businessType->delete();

        return back()->with(['alert-type' => 'success', 'message' => __(':name deleted', ['name' => $businessType->name])]);
    }

    protected function validated(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'icon' => ['nullable', Rule::in(array_keys(BusinessType::ICONS))],
            'description' => 'nullable|string|max:255',
            'sort' => 'nullable|integer|min:0|max:9999',
            'status' => 'required|boolean',
            'modules' => 'nullable|array',
            'modules.*' => Rule::in(array_keys(Office::MODULES)),
        ]);

        $data['modules'] = array_values($data['modules'] ?? []);
        $data['sort'] = $data['sort'] ?? 0;

        return $data;
    }

    protected function allow()
    {
        abort_unless(Auth::user()->isSuperAdmin(), 403);
    }
}
