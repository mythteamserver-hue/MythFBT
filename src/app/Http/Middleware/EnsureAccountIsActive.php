<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(
        Request $request,
        Closure $next,
        string $guard
    ): Response|RedirectResponse {

        $auth = Auth::guard($guard);

        if ($auth->check()) {

            $user = $auth->user();

            if (($user->status ?? null) !== 'active') {

                $auth->logout();

                $request->session()->invalidate();
                $request->session()->regenerateToken();

                $route = $guard === 'admin'
                    ? 'admin.login'
                    : 'member.login';

                return redirect()
                    ->route($route)
                    ->withErrors([
                        'email' => '此帳號目前無法使用，請聯絡系統管理員。',
                    ]);
            }
        }

        return $next($request);
    }
}
