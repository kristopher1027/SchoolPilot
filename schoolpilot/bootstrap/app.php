<?php

use App\Http\Middleware\UseSchoolDatabase;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('platform/*') ? '/platform/login' : '/login');

        // Trust the Codespace proxy.
        $middleware->trustProxies(at: '*');

        // Set the school database after the session starts but before route auth.
        $middleware->web(append: [UseSchoolDatabase::class]);
        // Resolve the tenant after the session starts and before Authenticate
        // loads the school user from the tenant SQLite connection.
        $middleware->appendToPriorityList(
            \Illuminate\Session\Middleware\StartSession::class,
            UseSchoolDatabase::class,
        );

        // API routes use their own authentication mechanism.
        $middleware->validateCsrfTokens(except: [
            'api/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
