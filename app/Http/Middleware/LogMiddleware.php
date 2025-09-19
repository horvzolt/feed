<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class LogMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response) $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);

        $context = [
            'method' => $request->getMethod(),
            'path' => $request->getPathInfo(),
            'url' => $request->fullUrl(),
            'ip' => $request->ip(),
        ];

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $duration = (microtime(true) - $startedAt) * 1000;
            Log::error('HTTP Request Exception', $context + [
                    'user_id' => optional(auth('sanctum')->user())->id,
                    'duration' => round($duration, 2),
                    'exception' => $e->getMessage(),
                    'exception_class' => get_class($e),
                ]);
            throw $e;
        }

        $duration = (microtime(true) - $startedAt) * 1000;

        Log::info('HTTP Request', $context + [
                'user_id' => optional(auth('sanctum')->user())->id,
                'status' => $response->getStatusCode(),
                'duration' => round($duration, 2),
            ]);

        return $response;
    }
}
