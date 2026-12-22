<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Identity\PendingAdmin;
use App\Models\Admin;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorController extends Controller
{
    public function show(PendingAdmin $pending, Google2FA $google2fa): View|RedirectResponse
    {
        $admin = $pending->get();

        if ($admin === null) {
            return to_route('admin.login');
        }

        if ($admin->hasTwoFactor()) {
            return view('admin.two-factor', ['qr' => null, 'secret' => null]);
        }

        if ($admin->two_factor_secret === null) {
            Admin::whereKey($admin->id)
                ->whereNull('two_factor_secret')
                ->whereNull('two_factor_confirmed_at')
                ->update(['two_factor_secret' => Crypt::encryptString($google2fa->generateSecretKey())]);
            $admin->refresh();
        }

        if ($admin->hasTwoFactor()) {
            return view('admin.two-factor', ['qr' => null, 'secret' => null]);
        }

        $otpauth = $google2fa->getQRCodeUrl(config('app.name'), $admin->email, $admin->two_factor_secret);
        $qr = (new Writer(new ImageRenderer(new RendererStyle(200), new SvgImageBackEnd)))->writeString($otpauth);

        return view('admin.two-factor', ['qr' => $qr, 'secret' => $admin->two_factor_secret]);
    }

    public function store(Request $request, PendingAdmin $pending, Google2FA $google2fa): RedirectResponse
    {
        $admin = $pending->get();

        if ($admin === null) {
            return to_route('admin.login');
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $key = 'admin-two-factor:'.$admin->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }

        $counter = $admin->two_factor_secret === null
            ? false
            : $google2fa->verifyKeyNewer($admin->two_factor_secret, preg_replace('/\s+/', '', $data['code']), $admin->two_factor_last_counter ?? 0);

        $accepted = is_int($counter) && Admin::whereKey($admin->id)
            ->where(fn ($query) => $query->whereNull('two_factor_last_counter')->orWhere('two_factor_last_counter', '<', $counter))
            ->update([
                'two_factor_last_counter' => $counter,
                'two_factor_confirmed_at' => $admin->two_factor_confirmed_at ?? now(),
            ]) === 1;

        if (! $accepted) {
            RateLimiter::hit($key);

            throw ValidationException::withMessages(['code' => 'That code is not right, or has already been used.']);
        }

        RateLimiter::clear($key);
        $pending->forget();
        Auth::guard('admin')->login($admin);
        $request->session()->regenerate();

        return redirect()->intended(route('admin.clients.index'));
    }
}
