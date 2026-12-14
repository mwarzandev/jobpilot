<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Show Gemini problems (missing key, quota, bad model name) as a clear message.
        $exceptions->render(function (RuntimeException $e, Request $request) {
            if ($request->is('api/*') && str_contains(strtolower($e->getMessage()), 'gemini')) {
                return response()->json(['message' => $e->getMessage()], 502);
            }
        });
    })->create();
