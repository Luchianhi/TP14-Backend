// =====================================================================
// LAB14 - API Node.js/Express instrumentée
//   - Étape 5  : prom-client (métriques par défaut + compteur HTTP + /metrics)
//   - Étape 14 : logs JSON structurés (Winston) -> stdout -> Promtail -> Loki
//   - Étape 19 : Exercice 1 - Histogramme du temps d'exécution d'une requête SQL
// =====================================================================

// ---------- Code de l'étape 5 (tel que fourni dans le lab) ----------
const express = require('express');
const client = require('prom-client');

const app = express();
const collectDefaultMetrics = client.collectDefaultMetrics;
collectDefaultMetrics({ timeout: 5000 });

// Compteur de requêtes HTTP
const httpRequestsTotal = new client.Counter({
  name: 'nodejs_http_requests_total',
  help: 'Total number of HTTP requests',
  labelNames: ['method', 'route', 'status']
});

app.use((req, res, next) => {
  res.on('finish', () => {
    httpRequestsTotal.labels(req.method, req.path, res.statusCode).inc();
  });
  next();
});

app.get('/metrics', async (req, res) => {
  res.setHeader('Content-Type', client.register.contentType);
  res.send(await client.register.metrics());
});
// ---------- Fin du code de l'étape 5 ----------

// ---------- Complément étape 8 : histogramme de durée HTTP ----------
// Permet d'exécuter la requête PromQL de l'étape 8 :
//   rate(http_request_duration_seconds_sum[5m]) / rate(http_request_duration_seconds_count[5m])
const httpRequestDuration = new client.Histogram({
  name: 'http_request_duration_seconds',
  help: 'Duration of HTTP requests in seconds',
  labelNames: ['method', 'route', 'status'],
  buckets: [0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1, 2.5, 5]
});

app.use((req, res, next) => {
  const end = httpRequestDuration.startTimer();
  res.on('finish', () => {
    end({ method: req.method, route: req.path, status: res.statusCode });
  });
  next();
});

// ---------- Code de l'étape 14 (logs JSON structurés) ----------
const logger = require('./logger');

app.use((req, res, next) => {
  logger.info({
    method: req.method,
    path: req.url,
    ip: req.ip,
    timestamp: new Date().toISOString()
  });
  next();
});

// Complément : une ligne de log de fin de requête avec le statut HTTP
app.use((req, res, next) => {
  const start = process.hrtime.bigint();
  res.on('finish', () => {
    const durationMs = Number(process.hrtime.bigint() - start) / 1e6;
    const level = res.statusCode >= 500 ? 'error' : 'info';
    logger.log(level, {
      message: 'request completed',
      method: req.method,
      path: req.url,
      status: res.statusCode,
      duration_ms: Math.round(durationMs * 100) / 100
    });
  });
  next();
});

app.use(express.json({ limit: '1mb' }));

// ---------- Étape 19 - Exercice 1 : histogramme SQL ----------
// Base SQLite embarquée (module natif node:sqlite, Node >= 22.13)
const { DatabaseSync } = require('node:sqlite');
const db = new DatabaseSync(':memory:');

db.exec(`
  CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, city TEXT);
  CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER, amount REAL, created_at TEXT);
`);
(function seed() {
  const cities = ['Paris', 'Lyon', 'Casablanca', 'Rabat', 'Marseille', 'Tanger'];
  const insC = db.prepare('INSERT INTO customers (id, name, city) VALUES (?, ?, ?)');
  const insO = db.prepare('INSERT INTO orders (customer_id, amount, created_at) VALUES (?, ?, ?)');
  db.exec('BEGIN');
  for (let i = 1; i <= 2000; i++) insC.run(i, `Client ${i}`, cities[i % cities.length]);
  for (let i = 1; i <= 50000; i++) {
    insO.run(1 + (i % 2000), Math.round(Math.random() * 50000) / 100, new Date(Date.now() - i * 60000).toISOString());
  }
  db.exec('COMMIT');
})();

const sqlQueryDuration = new client.Histogram({
  name: 'nodejs_sql_query_duration_seconds',
  help: 'Execution time of SQL queries in seconds',
  labelNames: ['query'],
  buckets: [0.001, 0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1]
});

const complexReportSql = `
  SELECT c.city,
         COUNT(o.id)            AS nb_orders,
         ROUND(SUM(o.amount),2) AS total,
         ROUND(AVG(o.amount),2) AS average
  FROM customers c
  JOIN orders o ON o.customer_id = c.id
  WHERE o.amount > ?
  GROUP BY c.city
  ORDER BY total DESC`;

// ---------- Routes métier de démonstration ----------
app.get('/', (req, res) => {
  res.json({ service: 'nodejs-backend', status: 'ok' });
});

app.get('/api/hello', (req, res) => {
  res.json({ message: 'Hello from Node.js backend' });
});

app.get('/api/products', (req, res) => {
  res.json([
    { id: 1, name: 'Clavier', price: 29.9 },
    { id: 2, name: 'Souris', price: 19.9 },
    { id: 3, name: 'Écran', price: 189.0 }
  ]);
});

app.get('/api/users', (req, res) => {
  const rows = db.prepare('SELECT id, name, city FROM customers ORDER BY id LIMIT 5').all();
  res.json({ count: 2000, latest: rows });
});

app.get('/api/slow', async (req, res) => {
  const delay = 200 + Math.floor(Math.random() * 800);
  await new Promise((r) => setTimeout(r, delay));
  res.json({ message: 'slow response', delay_ms: delay });
});

app.get('/api/error', (req, res) => {
  logger.error({ message: 'Simulated failure on /api/error', status: 500 });
  res.status(500).json({ error: 'Internal Server Error (simulated)' });
});

app.get('/api/report', (req, res) => {
  const minAmount = Number(req.query.min ?? 100);
  const end = sqlQueryDuration.startTimer({ query: 'sales_report_by_city' });
  const rows = db.prepare(complexReportSql).all(minAmount);
  const seconds = end();
  res.json({ query: 'sales_report_by_city', duration_ms: Math.round(seconds * 100000) / 100, rows });
});

// ---------- Récepteur de webhook pour les alertes Grafana (étape 17) ----------
app.post('/webhook/alerts', (req, res) => {
  const body = req.body || {};
  logger.warn({
    message: 'Grafana alert received',
    status_alert: body.status,
    title: body.title,
    alerts: (body.alerts || []).map((a) => ({ status: a.status, labels: a.labels }))
  });
  res.status(204).end();
});

// 404
app.use((req, res) => {
  res.status(404).json({ error: 'Not Found' });
});

const PORT = process.env.PORT || 3000;
if (require.main === module) {
  app.listen(PORT, () => logger.info({ message: `nodejs-backend listening on port ${PORT}` }));
}

module.exports = app;
