<?php

use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetRequestLocale;
use App\Http\Middleware\StatefulFrontendRequests;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(SecurityHeaders::class);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/auth');
        $middleware->api(prepend: [SetRequestLocale::class, StatefulFrontendRequests::class]);
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        $middleware->trimStrings(except: ['turnstile_token']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['turnstile_token', 'token', 'quote_token', 'consent', 'review']);
        $exceptions->report(function (QueryException $exception): ?bool {
            if (app()->environment('local', 'testing')) {
                return null;
            }

            Log::error('Database operation failed.', ['exception_type' => $exception::class, 'sqlstate' => $exception->getCode()]);

            return false;
        });
        $exceptions->render(function (\Illuminate\Contracts\Encryption\DecryptException $exception, Request $request) {
            if ($request->routeIs('handover.*', 'return.*') || $request->is('api/rezervacijas/*/deposit/*', 'api/admin/deposits/*',
                'api/rezervacijas/*/claim', 'api/rezervacijas/*/claim/*', 'api/admin/claims/*')) {
                return response()->json(['code' => 'integrity'], 409)->header('Cache-Control', 'no-store');
            }
        });
        $expectsJson = fn (Request $request) => $request->expectsJson() || $request->is('api/*');
        $exceptions->shouldRenderJsonWhen($expectsJson);
        $exceptions->render(function (PostTooLargeException $exception, Request $request) {
            if ($request->is('api/transport', 'api/transport/*/photos', 'api/transport/*/photos/*')) {
                App::setLocale($request->getPreferredLanguage(['lv', 'ru', 'en']));

                return response()->json(['message' => __('vehicle.request_too_large')], 413);
            }
        });
        $exceptions->render(function (Throwable $exception, Request $request) use ($expectsJson) {
            if (! $expectsJson($request) || ! $request->is('api/*', 'oauth/*')) {
                return null;
            }

            $key = match (true) {
                $exception instanceof AuthenticationException => 'authenticationRequired',
                $exception instanceof TooManyRequestsHttpException => 'retryLater',
                $exception instanceof NotFoundHttpException
                    && ($exception->getMessage() === '' || $exception->getPrevious() instanceof ModelNotFoundException) => 'notFound',
                $exception instanceof HttpExceptionInterface && $exception->getStatusCode() === 419 => 'pageExpired',
                default => null,
            };
            if ($key === null) {
                return null;
            }

            $data = ['message' => __('app.'.$key)];
            if ($key === 'retryLater' && $request->is('api/auth/verification/*')) {
                $data['code'] = 'rate_limited';
            }

            return response()->json($data,
                $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 401,
                $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : []);
        });
    })->create();
