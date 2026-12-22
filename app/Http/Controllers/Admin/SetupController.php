<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Identity\PendingAdmin;
use App\Models\Admin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class SetupController extends Controller
{
    public function show(Request $request, Admin $admin): View
    {
        abort_if($admin->hasFinishedSetup(), 404);

        return view('admin.setup', ['action' => $request->fullUrl()]);
    }

    public function store(Request $request, Admin $admin, PendingAdmin $pending): RedirectResponse
    {
        abort_if($admin->hasFinishedSetup(), 404);

        $data = $request->validate([
            'email'    => ['required', 'string', 'email', 'max:255', Rule::unique('admins', 'email')],
            'password' => ['required', 'string', Password::min(12), 'confirmed'],
        ]);

        $claimed = Admin::whereKey($admin->id)
            ->whereNull('password')
            ->update(['email' => $data['email'], 'password' => Hash::make($data['password'])]);

        abort_if($claimed === 0, 404);

        $pending->remember($admin->refresh());

        return to_route('admin.two-factor');
    }
}
