<?php

namespace App\\Http\\Middleware;

use Closure;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Log;
use Illuminate\\Support\\Str;
use Symfony\\Component\\HttpFoundation\\Response;
use Throwable;

class LogWebRequestLifecycle
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::uuid();
        $startedAt = microtime(true);
        $context = [
            'request_id' => $requestId,
            'method' => $request->method(),
            'path' => '/'.$request->path(),
            'route' => $request->route()?->getName(),
            'inertia' => $request->header('X-Inertia') === 'true',
        ];

        Log::info('HTTP request started', $context);

        try {
            $response = $next($request);
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

            Log::log(
                $durationMs >= 3000 ? 'warning' : 'info',
                'HTTP request finished',
                $context + [
                    'status' => $response->getStatusCode(),
                    'duration_ms' => $durationMs,
                ],
            );

            return $response;
        } catch (Throwable $exception) {
            Log::error('HTTP request failed', $context + [
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'exception' => $exception,
            ]);

            throw $exception;
        }
    }
}
