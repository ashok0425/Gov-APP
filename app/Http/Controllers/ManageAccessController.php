<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PinsCategories;
use App\Models\Admin;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class ManageAccessController extends Controller
{
    use PinsCategories;

    /** Office logins never manage logins: the super admin does, per office. */
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_if($request->user()?->office_id && ! $request->user()->isSuperAdmin(), 403);

            return $next($request);
        });
    }

    public function index()
    {
        if ($officeStaff = $this->toOffice()) {
            return $officeStaff;
        }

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
        if ($officeStaff = $this->toOffice()) {
            return $officeStaff;
        }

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
        $user->office_id = $this->officeFrom();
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
        if ($officeStaff = $this->toOffice()) {
            return $officeStaff;
        }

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
        $user->office_id = $this->officeFrom();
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
     * An office's people manage their staff on the office's own logins
     * page, with the permission grid; this screen is the website's.
     */
    protected function toOffice()
    {
        // Office logins don't manage logins: the super admin does, per office.
        abort_if(Auth::user()->office_id && ! Auth::user()->isSuperAdmin(), 403);

        return null;
    }

    /**
     * The logins this admin looks after. An office admin sees their own
     * office's staff; everyone else here is website staff, with no office —
     * office logins are looked after from the office itself.
     */
    protected function manageable()
    {
        $me = Auth::user();

        return User::query()
            ->when($me->office_id, fn ($query) => $query->where('office_id', $me->office_id), fn ($query) => $query->whereNull('office_id'))
            ->when(!$me->office_id && !$me->can('do:anything'), function ($query) use ($me) {
                $query->where('business_id', $me->business_id);
            });
    }

    /**
     * The checkboxes this admin may tick. An office admin: the parts of the
     * books their office uses, and its staff — nothing of the shared site.
     */
    /**
     * The Employee screen is the website's: its rows are the website's parts
     * (organizations first) and its own employee logins — never the books,
     * which are handed out from each office's logins.
     */
    public const ROWS = [
        'Website' => [
            'organization' => 'Organizations',
            'category' => 'Categories',
            'subcategory' => 'Sub-categories',
            'post' => 'Posts / blog',
            'notice' => 'Notices',
            'page' => 'Pages',
            'banners' => 'Banners',
            'attachment' => 'Media files',
            'cms' => 'Site settings',
        ],
        'Employees' => ['user' => 'Employee logins'],
    ];

    protected function grantable()
    {
        $me = Auth::user();

        if ($me->office_id) {
            return Permission::orderBy('name')->whereIn('name', OfficeController::adminPermissions($me->office))->get();
        }

        $parts = collect(self::ROWS)->flatMap(fn ($rows) => array_keys($rows))->all();

        return Permission::orderBy('name')->get()
            ->filter(fn ($p) => in_array(explode(':', $p->name)[0], $parts, true))->values();
    }

    /** Only a super admin makes another super admin. */
    protected function roleFrom(Request $request)
    {
        return Auth::user()->isSuperAdmin() && (int) $request->role === 1 ? 1 : 2;
    }

    /** An office admin's staff join their office; website staff stay office-less. */
    protected function officeFrom()
    {
        return Auth::user()->office_id;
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
