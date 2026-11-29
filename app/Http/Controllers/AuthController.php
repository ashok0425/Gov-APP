<?php

namespace App\Http\Controllers;


use App\Models\Admin;
use App\Models\Order;
use App\Models\User;
use Hash;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function index()
    {
        return view('login')->with('message', 'error');
    }

    /**
     * The one dashboard: the office's books for a login that keeps them,
     * and the website's posts for a login that may post.
     */
    public function dashboard(Request $request)
    {
        $user = Auth::user();
        $office = \App\Models\Office::current();

        $accounts = $office && $user->can('accounts:view') && ($office->status || $user->isSuperAdmin())
            ? app(\App\Http\Controllers\Accounts\DashboardController::class)->data($request)
            : null;

        return view('dashboard', [
            'office' => $office,
            'accounts' => $accounts,
            'showPosts' => $user->canAny(['post:view', 'post:create', 'post:edit', 'post:delete']) && \Illuminate\Support\Facades\Schema::hasTable('blogs'),
            'platform' => $user->isSuperAdmin() && ! $office ? $this->platform() : null,
        ]);
    }

    /** The whole service at a glance, for the super admin: businesses, logins, subscriptions. */
    protected function platform()
    {
        $Office = \App\Models\Office::class;
        $soon = today()->addDays($Office::EXPIRY_WARNING_DAYS);
        $staff = User::whereNotNull('office_id');
        $monthStart = \App\Support\Bs::startOfMonth(today());
        $subs = \App\Models\OfficeSubscription::query();

        return [
            'offices' => $Office::count(),
            'activeOffices' => $Office::where('status', 1)->count(),
            'inactiveOffices' => $Office::where('status', 0)->count(),
            'newOffices' => $Office::where('created_at', '>=', $monthStart)->count(),
            'employees' => (clone $staff)->count(),
            'activeEmployees' => (clone $staff)->where('status', 1)->count(),
            'officeAdmins' => (clone $staff)->where('is_office_admin', true)->count(),
            'subscribed' => $Office::where('expires_on', '>', $soon)->count(),
            'expiringSoon' => $Office::whereBetween('expires_on', [today(), $soon])->count(),
            'expired' => $Office::where('expires_on', '<', today())->count(),
            'unsubscribed' => $Office::whereNull('expires_on')->count(),
            'incomeMonth' => (float) (clone $subs)->where('created_at', '>=', $monthStart)->sum('amount'),
            'incomeTotal' => (float) (clone $subs)->sum('amount'),
            'entries' => \App\Models\Invoice::withoutGlobalScope('office')->count(),
            'expiringList' => $Office::whereNotNull('expires_on')->where('expires_on', '<=', $soon)
                ->orderBy('expires_on')->limit(8)->get(),
            'latestOffices' => $Office::withCount('users')->latest()->limit(6)->get(),
        ] + $this->platformMore();
    }

    /**
     * What the Nepal Connect platform dashboard adds: which service each
     * organization takes (the institutional digital system — the website —
     * and/or the accounting system), growth over the last six BS months,
     * posts, organization types, and subscription income by service. All of
     * it counted from the records; nothing estimated.
     */
    protected function platformMore()
    {
        $Office = \App\Models\Office::class;
        $websiteModules = array_values(array_unique($Office::WEBSITE_MODULES));
        $offices = $Office::with('type')->withCount('users')->latest()->get();

        $service = function ($office) use ($websiteModules) {
            $modules = collect($office->modules ?? []);
            $digital = $modules->intersect($websiteModules)->isNotEmpty();
            $accounting = $modules->diff($websiteModules)->isNotEmpty();

            return $digital && $accounting ? 'both' : ($digital ? 'digital' : ($accounting ? 'accounting' : 'none'));
        };
        $services = $offices->mapWithKeys(fn ($o) => [$o->id => $service($o)]);

        // The last six BS months, oldest first: organizations and logins added in each.
        $growth = collect(range(5, 0))->map(function ($back) {
            $start = \App\Support\Bs::startOfMonth(\App\Support\Bs::addMonths(today(), -$back));
            $end = \App\Support\Bs::endOfMonth($start)->endOfDay();

            return [
                'label' => \App\Support\Bs::monthLabel($start),
                'offices' => \App\Models\Office::whereBetween('created_at', [$start, $end])->count(),
                'users' => User::whereBetween('created_at', [$start, $end])->count(),
            ];
        })->values();

        $revenue = ['digital' => 0.0, 'accounting' => 0.0, 'both' => 0.0, 'none' => 0.0];
        foreach (\App\Models\OfficeSubscription::selectRaw('office_id, SUM(amount) as total')->groupBy('office_id')->get() as $row) {
            $revenue[$services[$row->office_id] ?? 'none'] += (float) $row->total;
        }

        $digitalIds = $services->filter(fn ($s) => in_array($s, ['digital', 'both'], true))->keys();
        $blogs = \Illuminate\Support\Facades\Schema::hasTable('blogs');

        return [
            'serviceCounts' => collect(['digital', 'accounting', 'both', 'none'])->mapWithKeys(fn ($k) => [$k => $services->filter(fn ($s) => $s === $k)->count()])->all(),
            'digitalUsers' => User::whereIn('office_id', $digitalIds)->count(),
            'posts' => $blogs ? \App\Models\Blog::count() : 0,
            'publishedPosts' => $blogs ? \App\Models\Blog::where('status', 1)->count() : 0,
            'growth' => $growth,
            'types' => $offices->groupBy(fn ($o) => $o->type?->name ?? __('Other'))->map->count()->sortDesc()->all(),
            'revenueByService' => $revenue,
            'allOffices' => $offices->map(fn ($o) => [
                'id' => $o->id, 'name' => $o->name, 'date' => bs_date($o->created_at), 'service' => $services[$o->id],
                'status' => (bool) $o->status, 'users' => $o->users_count, 'type' => $o->type?->name,
                'edit' => route('offices.edit', $o), 'open' => route('offices.open', $o),
            ])->values(),
        ];
    }

    public function profile()
    {
        $user = Auth::user();
        $office = $user->isSuperAdmin() ? \App\Models\Office::current() : $user->homeOffice();

        return view('profile', [
            'user' => $user,
            'office' => $office,
            'subscriptions' => $office ? $office->subscriptions()->limit(5)->get() : collect(),
        ]);
    }

    public function store(Request $request)
    {

        $request->validate([
            'email' => 'required|string|max:255',
            'password' => 'required',
        ]);
        // The one box takes the email or the phone number the account was made with.
        $login = trim($request->input('email'));
        $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        if (! Auth::attempt([$field => $login, 'password' => $request->input('password')], $request->filled('remember'))) {
            $notification = [
                'message' => __('Invalid username or password'),
                'alert-type' => 'error',
            ];
            return redirect('/login')->with($notification)->withInput($request->only('email', 'remember'));
        }

        if(!Auth::user()->status){
            $notification = [
                'message' => __('Your account has been block.Please contact administration'),
                'alert-type' => 'error',
            ];
          Auth::logout();
            return redirect('/login')->with($notification);
        }

        return redirect()->route('dashboard');
    }

    public function update(Request $request)
    {
        $admin = User::find(Auth::user()->id);
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', \Illuminate\Validation\Rule::unique('users', 'email')->ignore($admin->id)],
            'phone' => ['nullable', 'string', 'max:20', \Illuminate\Validation\Rule::unique('users', 'phone')->ignore($admin->id)],
            'file' => 'nullable|image|max:2048',
        ]);

        // A new photo only when one is picked; otherwise the old one stays.
        $path = $request->file('file')?->store('uploads', 'public') ?? $admin->profile_photo_path;
        $admin->email = $request->email;
        $admin->name = $request->name;
        if ($request->filled('phone')) {
            $admin->phone = $request->phone;
        }
        $admin->profile_photo_path = $path;
        $admin->save();
        $notification = [
            'alert-type' => 'success',
            'message' => __('Profile updated'),

        ];

        return redirect()->back()->with($notification);

    }

    public function changePassword(Request $request)
    {
        $request->validate([
            'newpassword' => 'required|min:8|max:16',
            'confirmpassword' => 'required|min:8|max:16',

        ]);

        if (Hash::check($request->currentpassword, Auth::user()->password)) {
            if ($request->newpassword === $request->confirmpassword) {
                $admin = User::find(Auth::user()->id);
                $admin->password = Hash::make($request->newpassword);
                $admin->save();
                session()->flush();
                $notification = [
                    'alert-type' => 'success',
                    'message' => __('Password updated'),

                ];

                return redirect()->back()->with($notification);

            } else {
                $notification = [
                    'alert-type' => 'error',
                    'message' => __('Password not match'),

                ];

                return redirect()->back()->with($notification);
            }
        } else {
            $notification = [
                'alert-type' => 'error',
                'message' => __('Inccorect Password'),

            ];

            return redirect()->back()->with($notification);
        }

    }

    public function logout()
    {
        // The panel signs in on the web guard; logging out only the admin
        // guard and flushing left a session the next login could not use.
        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();
        $notification = [
            'alert-type' => 'success',
            'message' => __('successfully logout !'),

        ];

        return redirect()->route('login')->with($notification);

    }
}
