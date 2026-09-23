<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MemberAuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.member-login');
    }

    public function showRegister(): View
    {
        return view('auth.member-register');
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
            ],

            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email',
            ],

            'password' => [
                'required',
                'confirmed',
                Password::min(8),
            ],
        ]);

        $user = DB::transaction(function () use ($data): User {

            $user = User::create([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
                'status' => 'active',
                'last_login_at' => now(),
            ]);

            $user->profile()->create([
                'display_name' => $data['name'],
            ]);

            return $user;
        });

        Auth::guard('web')->login($user);

        $request->session()->regenerate();

        return redirect()->route('member.dashboard');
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

        $success = Auth::guard('web')->attempt(
            $credentials,
            $request->boolean('remember')
        );

        if (! $success) {

            RateLimiter::hit(
                $throttleKey,
                60
            );

            throw ValidationException::withMessages([
                'email' => '帳號、密碼錯誤或帳號尚未啟用。',
            ]);
        }

        RateLimiter::clear(
            $throttleKey
        );

        $request->session()->regenerate();

        Auth::guard('web')->user()->update([
            'last_login_at' => now(),
        ]);

        return redirect()->intended(
            route('member.dashboard')
        );
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('member.login');
    }

    private function throttleKey(
        string $email,
        Request $request
    ): string {
        return 'member-login:'
            . Str::lower($email)
            . '|'
            . $request->ip();
    }
}
