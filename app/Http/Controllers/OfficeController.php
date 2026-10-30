<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PinsCategories;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Office;
use App\Models\Party;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;

/**
 * The offices that use the service. A super admin adds one with its first
 * admin login, picks which parts of the accounts it gets, and can open any
 * office to work in its books.
 */
class OfficeController extends Controller
{
    use PinsCategories;

    /** What an office's first login may do: its books, and its own staff. */
    protected const ADMIN_PERMISSIONS = [
        'accounts:view', 'accounts:create', 'accounts:edit', 'accounts:delete', 'accounts:settings',
        'user:view', 'user:create', 'user:edit', 'user:delete',
    ];

    /**
     * Everything a login can be given, as rows of the permission grid: the
     * office's own books, then the website every office shares.
     */
    public const PERMISSION_GROUPS = [
        'Office' => [
            'accounts' => 'Books (income, expenses, registers)',
            'user' => 'Staff logins',
        ],
        'Website — shared by all offices' => [
            'post' => 'Posts / blog',
            'notice' => 'Notices',
            'page' => 'Pages',
            'banners' => 'Banners',
            'attachment' => 'Media files',
            'category' => 'Categories',
            'subcategory' => 'Sub-categories',
            'organization' => 'Organizations',
            'cms' => 'Site settings',
        ],
    ];

    /** The grid's columns: the action after the colon. */
    public const PERMISSION_ACTIONS = [
        'view' => 'See',
        'create' => 'Add',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'settings' => 'Settings',
    ];

    public function index(Request $request)
    {
        $this->allow();

        $search = trim((string) $request->query('q'));

        $offices = Office::withCount([
                'users',
                'invoices' => fn ($q) => $q->withoutGlobalScope('office'),
            ])
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate(25)->withQueryString();

        return view('offices.index', [
            'offices' => $offices,
            'currentId' => Office::currentId(),
        ]);
    }

    public function create()
    {
        $this->allow();

        return view('offices.form', ['office' => new Office(['status' => true])]);
    }

    public function store(Request $request)
    {
        $this->allow();

        $data = $this->validated($request);
        $admin = $request->validate([
            'admin_name' => 'required|string|max:255',
            'admin_email' => 'required|email|max:255|unique:users,email',
            'admin_phone' => 'required|integer|unique:users,phone',
            'admin_password' => 'required|string|min:6',
        ]);

        $office = DB::transaction(function () use ($data, $admin) {
            $office = Office::create($data);

            $user = User::create([
                'name' => $admin['admin_name'],
                'email' => $admin['admin_email'],
                'phone' => $admin['admin_phone'],
                'password' => bcrypt($admin['admin_password']),
                'role' => 2,
                'status' => 1,
            ]);
            // Not mass assignable: an employee form must never move a login
            // into another office.
            $user->office_id = $office->id;
            $user->save();

            $user->syncPermissions(Permission::whereIn('name', self::ADMIN_PERMISSIONS)->get());

            return $office;
        });

        return redirect()->route('offices.index')->with([
            'alert-type' => 'success',
            'message' => __(':name added', ['name' => $office->name]),
        ]);
    }

    public function edit(Office $office)
    {
        $this->allow();

        return view('offices.form', compact('office'));
    }

    public function update(Request $request, Office $office)
    {
        $this->allow();

        $office->update($this->validated($request));

        return redirect()->route('offices.index')->with([
            'alert-type' => 'success',
            'message' => __(':name saved', ['name' => $office->name]),
        ]);
    }

    public function destroy(Office $office)
    {
        $this->allow();

        $inUse = Invoice::withoutGlobalScope('office')->where('office_id', $office->id)->exists()
            || Party::withoutGlobalScope('office')->where('office_id', $office->id)->exists();

        if ($inUse) {
            return back()->with([
                'alert-type' => 'error',
                'message' => __('This office has books. Switch it off instead of deleting it.'),
            ]);
        }

        if (session('office_id') == $office->id) {
            session()->forget('office_id');
        }
        $office->delete();

        return back()->with(['alert-type' => 'success', 'message' => __(':name deleted', ['name' => $office->name])]);
    }

    /** Works in this office's books until another is opened. */
    public function open(Office $office)
    {
        $this->allow();

        session(['office_id' => $office->id]);

        return redirect()->route('accounts.dashboard')->with([
            'alert-type' => 'success',
            'message' => __('Now working in :name', ['name' => $office->name]),
        ]);
    }

    public function leave()
    {
        $this->allow();

        session()->forget('office_id');

        return redirect()->route('offices.index');
    }

    /** The office's logins, and a form to add one to it. */
    public function users(Office $office)
    {
        $this->allow();

        $users = $office->users()->with(['permissions', 'categories.parent.parent.parent'])->orderBy('name')->get();

        return view('offices.users', [
            'office' => $office,
            'users' => $users,
            'existing' => Permission::pluck('name'),
            'categoryTree' => Category::treeFor(Auth::user()),
            'levels' => $users->mapWithKeys(fn ($user) => [$user->id => $this->selectedLevels($user)]),
        ]);
    }

    public function storeUser(Request $request, Office $office)
    {
        $this->allow();

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'required|integer|unique:users,phone',
            'password' => 'required|string|min:6',
            'permissions' => 'nullable|array',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => bcrypt($data['password']),
            'role' => 2,
            'status' => 1,
        ]);
        $user->office_id = $office->id;
        $user->save();
        $user->syncPermissions($this->granted($data));
        $user->categories()->sync($this->assignedCategories($request));

        return back()->with(['alert-type' => 'success', 'message' => __(':name added', ['name' => $user->name])]);
    }

    /** Name, contact, password (when typed), on/off and permissions. */
    public function updateUser(Request $request, Office $office, User $user)
    {
        $this->allow();
        abort_unless($user->office_id === $office->id, 404);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['required', 'integer', Rule::unique('users', 'phone')->ignore($user->id)],
            'password' => 'nullable|string|min:6',
            'permissions' => 'nullable|array',
        ]);

        $user->update([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'status' => $request->boolean('status'),
        ]);
        if (! empty($data['password'])) {
            $user->password = bcrypt($data['password']);
            $user->save();
        }
        $user->syncPermissions($this->granted($data));
        $user->categories()->sync($this->assignedCategories($request));

        return back()->with(['alert-type' => 'success', 'message' => __(':name saved', ['name' => $user->name])]);
    }

    public function destroyUser(Office $office, User $user)
    {
        $this->allow();
        abort_unless($user->office_id === $office->id, 404);

        $user->delete();

        return back()->with(['alert-type' => 'success', 'message' => __(':name deleted', ['name' => $user->name])]);
    }

    /**
     * The ticked permissions that the grid offers and that exist. Nothing
     * outside the grid — "do anything" above all — can be handed out here.
     */
    protected function granted(array $data)
    {
        $offered = collect(self::PERMISSION_GROUPS)->flatMap(fn ($rows) => array_keys($rows))
            ->crossJoin(array_keys(self::PERMISSION_ACTIONS))
            ->map(fn ($pair) => implode(':', $pair));

        return Permission::whereIn('name', $offered->intersect((array) ($data['permissions'] ?? [])))->get();
    }

    protected function allow()
    {
        if (! Auth::user()->isSuperAdmin()) {
            abort(403);
        }
    }

    protected function validated(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:255',
            'status' => 'required|boolean',
            'modules' => 'nullable|array',
            'modules.*' => Rule::in(array_keys(Office::MODULES)),
        ]);

        $data['modules'] = array_values($data['modules'] ?? []);

        return $data;
    }
}
