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

        try {
            $response = $next($request);
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

            // Jangan memenuhi log dengan request normal. Catat hanya request lambat
            // agar endpoint yang perlu dioptimalkan tetap terlihat.
            if ($durationMs >= 1000) {
                Log::warning('HTTP slow request', $context + [
                    'status' => $response->getStatusCode(),
                    'duration_ms' => $durationMs,
                ]);
            }

            return $response;
        } catch (Throwable $exception) {
            Log::error('HTTP request failed', $context + [
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'exception' => $exception,
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            throw $exception;
        }
    }
}
