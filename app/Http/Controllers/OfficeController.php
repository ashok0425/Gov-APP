<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Accounts\SettingController;
use App\Http\Controllers\Concerns\PinsCategories;
use App\Models\BusinessType;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\OfficeSubscription;
use App\Models\Party;
use App\Models\User;
use App\Support\Accounts\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    /** The office's own staff logins, beside every part of its books. */
    protected const STAFF_PERMISSIONS = ['user:view', 'user:create', 'user:edit', 'user:delete'];

    /**
     * The website every office shares, as rows of the permission grid. The
     * office's own rows come from its books (see permissionRows()).
     */
    public const WEBSITE_PERMISSIONS = [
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
        // The owner's say on correcting an issued sales or purchase bill.
        'approve' => 'Approve corrections',
    ];

    /**
     * The grid's sections in the order of the menu: each menu group with the
     * parts of the books under it. A part not listed falls under Settings.
     */
    public const PERMISSION_MENU = [
        'Business Operations' => ['accounts', 'pos', 'income', 'expense', 'returns', 'stock', 'items', 'customers', 'payees'],
        'Daily Transactions' => ['cash', 'receivables', 'vouchers'],
        'Office Management' => ['members', 'dues', 'labour', 'minutes', 'letters', 'agreements', 'budgets', 'plans', 'assets', 'advances', 'registers', 'funds', 'writing'],
        'Reports' => ['reports', 'ledger'],
        'Settings' => ['settings', 'audit'],
    ];

    /**
     * The grid's rows for $office: section => [group => label]. Its books
     * menu by menu — only the parts it has switched on — then, at the
     * bottom and for a super admin, the website parts the office has on.
     */
    public static function permissionRows(?Office $office, $withWebsite = true)
    {
        $books = Permissions::groupsFor($office)->map(fn ($group) => $group[0]);
        $rows = [];
        foreach (self::PERMISSION_MENU as $section => $keys) {
            $rows[$section] = $books->only($keys)->sortBy(fn ($label, $key) => array_search($key, $keys))->all();
        }
        $rows['Settings'] += $books->except(array_merge(...array_values(self::PERMISSION_MENU)))->all();
        $rows = array_filter($rows);

        if ($withWebsite) {
            // Website parts follow the office's website modules; the site
            // settings are everyone's, so never an office login's.
            $website = collect(self::WEBSITE_PERMISSIONS['Website — shared by all offices'])
                ->filter(fn ($label, $key) => ! $office
                    ? true
                    : isset(Office::WEBSITE_MODULES[$key]) && $office->hasModule(Office::WEBSITE_MODULES[$key]))
                ->all();
            if ($website) {
                $rows['Website — shared by all offices'] = $website;
            }
        }

        return $rows;
    }

    /** The office's own admins: the logins that run its staff logins. */
    public static function officeAdmins(Office $office)
    {
        return User::where('office_id', $office->id)->where('is_office_admin', true)->get();
    }

    /** Everything an office admin gets: every part of its books, and its staff. */
    public static function adminPermissions(?Office $office)
    {
        // The books and the office's staff. The shared website is never an
        // office admin's: the super admin ticks it for a login by hand.
        return Permissions::groupsFor($office)
            ->flatMap(fn ($group, $key) => collect($group[2])->map(fn ($action) => "{$key}:{$action}"))
            ->values();
    }

    public function index(Request $request)
    {
        $this->allow();

        $search = trim((string) $request->query('q'));

        // ?type=<id> lists one kind of business. With no type, search or
        // filter there is no list of everything: businesses are picked by type.
        $typeKey = (string) $request->query('type', '');
        $type = ctype_digit($typeKey) ? BusinessType::findOrFail($typeKey) : null;
        if (! $type && ! $request->filled('q') && ! $request->filled('state')) {
            return redirect()->route('business-types.index');
        }

        $offices = Office::with(['subscriptions.creator', 'type'])->withCount([
                'users',
                'invoices' => fn ($q) => $q->withoutGlobalScope('office'),
            ])
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->when($type, fn ($q) => $q->where('business_type_id', $type->id))
            ->when($request->query('state'), function ($q, $state) {
                $soon = today()->addDays(Office::EXPIRY_WARNING_DAYS);
                match ($state) {
                    'active' => $q->where('status', 1),
                    'inactive' => $q->where('status', 0),
                    'subscribed' => $q->where('expires_on', '>', $soon),
                    'soon' => $q->whereBetween('expires_on', [today(), $soon]),
                    'expired' => $q->where('expires_on', '<', today()),
                    'none' => $q->whereNull('expires_on'),
                    default => null,
                };
            })
            ->orderBy('name')
            ->paginate(25)->withQueryString();

        return view('offices.index', [
            'offices' => $offices,
            'currentId' => Office::currentId(),
            'type' => $type,
            'typeKey' => $typeKey,
        ]);
    }

    /** ?type=<id> starts the business under that type, with its modules ticked. */
    public function create(Request $request)
    {
        $this->allow();

        $office = new Office(['status' => true, 'business_type_id' => BusinessType::find($request->query('type'))?->id]);

        return view('offices.form', ['office' => $office, 'types' => BusinessType::ordered()->get(), 'settings' => new InvoiceSetting]);
    }

    public function store(Request $request)
    {
        $this->allow();

        $data = $this->validated($request);
        $bill = $request->validate(SettingController::rulesForClient());
        $admin = $request->validate([
            'admin_name' => 'required|string|max:255',
            'admin_email' => 'required|email|max:255|unique:users,email',
            'admin_phone' => 'required|integer|unique:users,phone',
            'admin_password' => 'required|string|min:6',
        ]);
        $sub = $request->validate([
            'sub_plan' => 'nullable|string|max:255',
            'sub_months' => 'nullable|integer|min:1|max:120',
            'sub_amount' => 'nullable|numeric|min:0',
        ]);

        $office = DB::transaction(function () use ($data, $admin, $sub, $bill, $request) {
            $office = Office::create($data);

            if (filled($sub['sub_months'] ?? null)) {
                $office->subscriptions()->create([
                    'plan' => $sub['sub_plan'] ?? null,
                    'starts_on' => today(),
                    'expires_on' => today()->addMonthsNoOverflow((int) $sub['sub_months'])->subDay(),
                    'amount' => $sub['sub_amount'] ?? 0,
                    'created_by' => Auth::id(),
                ]);
            }

            $user = User::create([
                'name' => $admin['admin_name'],
                'email' => $admin['admin_email'],
                'phone' => $admin['admin_phone'],
                'password' => bcrypt($admin['admin_password']),
                'role' => 2,
                'status' => 1,
            ]);
            // Not mass assignable: an employee form must never move a login
            // into another office, or make itself its admin.
            $user->office_id = $office->id;
            $user->is_office_admin = true;
            $user->save();

            $user->syncPermissions(Permission::whereIn('name', self::adminPermissions($office))->get());

            $this->saveBillSettings($office, $bill, $request);
            $this->saveBanners($office, $request);
            $this->saveLetterhead($office, $request);

            return $office;
        });

        return redirect()->route('offices.index', array_filter(['type' => $office->business_type_id]))->with([
            'alert-type' => 'success',
            'message' => __(':name added', ['name' => $office->name]),
        ]);
    }

    public function edit(Office $office)
    {
        $this->allow();

        return view('offices.form', [
            'office' => $office,
            'admins' => self::officeAdmins($office),
            'types' => BusinessType::ordered()->get(),
            'subscriptions' => $office->subscriptions()->with('creator')->get(),
            'settings' => Office::within($office, fn () => InvoiceSetting::current()),
        ]);
    }

    /** A paid period for the office. The office's expiry follows. */
    public function storeSubscription(Request $request, Office $office)
    {
        $this->allow();

        $data = $this->subscriptionData($request);
        if ($data instanceof \Illuminate\Http\RedirectResponse) {
            return $data;
        }
        $office->subscriptions()->create($data + ['created_by' => Auth::id()]);

        return back()->with([
            'alert-type' => 'success',
            'message' => __('Subscription added. :name now expires on :date', ['name' => $office->name, 'date' => bs_date($office->fresh()->expires_on)]),
        ]);
    }

    public function updateSubscription(Request $request, Office $office, OfficeSubscription $subscription)
    {
        $this->allow();
        abort_unless($subscription->office_id === $office->id, 404);

        $data = $this->subscriptionData($request);
        if ($data instanceof \Illuminate\Http\RedirectResponse) {
            return $data;
        }
        $subscription->update($data);

        return back()->with([
            'alert-type' => 'success',
            'message' => __('Subscription saved. :name now expires on :date', ['name' => $office->name, 'date' => bs_date($office->fresh()->expires_on)]),
        ]);
    }

    /**
     * A subscription from its form: a start date and either a number of
     * months or an expiry picked by hand. Back with an error when the
     * expiry falls before the start.
     */
    protected function subscriptionData(Request $request)
    {
        $data = $request->validate([
            'plan' => 'nullable|string|max:255',
            'starts_on' => 'required|date',
            'months' => 'nullable|required_without:expires_on|integer|min:1|max:120',
            'expires_on' => 'nullable|required_without:months|date',
            'amount' => 'nullable|numeric|min:0',
            'note' => 'nullable|string|max:255',
        ]);

        // A period picked wins; the date box counts only when none is.
        $starts = \Carbon\Carbon::parse($data['starts_on'])->startOfDay();
        $expires = filled($data['months'] ?? null)
            ? $starts->copy()->addMonthsNoOverflow((int) $data['months'])->subDay()
            : \Carbon\Carbon::parse($data['expires_on'])->startOfDay();

        if ($expires->lt($starts)) {
            return back()->withInput()->withErrors(['expires_on' => __('The expiry date must be on or after the start date.')]);
        }

        return [
            'plan' => $data['plan'] ?? null,
            'starts_on' => $starts,
            'expires_on' => $expires,
            'amount' => $data['amount'] ?? 0,
            'note' => $data['note'] ?? null,
        ];
    }

    public function destroySubscription(Office $office, OfficeSubscription $subscription)
    {
        $this->allow();
        abort_unless($subscription->office_id === $office->id, 404);

        $subscription->delete();

        return back()->with([
            'alert-type' => 'success',
            'message' => __('Subscription removed'),
        ]);
    }

    /**
     * The office's admin login from the office screen: its details and
     * password, or a new admin when it has none.
     */
    public function saveAdmin(Request $request, Office $office)
    {
        $this->allow();

        $admin = $request->filled('admin_id')
            ? User::where('office_id', $office->id)->where('is_office_admin', true)->findOrFail($request->input('admin_id'))
            : null;

        $data = $request->validate([
            'admin_name' => 'required|string|max:255',
            'admin_email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($admin?->id)],
            'admin_phone' => ['required', 'integer', Rule::unique('users', 'phone')->ignore($admin?->id)],
            'admin_password' => [$admin ? 'nullable' : 'required', 'string', 'min:6'],
        ]);

        $user = $admin ?? new User(['role' => 2, 'status' => 1]);
        $user->fill(['name' => $data['admin_name'], 'email' => $data['admin_email'], 'phone' => $data['admin_phone']]);
        if (! empty($data['admin_password'])) {
            $user->password = bcrypt($data['admin_password']);
        }
        if ($admin) {
            $user->status = $request->boolean('admin_status');
        } else {
            $user->role = 2;
            $user->status = 1;
        }
        $user->office_id = $office->id;
        $user->is_office_admin = true;
        $user->save();

        return back()->with(['alert-type' => 'success', 'message' => __(':name saved', ['name' => $user->name])]);
    }

    public function update(Request $request, Office $office)
    {
        $this->allow();

        $before = self::adminPermissions($office);
        $data = $this->validated($request);
        $bill = $request->validate(SettingController::rulesForClient());
        $office->update($data);
        $this->saveBillSettings($office, $bill, $request);
        $this->saveBanners($office, $request);
        $this->saveLetterhead($office, $request);

        // A part switched on now is the office admins' to run, as the parts
        // they got when the office was made: give them its permissions. Staff
        // logins get it only when an admin ticks it for them.
        $added = self::adminPermissions($office->fresh())->diff($before)->values();
        $admins = $added->isNotEmpty() ? self::officeAdmins($office) : collect();
        foreach ($admins as $admin) {
            $admin->givePermissionTo(Permission::whereIn('name', $added)->get());
        }

        return redirect()->route('offices.index', array_filter(['type' => $office->business_type_id]))->with([
            'alert-type' => 'success',
            'message' => $admins->isNotEmpty()
                ? __(':name saved. Its admin can now use the parts switched on.', ['name' => $office->name])
                : __(':name saved', ['name' => $office->name]),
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
        // Its logins go with it, so none of them can sign in.
        User::where('office_id', $office->id)->get()->each->delete();
        $office->delete();

        return back()->with(['alert-type' => 'success', 'message' => __(':name deleted', ['name' => $office->name])]);
    }

    /** Works in this office's books until another is opened. */
    public function open(Office $office)
    {
        $this->allow();

        session(['office_id' => $office->id]);

        return redirect()->route('dashboard')->with([
            'alert-type' => 'success',
            'message' => __('Now working in :name', ['name' => $office->name]),
        ]);
    }

    public function leave()
    {
        $this->allow();

        session()->forget('office_id');

        return redirect()->route('business-types.index');
    }

    /**
     * The office's logins, and a form to add one to it. A super admin sees
     * any office's; an office's own admin sees theirs, and hands out only
     * what they hold themselves — never the shared website.
     */
    public function users(Office $office)
    {
        $this->allowStaff($office, 'view');

        $users = $office->users()->with(['permissions', 'categories.parent.parent.parent'])->orderBy('name')->get();
        $super = Auth::user()->isSuperAdmin();

        return view('offices.users', [
            'office' => $office,
            'users' => $users,
            'super' => $super,
            'existing' => $this->grantable(),
            'rows' => self::permissionRows($office, $super),
        ]);
    }

    public function storeUser(Request $request, Office $office)
    {
        $this->allowStaff($office, 'create');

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
        $user->is_office_admin = Auth::user()->isSuperAdmin() && $request->boolean('is_office_admin');
        $user->save();
        $user->syncPermissions($this->granted($data, $office));
        return back()->with(['alert-type' => 'success', 'message' => __(':name added', ['name' => $user->name])]);
    }

    /**
     * Name, contact, password (when typed), on/off and permissions. What the
     * editor cannot hand out stays as it was; an office admin's own login
     * keeps its permissions and stays on, so nobody locks themselves out.
     */
    public function updateUser(Request $request, Office $office, User $user)
    {
        $this->allowStaff($office, 'edit');
        abort_unless($user->office_id === $office->id, 404);
        $self = $user->id === Auth::id() && ! Auth::user()->isSuperAdmin();

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['required', 'integer', Rule::unique('users', 'phone')->ignore($user->id)],
            'password' => 'nullable|string|min:6',
            'permissions' => 'nullable|array',
        ]);

        // Only the service provider makes or unmakes an office admin.
        if (Auth::user()->isSuperAdmin()) {
            $user->is_office_admin = $request->boolean('is_office_admin');
        }

        $user->update([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'status' => $self ? $user->status : $request->boolean('status'),
        ]);
        if (! empty($data['password'])) {
            $user->password = bcrypt($data['password']);
            $user->save();
        }

        if (! $self) {
            $user->syncPermissions(
                $user->getPermissionNames()->diff($this->offered($office))
                    ->merge($this->granted($data, $office)->pluck('name'))
                    ->unique()->values()->all()
            );
        }
        return back()->with(['alert-type' => 'success', 'message' => __(':name saved', ['name' => $user->name])]);
    }

    public function destroyUser(Office $office, User $user)
    {
        $this->allowStaff($office, 'delete');
        abort_unless($user->office_id === $office->id, 404);

        if ($user->id === Auth::id()) {
            return back()->with(['alert-type' => 'error', 'message' => __('You cannot remove your own login.')]);
        }

        $user->delete();

        return back()->with(['alert-type' => 'success', 'message' => __(':name deleted', ['name' => $user->name])]);
    }

    /**
     * The ticked permissions that the grid offers and that exist. Nothing
     * outside the grid — "do anything" above all — can be handed out here.
     */
    protected function granted(array $data, Office $office)
    {
        return Permission::whereIn('name', $this->offered($office)->intersect((array) ($data['permissions'] ?? [])))->get();
    }

    /** The boxes on the signed-in admin's grid for $office: its rows, as far as they may hand them out. */
    protected function offered(Office $office)
    {
        return collect(self::permissionRows($office, Auth::user()->isSuperAdmin()))->flatMap(fn ($rows) => array_keys($rows))
            ->crossJoin(array_keys(self::PERMISSION_ACTIONS))
            ->map(fn ($pair) => implode(':', $pair))
            ->intersect($this->grantable())
            ->values();
    }

    /** What the signed-in admin may hand out: anything for a super admin, else what they hold. */
    protected function grantable()
    {
        $me = Auth::user();

        if ($me->isSuperAdmin()) {
            return Permission::pluck('name');
        }

        // An office admin hands out anything their office has.
        return $me->getAllPermissions()->pluck('name')
            ->merge($me->is_office_admin && $me->homeOffice() ? self::adminPermissions($me->homeOffice()) : [])
            ->unique()->values();
    }

    protected function allow()
    {
        if (! Auth::user()->isSuperAdmin()) {
            abort(403);
        }
    }

    /** A super admin, or someone from this office allowed to $action its staff. */
    /** An office's logins are looked after by the super admin alone. */
    protected function allowStaff(Office $office, $action)
    {
        abort_unless(Auth::user()->isSuperAdmin(), 403);
    }

    /** The client's business details and bill settings, as the super admin confirmed them. */
    protected function saveBillSettings(Office $office, array $bill, Request $request)
    {
        if (! $bill && ! $request->hasFile('logo') && ! $request->boolean('remove_logo')) {
            return;
        }
        Office::within($office, function () use ($office, $bill, $request) {
            $settings = InvoiceSetting::current();
            $business = collect($bill)->only(array_keys(SettingController::RULES['business']))->all()
                + ['business_name' => $office->name, 'address' => $office->address, 'phone' => $office->phone, 'email' => $office->email];
            $invoice = collect($bill)->only(array_keys(SettingController::RULES['invoice']))->all();
            SettingController::save($settings, $business, $invoice, $request);
        });
    }

    /** How many photos the POS banner takes. */
    public const POS_BANNERS = 3;

    /**
     * The photos over the client's POS counter. Only the super admin sets
     * them, here; slot by slot a new upload replaces the old photo and a
     * ticked "remove" drops it. None left: the counter shows its maroon design.
     */
    protected function saveBanners(Office $office, Request $request)
    {
        $request->validate([
            'pos_banners' => 'nullable|array|max:'.self::POS_BANNERS,
            'pos_banners.*' => 'nullable|image|max:2048',
            'remove_pos_banners' => 'nullable|array',
        ]);

        $old = array_values(array_pad((array) ($office->pos_banners ?? []), self::POS_BANNERS, null));
        $remove = array_map('intval', (array) $request->input('remove_pos_banners', []));
        $paths = $old;
        for ($slot = 0; $slot < self::POS_BANNERS; $slot++) {
            $file = $request->file('pos_banners.'.$slot);
            if (! $file && ! in_array($slot, $remove, true)) {
                continue;
            }
            if ($old[$slot] && Storage::disk('public')->exists($old[$slot])) {
                Storage::disk('public')->delete($old[$slot]);
            }
            $paths[$slot] = $file ? $file->store('uploads', 'public') : null;
        }

        $paths = array_values(array_filter($paths));
        if ($paths !== array_values(array_filter($old))) {
            $office->pos_banners = $paths ?: null;
            $office->save();
        }
    }

    /**
     * Document writing's letterhead (कागजात लेखन / प्रिन्ट): a designed header
     * image (PNG / JPG / WebP, 800 KB at most) printed in place of the name
     * and address, and a footer line. Set here by the super admin only.
     */
    protected function saveLetterhead(Office $office, Request $request)
    {
        $request->validate([
            'letterhead_image' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:800',
            'letterhead_footer' => 'nullable|string|max:500',
        ], ['letterhead_image.max' => 'तयार लेटरहेड ८०० KB भन्दा ठूलो भयो। / The designed letterhead may be 800 KB at most.']);
        if (! $request->hasAny(['letterhead_footer', 'remove_letterhead_image']) && ! $request->hasFile('letterhead_image')) {
            return;
        }
        if ($request->hasFile('letterhead_image') || $request->boolean('remove_letterhead_image')) {
            if ($office->letterhead_image && Storage::disk('public')->exists($office->letterhead_image)) {
                Storage::disk('public')->delete($office->letterhead_image);
            }
            $office->letterhead_image = $request->hasFile('letterhead_image') ? $request->file('letterhead_image')->store('uploads', 'public') : null;
        }
        if ($request->has('letterhead_footer')) {
            $office->letterhead_footer = $request->input('letterhead_footer') ?: null;
        }
        $office->save();
    }

    protected function validated(Request $request)
    {
        $data = $request->validate([
            'business_type_id' => 'nullable|integer|exists:business_types,id',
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
