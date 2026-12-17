<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// ===== Étape 6 : route /metrics (telle que fournie dans le lab) =====
// Pas d'authentification JWT sur cette route : Prometheus doit pouvoir la lire.
Route::get('/metrics', function () {
    $renderer = new \App\Services\PrometheusMetricsService();
    return response($renderer->render(), 200)->header('Content-Type', 'text/plain');
});
// ====================================================================

Route::get('/', fn () => response()->json(['service' => 'laravel-backend', 'status' => 'ok']));

Route::get('/api/hello', fn () => ['message' => 'Hello from Laravel backend']);

// Requêtes Eloquent -> alimentent laravel_db_query_duration_seconds
Route::get('/api/users', function () {
    if (User::count() < 50) {
        $password = bcrypt('secret');
        for ($i = 0; $i < 50; $i++) {
            User::create([
                'name' => 'User ' . uniqid(),
                'email' => uniqid('user_', true) . '@lab14.local',
                'password' => $password,
            ]);
        }
    }
    return [
        'count' => User::count(),
        'latest' => User::query()->latest('id')->take(5)->get(['id', 'name', 'email']),
    ];
});

Route::get('/api/report', function () {
    $rows = DB::select("SELECT substr(email, 1, 6) AS prefix, COUNT(*) AS total
                        FROM users GROUP BY prefix ORDER BY total DESC LIMIT 10");
    return ['rows' => $rows];
});

Route::get('/api/slow', function () {
    $delay = random_int(200, 1000);
    usleep($delay * 1000);
    return ['message' => 'slow response', 'delay_ms' => $delay];
});

Route::get('/api/error', function () {
    throw new \RuntimeException('Simulated failure on /api/error');
});
