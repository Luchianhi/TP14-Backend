// LAB14 - Étape 18 - Scénario 1 : test de charge à 100 requêtes/seconde sur l'API Node.js
// Lancement : docker-compose run --rm k6
// Variables optionnelles : -e TARGET=http://nodejs-backend:3000 -e RATE=100 -e DURATION=3m
import http from 'k6/http';
import { check } from 'k6';

const TARGET = __ENV.TARGET || 'http://nodejs-backend:3000';
const RATE = Number(__ENV.RATE || 100);
const DURATION = __ENV.DURATION || '3m';

export const options = {
  scenarios: {
    constant_100_rps: {
      executor: 'constant-arrival-rate',
      rate: RATE,
      timeUnit: '1s',
      duration: DURATION,
      preAllocatedVUs: 50,
      maxVUs: 200,
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.05'],
    http_req_duration: ['p(95)<500'],
  },
};

// Routes légères uniquement : /api/report (requête SQL synchrone, exercice 1) bloque
// l'event loop Node.js et empêche de tenir 100 req/s. Pour l'inclure : -e WITH_REPORT=1
const ROUTES = __ENV.WITH_REPORT
  ? ['/api/hello', '/api/products', '/api/users', '/api/report']
  : ['/api/hello', '/api/products', '/api/users'];

export default function () {
  const route = ROUTES[Math.floor(Math.random() * ROUTES.length)];
  const res = http.get(`${TARGET}${route}`);
  check(res, { 'status 200': (r) => r.status === 200 });
}
