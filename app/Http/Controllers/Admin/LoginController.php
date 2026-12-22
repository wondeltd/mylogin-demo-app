<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Identity\PendingAdmin;
use App\Models\Admin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View|RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            return to_route('admin.clients.index');
        }

        return view('admin.login');
    }

    public function store(Request $request, PendingAdmin $pending): RedirectResponse
    {
        $data = $request->validate([
            'email'    => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'admin-login:'.Str::lower($data['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }

        $admin = Admin::where('email', $data['email'])->whereNotNull('password')->first();

        if ($admin === null || ! Hash::check($data['password'], $admin->password)) {
            RateLimiter::hit($key);

            throw ValidationException::withMessages(['email' => 'That email and password do not match an admin.']);
        }

        RateLimiter::clear($key);
        $pending->remember($admin);

        return to_route('admin.two-factor');
    }

    public function destroy(Request $request, PendingAdmin $pending): RedirectResponse
    {
        $pending->forget();
        Auth::guard('admin')->logout();
        $request->session()->regenerateToken();

        return to_route('admin.login');
    }
}
