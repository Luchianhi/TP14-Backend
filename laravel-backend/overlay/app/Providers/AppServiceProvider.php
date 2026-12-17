<?php

namespace App\Providers;

use App\Services\PrometheusMetricsService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PrometheusMetricsService::class, fn () => new PrometheusMetricsService());
    }

    public function boot(): void
    {
        // Étape 12 : temps de réponse des requêtes SQL exécutées par Eloquent
        DB::listen(function (QueryExecuted $query) {
            $metrics = $this->app->make(PrometheusMetricsService::class);
            $labels = ['connection' => $query->connectionName];
            $metrics->incCounter('laravel_db_queries_total', $labels);
            $metrics->observe(
                'laravel_db_query_duration_seconds',
                $labels,
                $query->time / 1000, // $query->time est en millisecondes
                [0.0005, 0.001, 0.0025, 0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1]
            );
        });
    }
}
