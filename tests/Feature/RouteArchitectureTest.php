<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Kept for every later module: project data must never be reachable without membership checks. */
class RouteArchitectureTest extends TestCase
{
    public function test_every_project_route_has_auth_verified_and_project_member_middleware(): void
    {
        $checked = 0;

        foreach (app('router')->getRoutes() as $route) {
            if (! str_contains($route->uri(), '{project}')) {
                continue;
            }
            $middleware = $route->gatherMiddleware();
            foreach (['auth', 'verified', 'project.member'] as $required) {
                $this->assertContains($required, $middleware, "{$route->uri()} is missing middleware [$required]");
            }
            $checked++;
        }

        $this->assertGreaterThan(5, $checked);
    }

    public function test_project_routes_use_the_project_parameter_name_so_scoped_binding_applies(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            if (preg_match('#^projects/\{(?!project\})[^}]+\}#', $route->uri())) {
                $this->fail("{$route->uri()} must use {project} as its first parameter");
            }
        }
        $this->addToAssertionCount(1);
    }

    public function test_admin_routes_are_super_admin_only(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin')) {
                $this->assertContains('super_admin', $route->gatherMiddleware(), $route->uri());
            }
        }
    }

    public function test_no_closure_routes_expose_data_without_auth(): void
    {
        // 'storage/{path}' is the framework's signed-URL route for the private local disk.
        $allowedGuestUris = ['/', 'up', 'storage/{path}'];
        $unprotected = [];
        foreach (app('router')->getRoutes() as $route) {
            if ($route->getActionName() === 'Closure'
                && ! in_array($route->uri(), $allowedGuestUris, true)
                && ! in_array('auth', $route->gatherMiddleware(), true)) {
                $unprotected[] = $route->uri();
            }
        }

        $this->assertSame([], $unprotected, 'closure routes without auth middleware');
    }
}
