<?php

use App\Http\Middleware\EnsureSameUser;
use App\Http\Middleware\SetLocale;
use App\Http\Responses\ApiErrorResponse;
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
        $middleware->statefulApi();
        $middleware->api(append: [SetLocale::class, EnsureSameUser::class]);

        // Leading spaces have a meaning in Markdown, so lesson content is saved as sent.
        $middleware->trimStrings(except: ['content']);

        // API guests get a 401 response instead of a redirect to a login page.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : route('login'),
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(
            fn (Throwable $e, Request $request) => $request->is('api/*')
                ? ApiErrorResponse::fromException($e)
                : null,
        );
    })->create();
