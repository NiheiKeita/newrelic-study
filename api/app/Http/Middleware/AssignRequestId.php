<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * リクエストごとに一意な ID を払い出し、ログとレスポンスヘッダーに付与する
 *
 * Context に追加した値は、そのリクエスト中に出力されるすべてのログに
 * 自動で付与されるため、1 リクエスト分のログを request_id で追跡できる。
 */
class AssignRequestId
{
    public const HEADER = 'X-Request-Id';

    public function handle(Request $request, Closure $next): Response
    {
        // 上流 (ロードバランサーなど) から渡された ID があれば引き継ぐ
        $requestId = $request->headers->get(self::HEADER);

        if (! is_string($requestId) || ! Str::isUuid($requestId)) {
            $requestId = (string) Str::uuid();
        }

        Context::add('request_id', $requestId);
        Context::add('method', $request->method());
        Context::add('path', $request->path());

        $response = $next($request);
        $response->headers->set(self::HEADER, $requestId);

        return $response;
    }
}
