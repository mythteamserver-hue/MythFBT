<?php

namespace App\Http\Middleware;

use App\Services\Forum\ForumInstaller;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireForumInstallation
{
    public function __construct(private readonly ForumInstaller $installer) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('forum.install.*') && $this->installer->pending()) {
            return redirect()->route('forum.install.show');
        }

        return $next($request);
    }
}
