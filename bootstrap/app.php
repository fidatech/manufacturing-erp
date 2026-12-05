<?php

use App\Exceptions\UserError;
use App\Http\Middleware\ConvertShamsiDates;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ExportTable;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\StripNumberCommas;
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
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
        $middleware->web(append: [SetLocale::class, ExportTable::class, StripNumberCommas::class, ConvertShamsiDates::class, EnsureUserIsActive::class, \App\Http\Middleware\DemoGuard::class,
            // last, so that pages are cleaned before an Excel file is made from them
            \App\Http\Middleware\EnforceAccess::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A problem the user can fix: go back to the form and show the message.
        $exceptions->render(function (UserError $e, Request $request) {
            // a form sent from a pop-up (quick add) gets the message back as data
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withInput()->with('danger', $e->getMessage());
        });
        $exceptions->dontReport(UserError::class);
    })->create();
