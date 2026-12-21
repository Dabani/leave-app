<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'admin' => \App\Http\Middleware\Admin::class,
            'staff' => \App\Http\Middleware\Staff::class,
            'user' => \App\Http\Middleware\User::class,
            'assessor' => \App\Http\Middleware\AssessorMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // app/Exceptions/Handler.php is NOT used by Laravel 11+, so the friendly
        // "file too large" handler it contained never ran and uploads above
        // post_max_size ended in a raw 413 page. Register it here instead.
        $exceptions->render(function (PostTooLargeException $e, $request) {
            $message = 'The uploaded file is too large. Maximum file size is 2MB. Please compress your file or choose a smaller one and try again.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 413);
            }

            return back()->withErrors([
                'file' => $message,
                'medical_certificate' => $message,
                'supporting_document' => $message,
            ])->withInput();
        });
    })->create();
