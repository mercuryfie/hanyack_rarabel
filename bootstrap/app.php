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
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => \App\Http\Middleware\RequireRole::class,
        ]);
        // Laravel defaults (TrimStrings, ConvertEmptyStringsToNull) stay on — MIGRATION §2.
        // The legacy login field is `passwd`, not `password`, so exclude it from trimming
        // (CI4 never trimmed it; a password with edge spaces must still match PASSWORD()).
        $middleware->trimStrings(except: ['passwd']);
        // Cron sync endpoints (ApiDjmediController): called by URL with ?tk=<token>, no session.
        // CI4 had no CSRF filter, so a POST cron must keep working here too.
        $middleware->validateCsrfTokens(except: [
            'Api/syncMedicineData',
            'Api/syncMedicineWeek',
            'Api/syncMedicineMonth',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
