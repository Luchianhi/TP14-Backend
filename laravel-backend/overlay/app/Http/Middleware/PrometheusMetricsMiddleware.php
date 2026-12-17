<?php

namespace App\Http\Middleware;

use App\Services\PrometheusMetricsService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * LAB14 - Étape 6 : middleware de mesure.
 * Compte les requêtes et mesure la latence de chaque contrôleur REST.
 */
class PrometheusMetricsMiddleware
{
    public function __construct(private PrometheusMetricsService $metrics)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $start = microtime(true);

        /** @var Response $response */
        $response = $next($request);

        $duration = microtime(true) - $start;
        $route = $request->route()?->uri() ?? $request->path();
        $route = '/' . ltrim($route, '/');
        $status = (string) $response->getStatusCode();

        $labels = ['method' => $request->method(), 'route' => $route, 'status' => $status];
        $this->metrics->incCounter('http_requests_total', $labels);
        $this->metrics->observe('http_request_duration_seconds', $labels, $duration);

        // Étape 14 : log JSON structuré (canal stderr + JsonFormatter)
        $context = $labels + ['duration_ms' => round($duration * 1000, 2), 'ip' => $request->ip()];
        if ($response->getStatusCode() >= 500) {
            Log::error('request completed', $context);
        } else {
            Log::info('request completed', $context);
        }

        return $response;
    }
}
