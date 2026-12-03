<?php

namespace B2BMarket\ForumCore\Plugins;

use B2BMarket\ForumCore\Http\PluginRouteMiddleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Router;
use LogicException;
use ReflectionMethod;

final readonly class PluginRoutes
{
    public function __construct(private PluginRegistry $plugins, private PluginAccess $access, private Router $router) {}

    public static function name(string $id, string $audience, string $name): string
    {
        return 'forum.extensions.'.str_replace('/', '.', $id).'.'.$audience.'.'.$name;
    }

    public function definitions(ForumPlugin $plugin): array
    {
        if (! $plugin instanceof RoutablePlugin) {
            return [];
        }
        $definitions = [];
        $paths = [];
        $permissions = $this->access->definitions($plugin);
        $routes = $plugin->routes();
        if (count($routes) > 100) {
            throw new LogicException('A plugin may declare at most 100 routes.');
        }
        foreach ($routes as $route) {
            if (! is_array($route) || array_diff(array_keys($route), ['name', 'path', 'audience', 'methods', 'action', 'permission']) !== []) {
                throw new LogicException('Unsupported plugin route options; authorize resources in the controller or policy.');
            }
            $audience = $route['audience'] ?? '';
            $name = $route['name'] ?? '';
            $path = $route['path'] ?? null;
            $methods = $route['methods'] ?? [];
            $action = $route['action'] ?? [];
            $permission = $route['permission'] ?? null;
            $key = $audience.'.'.$name;
            if (! in_array($audience, ['public', 'member', 'admin'], true)
                || ! is_string($name) || preg_match('/^[a-z][a-z0-9-]{0,59}$/D', $name) !== 1
                || ! is_string($path) || strlen($path) > 180
                || ($path !== '' && preg_match('~^(?:[a-z0-9][a-z0-9_-]*|\{[A-Za-z][A-Za-z0-9_]*\})(?:/(?:[a-z0-9][a-z0-9_-]*|\{[A-Za-z][A-Za-z0-9_]*\}))*$~D', $path) !== 1)
                || ! is_array($methods) || $methods === [] || count(array_filter($methods, 'is_string')) !== count($methods) || array_diff($methods, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']) !== []
                || count($methods) !== count(array_unique($methods)) || isset($definitions[$key])
                || ! is_array($action) || count($action) !== 2 || ! is_string($action[0] ?? null) || ! is_string($action[1] ?? null)
                || ! class_exists($action[0]) || ! method_exists($action[0], $action[1]) || ! (new ReflectionMethod($action[0], $action[1]))->isPublic()) {
                throw new LogicException('Invalid or duplicate plugin route declaration.');
            }
            if ($audience === 'public' ? $methods !== ['GET'] || $permission !== null
                : ! is_string($permission) || ($permissions[$permission]['audience'] ?? null) !== $audience) {
                throw new LogicException('Private plugin routes require a permission from the same audience; public routes are read-only.');
            }
            $shape = preg_replace('/\{[^}]+\}/', '{}', $path);
            foreach ($methods as $method) {
                $collision = $audience.':'.$method.':'.$shape;
                if (isset($paths[$collision])) {
                    throw new LogicException('Plugin route paths may not overlap.');
                }
                $paths[$collision] = true;
            }
            $definitions[$key] = $route + ['permission' => null];
        }

        return $definitions;
    }

    public function register(): void
    {
        foreach ($this->plugins->all() as $id => $plugin) {
            foreach ($this->definitions($plugin) as $key => $definition) {
                $audience = $definition['audience'];
                $prefix = $audience === 'public' ? '' : '/'.$audience;
                $name = self::name($id, $audience, $definition['name']);
                if ($this->router->getRoutes()->getByName($name)) {
                    continue;
                }
                $uri = $prefix.'/extensions/'.$id.($definition['path'] === '' ? '' : '/'.$definition['path']);
                $this->router->match($definition['methods'], $uri, $definition['action'])
                    ->middleware([...config('forum.public_middleware'), PluginRouteMiddleware::class.':'.$id.','.$key])
                    ->withoutMiddleware(SubstituteBindings::class)->name($name);
            }
        }
        $this->router->getRoutes()->refreshNameLookups();
    }
}
