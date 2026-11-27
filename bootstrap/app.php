<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: [
            'xendit/callback',
            'csp-report',
        ]);

        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'checkInstructorStatus' => App\Http\Middleware\CheckInstructorStatus::class,
            'checkStudentStatus' => App\Http\Middleware\CheckStudentStatus::class,
            'prevent.caching' => \App\Http\Middleware\PreventCaching::class,
        ]);

        // Add the ConfigureSessionDomain middleware to the web middleware group
        $middleware->web(\App\Http\Middleware\ConfigureSessionDomain::class);
        $middleware->web(\App\Http\Middleware\ProtectAuthForms::class);
        $middleware->web(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->web(\App\Http\Middleware\ImpersonationGuard::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
