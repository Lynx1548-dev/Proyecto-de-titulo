<?php

use App\Http\Middleware\ExpireInactiveSession;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            ExpireInactiveSession::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $exception, Request $request): void {
            // The JSON session can't store invalid UTF-8, so flashing it as old input would discard the errors and the whole session.
            if (json_encode($request->input()) === false) {
                $request->query->replace();
                $request->request->replace();
            }
        });

        // The session idles out before the 2-hour request link, so a stale submission reloads its form, whose link checks decide where the client lands.
        $exceptions->render(function (HttpException $exception, Request $request): ?RedirectResponse {
            if ($exception->getStatusCode() !== 419 || ! $request->isMethod('post') || ! $request->is('solicitud/*')) {
                return null;
            }

            return redirect()->to($request->fullUrl())->with('notice', 'Tu sesión expiró. Revisa tus datos y vuelve a enviar la solicitud.');
        });
    })->create();
