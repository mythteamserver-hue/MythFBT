<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Plugins\ForumPlugin;
use B2BMarket\ForumCore\Plugins\PluginAccess;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use B2BMarket\ForumCore\Plugins\PluginRoutes;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Response;

class PluginRouteMiddleware
{
    public function handle(Request $request, Closure $next, string $id, string $key): Response
    {
        [$plugin] = app(PluginRegistry::class)->enabledPlugin($id, ForumPlugin::class) ?? abort(404);
        $definition = app(PluginRoutes::class)->definitions($plugin)[$key] ?? abort(404);
        $audience = $definition['audience'];
        $prefix = $audience === 'public' ? '' : $audience.'/';
        $uri = $prefix.'extensions/'.$id.($definition['path'] === '' ? '' : '/'.$definition['path']);
        $method = $request->isMethod('HEAD') ? 'GET' : $request->method();
        abort_unless(ltrim($request->route()->uri(), '/') === $uri
            && ltrim($request->route()->getAction('controller'), '\\') === ltrim($definition['action'][0].'@'.$definition['action'][1], '\\')
            && in_array($method, $definition['methods'], true), 404);
        $middleware = $audience === 'public' ? [] : array_values(array_filter(config('forum.'.$audience.'_middleware'), fn ($item) => $item !== 'web'));

        return app(Pipeline::class)->send($request)->through(app(Router::class)->resolveMiddleware($middleware, [SubstituteBindings::class]))->then(function (Request $request) use ($next, $id, $definition, $audience): Response {
            if ($audience !== 'public') {
                $access = app(ForumAccess::class);
                $actor = $audience === 'member' ? $access->requireMember() : $access->requireModerator();
                abort_unless(app(PluginAccess::class)->allows($id, $definition['permission'], $actor), 403);
            }
            $response = app(SubstituteBindings::class)->handle($request, $next);
            if ($audience !== 'public' || ! $response instanceof RevalidatingImageResponse) {
                $response->headers->set('Cache-Control', 'private, no-store');
            }

            return $response;
        });
    }
}
