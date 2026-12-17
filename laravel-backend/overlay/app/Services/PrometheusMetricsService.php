<?php

namespace App\Services;

/**
 * LAB14 - Étape 6 : service d'export des métriques au format texte Prometheus.
 *
 * PHP ne garde pas d'état entre deux requêtes : les compteurs et histogrammes
 * sont donc persistés dans un fichier JSON (storage/app/prometheus-metrics.json)
 * protégé par un verrou exclusif (flock) pour supporter les requêtes concurrentes.
 */
class PrometheusMetricsService
{
    /** Buckets par défaut (en secondes) */
    public const DEFAULT_BUCKETS = [0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1, 2.5, 5];

    /** Description (HELP) de chaque métrique exposée */
    private const HELP = [
        'http_requests_total' => 'Total number of HTTP requests',
        'http_request_duration_seconds' => 'Duration of HTTP requests in seconds',
        'laravel_db_query_duration_seconds' => 'Execution time of Eloquent/SQL queries in seconds',
        'laravel_db_queries_total' => 'Total number of SQL queries executed',
    ];

    private string $file;

    public function __construct(?string $file = null)
    {
        $this->file = $file ?? (function_exists('storage_path')
            ? storage_path('app/prometheus-metrics.json')
            : sys_get_temp_dir() . '/prometheus-metrics.json');
    }

    /** Incrémente un compteur. */
    public function incCounter(string $name, array $labels = [], float $value = 1): void
    {
        $this->mutate(function (array &$data) use ($name, $labels, $value) {
            $key = $this->labelKey($labels);
            $data['counters'][$name][$key]['labels'] = $labels;
            $data['counters'][$name][$key]['value'] = ($data['counters'][$name][$key]['value'] ?? 0) + $value;
        });
    }

    /** Enregistre une observation dans un histogramme. */
    public function observe(string $name, array $labels, float $value, array $buckets = self::DEFAULT_BUCKETS): void
    {
        $this->mutate(function (array &$data) use ($name, $labels, $value, $buckets) {
            $key = $this->labelKey($labels);
            $h = $data['histograms'][$name][$key] ?? [
                'labels' => $labels,
                'buckets' => array_fill_keys(array_map('strval', $buckets), 0),
                'sum' => 0.0,
                'count' => 0,
            ];
            foreach ($h['buckets'] as $le => $count) {
                if ($value <= (float) $le) {
                    $h['buckets'][$le] = $count + 1;
                }
            }
            $h['sum'] += $value;
            $h['count'] += 1;
            $data['histograms'][$name][$key] = $h;
        });
    }

    /** Produit le texte au format d'exposition Prometheus (text/plain; version=0.0.4). */
    public function render(): string
    {
        $data = $this->read();
        $out = [];

        foreach ($data['counters'] ?? [] as $name => $series) {
            $out[] = "# HELP {$name} " . (self::HELP[$name] ?? $name);
            $out[] = "# TYPE {$name} counter";
            foreach ($series as $s) {
                $out[] = $name . $this->formatLabels($s['labels']) . ' ' . $this->num($s['value']);
            }
        }

        foreach ($data['histograms'] ?? [] as $name => $series) {
            $out[] = "# HELP {$name} " . (self::HELP[$name] ?? $name);
            $out[] = "# TYPE {$name} histogram";
            foreach ($series as $s) {
                foreach ($s['buckets'] as $le => $count) {
                    $out[] = "{$name}_bucket" . $this->formatLabels($s['labels'] + ['le' => (string) $le]) . ' ' . $count;
                }
                $out[] = "{$name}_bucket" . $this->formatLabels($s['labels'] + ['le' => '+Inf']) . ' ' . $s['count'];
                $out[] = "{$name}_sum" . $this->formatLabels($s['labels']) . ' ' . $this->num($s['sum']);
                $out[] = "{$name}_count" . $this->formatLabels($s['labels']) . ' ' . $s['count'];
            }
        }

        // Métriques "process" simples
        $out[] = '# HELP php_memory_usage_bytes Memory used by the PHP worker that served the scrape';
        $out[] = '# TYPE php_memory_usage_bytes gauge';
        $out[] = 'php_memory_usage_bytes ' . memory_get_usage(true);

        return implode("\n", $out) . "\n";
    }

    // ------------------------------------------------------------------

    private function mutate(callable $fn): void
    {
        $dir = dirname($this->file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $fh = fopen($this->file, 'c+');
        if ($fh === false) {
            return;
        }
        try {
            flock($fh, LOCK_EX);
            $raw = stream_get_contents($fh);
            $data = $raw ? (json_decode($raw, true) ?: []) : [];
            $fn($data);
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, json_encode($data));
            fflush($fh);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private function read(): array
    {
        if (!is_file($this->file)) {
            return [];
        }
        $fh = fopen($this->file, 'r');
        if ($fh === false) {
            return [];
        }
        try {
            flock($fh, LOCK_SH);
            $raw = stream_get_contents($fh);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
        return $raw ? (json_decode($raw, true) ?: []) : [];
    }

    private function labelKey(array $labels): string
    {
        ksort($labels);
        return json_encode($labels);
    }

    private function formatLabels(array $labels): string
    {
        if (empty($labels)) {
            return '';
        }
        $parts = [];
        foreach ($labels as $k => $v) {
            $v = str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], (string) $v);
            $parts[] = "{$k}=\"{$v}\"";
        }
        return '{' . implode(',', $parts) . '}';
    }

    private function num(float|int $v): string
    {
        return is_int($v) || floor($v) == $v ? (string) (int) $v : rtrim(sprintf('%.6F', $v), '0');
    }
}
