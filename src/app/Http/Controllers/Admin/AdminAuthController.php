<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminAuthController extends Controller
{
    public function showLogin(): View
    {
        return view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => [
                'required',
                'email',
            ],

            'password' => [
                'required',
                'string',
            ],
        ]);

        $email = mb_strtolower(
            $credentials['email']
        );

        $throttleKey = $this->throttleKey(
            $email,
            $request
        );

        if (
            RateLimiter::tooManyAttempts(
                $throttleKey,
                5
            )
        ) {
            $seconds = RateLimiter::availableIn(
                $throttleKey
            );

            throw ValidationException::withMessages([
                'email' => "登入失敗次數過多，請 {$seconds} 秒後再試。",
            ]);
        }

        $credentials['email'] = $email;
        $credentials['status'] = 'active';

        $success = Auth::guard('admin')->attempt(
            $credentials,
            false
        );

        if (! $success) {

            RateLimiter::hit(
                $throttleKey,
                300
            );

            throw ValidationException::withMessages([
                'email' => '管理員帳號或密碼錯誤。',
            ]);
        }

        RateLimiter::clear(
            $throttleKey
        );

        $request->session()->regenerate();

        Auth::guard('admin')->user()->update([
            'last_login_at' => now(),
        ]);

        return redirect()->intended(
            route('admin.dashboard')
        );
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function throttleKey(
        string $email,
        Request $request
    ): string {
        return 'admin-login:'
            . Str::lower($email)
            . '|'
            . $request->ip();
    }
}
