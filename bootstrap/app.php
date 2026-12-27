<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResetTenancy;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(ResetTenancy::class);
        // The framework would look for a route named "dashboard", and ours needs a company.
        $middleware->redirectUsersTo('/');
        $middleware->web(append: [SetLocale::class, SecurityHeaders::class, HandleInertiaRequests::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();

            if ($status === 419) {
                return back()->withErrors(['rule' => __('messages.page_expired')]);
            }

            $shown = [403, 404, 410, 413, 429, ...(config('app.debug') ? [] : [500, 503])];

            if ($request->expectsJson() || ! in_array($status, $shown, true)) {
                return $response;
            }

            // Pages that do not exist never pass the web middleware, so the language is set here.
            if (! $request->hasSession()) {
                app()->setLocale($request->getPreferredLanguage(SetLocale::LOCALES) ?? 'en');
            }

            return Inertia::render('error', ['status' => $status, 'locale' => app()->getLocale()])
                ->toResponse($request)->setStatusCode($status);
        });
    })->create();
