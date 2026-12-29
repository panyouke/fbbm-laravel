<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'fbops.api' => \App\Http\Middleware\ApiTokenAuth::class,
            'fbops.worker' => \App\Http\Middleware\CardWorkerAuth::class,
        ]);

        $middleware->validateCsrfTokens(except: ['api/notify/*']);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // 接口统一 JSON 返回
        $exceptions->render(function (\Illuminate\Validation\ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                $first = collect($e->errors())->flatten()->first() ?: '参数不合法';
                return \App\Support\Api::fail((string) $first, 7, 422);
            }
        });
        $exceptions->render(function (\Throwable $e, Request $request) {
            if ($request->is('api/*')) {
                $msg = config('app.debug')
                    ? \App\Support\Api::scrub($e->getMessage())
                    : '服务端异常，请稍后重试';
                return \App\Support\Api::fail($msg, 7, 500);
            }
        });
    })->create();