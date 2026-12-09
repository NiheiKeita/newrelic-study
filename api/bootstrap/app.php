<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\UnescapedUnicodeJson;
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
        // すべてのリクエストに request_id を付与する (ログの追跡用)
        $middleware->prepend(AssignRequestId::class);
        // JSON の日本語をエスケープせずに返す
        $middleware->append(UnescapedUnicodeJson::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API へのリクエストではエラーを常に JSON で返す
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
