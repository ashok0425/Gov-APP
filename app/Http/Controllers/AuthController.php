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
        ]);
    }

    public function profile()
    {
        return view('profile');
    }

    public function store(Request $request)
    {

        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);
        if (! Auth::attempt($request->only('email', 'password'), $request->filled('remember'))) {
            $notification = [
                'message' => __('Invalid username or password'),
                'alert-type' => 'error',
            ];
            return redirect('/login')->with($notification);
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
        $request->validate([
            'email' => 'email|required',
            'name' => 'required',
        ]);

        $admin = User::find(Auth::user()->id);
        $path = $request->file('file')?->store('uploads', 'public') ?? $admin->profile_phot_path;
        $admin->email = $request->email;
        $admin->name = $request->name;
        $admin->profile_photo_path=$path;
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
