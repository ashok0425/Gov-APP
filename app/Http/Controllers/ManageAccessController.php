<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\Category;
use App\Models\Office;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class ManageAccessController extends Controller
{
    public function index()
    {
        if (!auth()->user()->can('user:view')) {
            $notification = [
                'alert-type' => 'error',
                'message' => __('You do not have sufficient permissions.'),
            ];
            return redirect()->back()->with($notification);
        }

        $users = $this->manageable()->with(['categories.parent.parent.parent', 'office'])
            ->whereNotIn('email', ['ashok@drebba.com', 'kartavya@drebba.com'])
            ->get();

        return view('access.index', compact('users'));
    }

    public function create()
    {
        if (!auth()->user()->can('user:create')) {
            $notification = [
                'alert-type' => 'error',
                'message' => __('You do not have sufficient permissions.'),
            ];
            return redirect()->back()->with($notification);
        }

        $permissions = $this->grantable();

        $permissionMap = [
            'others' => [],
        ];

        foreach ($permissions as $permission) {
            if (str_contains($permission->name, ':')) {
                $exploded = explode(':', $permission->name);
                $permissionMap[$exploded[0]] = array_merge(isset($permissionMap[$exploded[0]]) ? $permissionMap[$exploded[0]] : [], [$permission->name]);
            } else {
                array_push($permissionMap['others'], $permission->name);
            }
        }
        $roles = Role::orderBy('name')->get();

        return view('access.create', compact('permissions', 'roles', 'permissionMap') + [
            'categoryTree' => Auth::user()->office_id ? collect() : Category::treeFor(Auth::user()),
            'offices' => Office::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        if (!auth()->user()->can('user:create')) {
            abort(403);
        }
        // dd($request->all());

        $validator = Validator::make(
            $request->all(),
            [
                'name' => 'required',
                'email' => 'required|email|unique:users,email',
                'phone' => 'required|integer|unique:users,phone',
                'password' => 'required',
                'permissions' => 'nullable|array',
                'role' => 'nullable|integer',
                'office_id' => 'nullable|exists:offices,id',
                'category' => 'nullable|array',
                'category.*' => 'integer|exists:categories,id',
                'subcategory' => 'nullable|array',
                'subcategory.*' => 'integer|exists:categories,id',
                'child' => 'nullable|array',
                'child.*' => 'integer|exists:categories,id',
                'grandchild' => 'nullable|array',
                'grandchild.*' => 'integer|exists:categories,id',
            ],
        );

        $validator->validate();

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => bcrypt($request->password),
            'phone' => $request->phone,
            'status' => $request->status ?? 1,
            'role' => $this->roleFrom($request),
        ]);
        $user->office_id = $this->officeFrom($request);
        $user->save();

        // if ($request->is_owner==1) {
        //  $user->business()->update([
        //     'owner_id' => $user->id,
        //  ]);
        // }

        $user->syncPermissions($this->grantable()->whereIn('name', (array) $request->permissions));
        $user->categories()->sync($this->assignedCategories($request));

        $notification = [
            'alert-type' => 'success',
            'message' => __('created successfully'),
        ];
        return redirect()->route('access.index')->with($notification);
    }

    public function edit($id)
    {
        if (!auth()->user()->can('user:edit')) {
            abort(403);
        }

        $user = $this->manageable()->where('id', $id)->firstOrFail();
        $roles = Role::orderBy('name')->get();

        $permissions = $this->grantable();

        $permissionMap = [
            'others' => [],
        ];

        foreach ($permissions as $permission) {
            if (str_contains($permission->name, ':')) {
                $exploded = explode(':', $permission->name);
                $permissionMap[$exploded[0]] = array_merge(isset($permissionMap[$exploded[0]]) ? $permissionMap[$exploded[0]] : [], [$permission->name]);
            } else {
                array_push($permissionMap['others'], $permission->name);
            }
        }

        // appending others to the end of the $permissionMap
        $otherPermissions = Arr::pull($permissionMap, 'others');
        $permissionMap['others'] = $otherPermissions;

        return view('access.edit', compact('user', 'permissions', 'roles', 'permissionMap') + [
            'categoryTree' => Auth::user()->office_id ? collect() : Category::treeFor(Auth::user()),
            'selectedLevels' => $this->selectedLevels($user),
            'offices' => Office::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, $id)
    {
        if (!auth()->user()->can('user:edit')) {
            abort(403);
        }

        $validator = Validator::make(
            $request->all(),
            [
                'name' => 'required',
                'email' => 'required|email',
                'phone' => 'required|integer',
                'permissions' => 'nullable|array',
                'role' => 'nullable|integer',
                'office_id' => 'nullable|exists:offices,id',
                'category' => 'nullable|array',
                'category.*' => 'integer|exists:categories,id',
                'subcategory' => 'nullable|array',
                'subcategory.*' => 'integer|exists:categories,id',
                'child' => 'nullable|array',
                'child.*' => 'integer|exists:categories,id',
                'grandchild' => 'nullable|array',
                'grandchild.*' => 'integer|exists:categories,id',
            ],
        );

        $validator->validate();

        $user = $this->manageable()->where('id', $id)->firstOrFail();

        $user->update([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'status' => $request->status ?? $user->status,
            'role' => $this->roleFrom($request),
        ]);
        $user->office_id = $this->officeFrom($request);
        $user->save();

        if ($request->password) {
            $user->password = Hash::make($request->password);
            $user->save();
        }

        // Permissions this admin may not hand out stay as they were.
        $grantable = $this->grantable()->pluck('name');
        $user->syncPermissions(
            $user->getPermissionNames()->diff($grantable)
                ->merge($grantable->intersect((array) $request->permissions))
                ->values()->all()
        );
        $user->categories()->sync($this->assignedCategories($request));

        $notification = [
            'alert-type' => 'success',
            'message' => __('updated successfully'),
        ];
        return redirect()->route('access.index')->with($notification);
    }

    public function destroy($id)
    {
        if (!auth()->user()->can('user:delete')) {
            abort(403);
        }

        $user = $this->manageable()->where('id', $id)->firstOrFail();
        $user->delete();

        $notification = [
            'alert-type' => 'success',
            'message' => __('User Deleted'),
        ];
        return redirect()->back()->with($notification);
        return redirect()->route('access.index');
    }

    public function password($user_id)
    {
        return view('user.password', compact('user_id'));
    }

    /**
     * The logins this admin looks after. An office admin sees only their
     * own office's staff; a super admin sees everyone.
     */
    protected function manageable()
    {
        $me = Auth::user();

        return User::query()
            ->when($me->office_id, fn ($query) => $query->where('office_id', $me->office_id))
            ->when(!$me->office_id && !$me->can('do:anything'), function ($query) use ($me) {
                $query->where('business_id', $me->business_id);
            });
    }

    /** The checkboxes this admin may tick: an office's books and its staff only. */
    protected function grantable()
    {
        return Permission::orderBy('name')
            ->when(Auth::user()->office_id, fn ($query) => $query->where(function ($query) {
                $query->where('name', 'like', 'accounts:%')->orWhere('name', 'like', 'user:%');
            }))
            ->get();
    }

    /** Only a super admin makes another super admin. */
    protected function roleFrom(Request $request)
    {
        return Auth::user()->isSuperAdmin() && (int) $request->role === 1 ? 1 : 2;
    }

    /** An office admin's staff join their office; a super admin picks one, or none. */
    protected function officeFrom(Request $request)
    {
        $me = Auth::user();

        if ($me->office_id) {
            return $me->office_id;
        }

        return $me->isSuperAdmin() ? ($request->office_id ?: null) : null;
    }

    /**
     * The nodes the employee is pinned to: every pick on every level, as
     * ticked. A category ticked without its subcategories gives the employee
     * that category alone; ticking a subcategory or child too is what puts
     * it on their post form. A pick whose parent was not ticked has no way
     * to be reached, so it is dropped. Each has to be somewhere the current
     * admin can reach. Nothing picked leaves the employee unrestricted.
     */
    protected function assignedCategories(Request $request)
    {
        $ids = collect(['category', 'subcategory', 'child', 'grandchild'])
            ->flatMap(fn ($field) => (array) $request->input($field, []))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $nodes = Category::with('parent.parent.parent')->whereIn('id', $ids)->get();
        $pinned = $nodes
            ->filter(fn ($node) => $node->ancestors()->every(fn ($ancestor) => $ids->contains($ancestor->id)))
            ->pluck('id');

        $reachable = Category::accessibleBy(Auth::user())->whereIn('id', $pinned)->count();

        if ($reachable !== $pinned->count()) {
            throw ValidationException::withMessages([
                'category' => 'You can only assign categories you have access to.',
            ]);
        }

        return $pinned->all();
    }

    /** The picker's preselection: each pinned node and its path, by level. */
    protected function selectedLevels(User $user)
    {
        $levels = array_fill(0, Category::MAX_DEPTH, []);

        foreach ($user->categories as $category) {
            foreach ($category->ancestors()->push($category)->values() as $depth => $node) {
                $levels[$depth][] = $node->id;
            }
        }

        return array_map(fn ($ids) => array_values(array_unique($ids)), $levels);
    }

    public function updatePassword(Request $request, $user_id)
    {
        $request->validate([
            'password' => 'required',
            'confirm_password' => 'required|same:password',
        ]);

        $user = User::find($user_id);
        $user->password = Hash::make($request->password);
        $user->save();
        $notification = [
            'alert-type' => 'success',
            'message' => __('Password updated'),
        ];

        return redirect()->back()->with($notification);
    }

    public function users()
    {
        if (!auth()->user()->can('can:do_anything')) {
            $notification = [
                'alert-type' => 'error',
                'message' => __('You do not have sufficient permissions.'),
            ];
            return redirect()->back()->with($notification);
        }

        $users = User::where('is_user', 1)->latest()->paginate(20);
        return view('user.index', compact('users'));
    }
}
