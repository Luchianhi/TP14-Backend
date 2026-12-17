# LAB 14 — Monitoring, observabilité et centralisation des logs avec Prometheus, Grafana et Docker

**Module :** M10 – Développement Backend avec Java, Node.js et PHP
**Étudiant :** _à compléter_  **Date :** 16/12/2026

Ce projet met en place une plateforme d'observabilité complète, couvrant les **3 piliers** (métriques, logs et traces), pour trois API backend orchestrées par Docker Compose.

| API | Technologie | Instrumentation | Port hôte |
|---|---|---|---|
| `spring-backend` | Spring Boot 3.4 / Java 17 | Actuator + Micrometer (registre Prometheus) + agent OpenTelemetry | 8080 |
| `nodejs-backend` | Node.js 22 / Express | prom-client + Winston (logs JSON) | 3001 |
| `laravel-backend` | Laravel 12 / PHP 8.3 | middleware et service Prometheus personnalisés + Monolog JSON | 8000 |

| Outil | Rôle | URL |
|---|---|---|
| Prometheus v2.45.0 | Collecte par scraping (toutes les 10 s) et règles d'alerte | http://localhost:9090 |
| Grafana 10.1.0 | Dashboards, Explore, alerting | http://localhost:3000 |
| Loki 2.8.4 + Promtail 2.8.4 | Centralisation des logs | http://localhost:3100 |
| Tempo 2.2.0 | Traces distribuées (OTLP gRPC 4317) | `http://tempo:3200` (réseau Docker) |
| k6 0.54 | Test de charge à 100 req/s | `docker-compose run --rm k6` |

---

## 1. Architecture

```
 spring-backend ─┐  scrape /actuator/prometheus ┐
 nodejs-backend ─┼─ scrape /metrics ────────────┼──► Prometheus ──┐
 laravel-backend ┘  scrape /metrics ────────────┘   (+ règles)    │
        │ stdout (logs JSON)                                      ├──► Grafana
        └──► Promtail (docker.sock) ──push──► Loki ───────────────┤   (dashboards, Explore,
 spring-backend ──OTLP gRPC (agent OpenTelemetry)──► Tempo ───────┘    alertes ──► webhook)
```

- **Métriques (pull)** : Prometheus interroge les 3 endpoints toutes les 10 s sur le réseau Docker `monitoring-net`.
- **Logs (push/agent)** : les 3 API écrivent des logs JSON sur stdout. Promtail les lit via le socket Docker, en se limitant aux conteneurs du projet `lab14`, et les pousse vers Loki.
- **Traces** : l'agent OpenTelemetry Java instrumente Spring Boot et envoie les spans à Tempo. Les `trace_id`/`span_id` sont aussi injectés dans les logs.

## 2. Structure du dépôt

```
├── docker-compose.yml               # pile complète (outils + 3 API + k6)
├── prometheus/
│   ├── prometheus.yml               # cibles de scraping (étape 7)
│   └── alert.rules.yml              # règles d'alerte Prometheus
├── promtail/promtail-config.yml     # collecte des logs Docker → Loki
├── tempo/tempo.yaml                 # récepteur OTLP + stockage local
├── grafana/dashboards/              # dashboards exportés au format JSON
├── k6/load-test.js                  # test de charge 100 req/s
├── scripts/generate-traffic.(ps1|sh)# génération de trafic normal + erreurs
├── spring-backend/                  # API Java instrumentée
├── nodejs-backend/                  # API Node.js instrumentée
├── laravel-backend/                 # API Laravel instrumentée (fichiers superposés au squelette Laravel 12)
└── captures/                        # captures d'écran du rendu
```

## 3. Démarche d'installation

### 3.1 Prérequis
- Docker Desktop (Docker 29.0.3 / Docker Compose v5.7.0 utilisés pour ce rendu).
- Ports libres : 9090, 3000, 3001, 3100, 4317, 8080, 8000.

### 3.2 Lancement de la pile

```powershell
docker-compose up -d --build     # premier build : environ 5 minutes (Maven, Composer, agent OpenTelemetry)
docker-compose ps                # 8 conteneurs "Up"
```

### 3.3 Configuration de Grafana (http://localhost:3000)
1. **Data sources** : Prometheus `http://prometheus:9090`, Loki `http://loki:3100`, Tempo `http://tempo:3200`.
2. **Dossier** `Projet Backend - Observabilité` → import des 3 dashboards de `grafana/dashboards/`.
3. **Alerting** :
   - contact point **Webhook** `lab14-webhook` → `http://nodejs-backend:3000/webhook/alerts` (défini comme politique par défaut) ;
   - règle **« Taux d'erreur HTTP 5xx > 5% »** (expression du lab, seuil `> 0.05`) ;
   - règle **« Mémoire JVM > 85 % (critique) »** (pending period de 2 min, exercice 2).

### 3.4 Génération de trafic et tests

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\generate-traffic.ps1 -Iterations 100 -ErrorEvery 10
docker-compose run --rm k6                                    # 100 req/s pendant 3 min sur l'API Node.js
1..30 | ForEach-Object { curl.exe -s http://localhost:8080/api/error > $null }   # NullPointerException
docker stop laravel-backend                                   # arrêt d'un service (puis docker start)
```

### 3.5 Points d'instrumentation par API

| API | Endpoint de métriques | Métriques principales | Logs JSON |
|---|---|---|---|
| Spring Boot | `/actuator/prometheus` | `http_server_requests_seconds_*`, `jvm_memory_used_bytes`, `jvm_memory_max_bytes` (tag `application=spring-backend-api`) | `logging.structured.format.console: logstash` |
| Node.js | `/metrics` | `nodejs_http_requests_total`, `http_request_duration_seconds`, `nodejs_sql_query_duration_seconds`, métriques V8 par défaut | Winston `format.json()` |
| Laravel | `/metrics` (sans authentification JWT) | `http_requests_total`, `http_request_duration_seconds`, `laravel_db_query_duration_seconds` (via `DB::listen`) | Monolog `JsonFormatter` sur stderr |

---

## 4. Captures d'écran et résultats

### 4.1 Environnement et démarrage (étapes 1 et 9)

![Versions Docker](captures/01_docker_versions.png)

Les 3 images ont été construites et les 8 conteneurs démarrés sur le réseau `lab14_monitoring-net` :

![docker-compose ps](captures/02_docker_compose_ps.png)

### 4.2 Instrumentation des 3 API (étapes 4, 5 et 6)

| Spring Boot – `/actuator/prometheus` | Node.js – `/metrics` | Laravel – `/metrics` |
|---|---|---|
| ![](captures/03_spring_actuator_prometheus.png) | ![](captures/04_nodejs_metrics.png) | ![](captures/05_laravel_metrics.png) |

### 4.3 Prometheus et PromQL (étapes 7 et 8)

Les 3 jobs `laravel-app`, `nodejs-app` et `spring-app` sont **UP** (1/1) :

![Cibles UP](captures/06_prometheus_targets_up.png)

| RPS Node.js par route | Heap JVM |
|---|---|
| ![](captures/07_promql_rps_nodejs.png) | ![](captures/08_promql_jvm_heap.png) |
| **Latence moyenne (`rate(_sum)/rate(_count)`)** | **`histogram_quantile()` p95** |
| ![](captures/09_promql_latence.png) | ![](captures/10_promql_histogram_quantile.png) |

### 4.4 Grafana – source de données et dashboards (étapes 10, 11 et 12)

![Data source Prometheus](captures/11_grafana_datasource_prometheus.png)

**Spring Boot Backend Overview** : panneau Stat du nombre total de requêtes, Time series de la mémoire JVM en octets (cycles du G1 Eden Space bien visibles), disponibilité, taux 5xx, heap utilisée et latence p95 par URI.

![Spring Boot Backend Overview](captures/12_dashboard_spring.png)

**Node.js Backend Overview** : requêtes par statut HTTP (`sum(nodejs_http_requests_total) by (status)`), CPU du processus, lag de l'event loop (~4,6 ms), RPS par route.

![Node.js Backend Overview](captures/13_dashboard_nodejs.png)

**Laravel Backend Overview** : temps de réponse moyen des requêtes SQL Eloquent (entre 10 et 33 ms, valeur courante 13,8 ms) et latence des contrôleurs REST.

![Laravel Backend Overview](captures/14_dashboard_laravel.png)

Les 3 dashboards sont regroupés dans le dossier **Projet Backend - Observabilité** :

![Dossier Projet Backend - Observabilité](captures/15_grafana_dossier.png)

### 4.5 Centralisation des logs – Loki / LogQL (étapes 13, 14 et 15)

![Data source Loki](captures/16_grafana_datasource_loki.png)

`{container_name="nodejs-backend"}` : logs JSON structurés de l'API Node.js.

![Logs Node.js](captures/17_loki_nodejs_logs.png)

`{container_name="spring-backend"} |= "status=500"` : chaque `NullPointerException` apparaît avec son message, son niveau `ERROR`, sa `stack_trace` complète et le **`trace_id`** OpenTelemetry, ce qui relie le log à la trace correspondante.

![Erreurs 500 Spring Boot](captures/18_loki_spring_500.png)

Métriques (Prometheus) et logs (Loki) côte à côte dans Explore (mode Split) :

![Métriques et logs côte à côte](captures/19_explore_split_metrics_logs.png)

### 4.6 Traçage distribué – Tempo (étape 16)

Les spans de `spring-backend` sont reçus par Tempo (recherche `resource.service.name="spring-backend"`) :

![Traces Spring Boot](captures/20_tempo_trace.png)

### 4.7 Alertes (étape 17)

Contact point **Webhook** vers l'API Node.js :

![Contact point Webhook](captures/21_contact_point_webhook.png)

Règle Grafana avec l'expression du lab : le Preview donne un taux de **0,175** (17,5 %), au-dessus du seuil **0,05**, d'où l'état **Firing** :

![Règle 5xx](captures/22_alert_rule_5xx.png)

La règle passe en **Firing** dans Grafana :

![Alerte Firing dans Grafana](captures/25_alerte_firing_grafana.png)

La règle Prometheus `HighHttp5xxErrorRate` est en **FIRING** avec une valeur de **0,244** :

![Alertes Prometheus](captures/26_prometheus_alerts.png)

Le webhook a bien reçu la notification (`status_alert: "firing"`, titre `[FIRING:1] Taux d'erreur HTTP 5xx > 5%`), visible dans Loki :

![Notification reçue par le webhook](captures/27_webhook_log_loki.png)

### 4.8 Scénarios de validation (étape 18)

**Scénario 1 – Test de charge k6 à 100 req/s sur l'API Node.js**

| Indicateur | Résultat |
|---|---|
| Requêtes envoyées | **17 999** en 3 min |
| Débit | **99,99 req/s** |
| Requêtes en échec | **0,00 %** |
| Latence moyenne / p95 | 4,89 ms / **16,94 ms** |
| Seuils (`p95 < 500 ms`, échecs < 5 %) | ✅ respectés |

![Résultat k6](captures/23_k6_resultat.png)

Le compteur de requêtes du dashboard Node.js passe à **29,4 K** après les tests de charge :

![Dashboard Node.js après la charge](captures/24_dashboard_nodejs_charge.png)

**Scénario 2 – NullPointerException dans Spring Boot** : le log apparaît immédiatement dans Loki (capture 18) et l'alerte 5xx se déclenche (captures 22, 25, 26 et 27).

**Scénario 3 – Arrêt du conteneur Laravel** (`docker stop laravel-backend`) : la cible `laravel-app` passe **DOWN** (0/1 up), et `up{job="laravel-app"}` passe à **0**.

![Laravel DOWN](captures/28_laravel_down_up0.png)

L'alerte `InstanceDown` (`up == 0` pendant 30 s, sévérité `critical`) passe en **FIRING** :

![InstanceDown](captures/29_alert_instance_down.png)

### 4.9 Exercices d'approfondissement (étape 19)

**Exercice 1 – Histogramme SQL (Node.js)** : la métrique `nodejs_sql_query_duration_seconds` mesure la requête `sales_report_by_city` (JOIN + GROUP BY sur 50 000 commandes). Résultat : p50 ≈ 135 ms, p95 ≈ 240 ms.

![Exercice 1 – Histogramme SQL](captures/30_exercice1_histogram_sql.png)

**Exercice 2 – Alerte critique mémoire > 85 % pendant 2 minutes** : la règle `Mémoire JVM > 85 % (critique)` (`For 2m`, label `severity=critical`) passe en **Firing** pour `application=spring-backend-api` après le remplissage de la heap via `/api/memory`.

![Exercice 2 – Alerte mémoire > 85 %](captures/31_exercice2_alerte_memoire.png)

---

## 5. Requêtes principales

| Objectif | Requête |
|---|---|
| RPS Node.js par route | `sum(rate(nodejs_http_requests_total[1m])) by (route)` |
| Heap JVM | `jvm_memory_used_bytes{area="heap"}` |
| Latence moyenne | `rate(http_request_duration_seconds_sum[5m]) / rate(http_request_duration_seconds_count[5m])` |
| Erreurs par statut (Node.js) | `sum(nodejs_http_requests_total) by (status)` |
| Temps SQL moyen (Laravel / Eloquent) | `rate(laravel_db_query_duration_seconds_sum[5m]) / rate(laravel_db_query_duration_seconds_count[5m])` |
| Histogramme SQL p95 (exercice 1) | `histogram_quantile(0.95, sum(rate(nodejs_sql_query_duration_seconds_bucket[5m])) by (le, query))` |
| Alerte 5xx > 5 % | `sum(rate(http_requests_total{status=~"5.*"}[5m])) / sum(rate(http_requests_total[5m])) > 0.05` |
| Alerte heap > 85 % (exercice 2) | `sum by (application)(jvm_memory_used_bytes{area="heap"}) / sum by (application)(jvm_memory_max_bytes{area="heap"} > 0) > 0.85` |
| Logs Node.js (LogQL) | `{container_name="nodejs-backend"}` |
| Erreurs 500 Spring (LogQL) | `{container_name="spring-backend"} \|= "status=500"` |

## 6. Difficultés rencontrées et solutions

| Difficulté | Cause | Solution |
|---|---|---|
| Échec de `composer create-project laravel/laravel:^11.0` | Composer 2.9+ bloque les versions affectées par des avis de sécurité (Laravel 11 n'est plus maintenu) | Passage à **Laravel 12** (`^12.0`), sans changement de code grâce à la même structure `bootstrap/app.php` |
| Test k6 limité à 58 req/s, avec timeouts | La route `/api/report` exécute une requête SQL **synchrone** qui bloque l'event loop Node.js | Charge limitée aux routes légères. Le phénomène est visible sur le panneau *Lag de l'event loop*. |
| Avertissements Loki `entry too far behind` | Promtail lisait aussi les anciens logs des conteneurs d'autres labs | Filtre `docker_sd_configs` sur le label `com.docker.compose.project=lab14` |
| Bandeau Grafana « Ruler API is not available for Prometheus » | Un Prometheus classique ne fournit ses règles qu'en lecture | Sans conséquence : les règles sont bien lues (5 règles visibles) |
| Conteneurs `Exited (255)` | Arrêt de Docker Desktop (veille ou redémarrage du PC) | `docker-compose up -d` |

## 7. Réponse à la question de réflexion

**Quels sont les compromis entre logs textuels non structurés et logs JSON structurés ?**

- **Performance à l'écriture** : le texte brut est moins coûteux (simple concaténation), alors que le JSON demande une sérialisation et un échappement, donc un peu plus de CPU et d'allocations mémoire.
- **Stockage** : le JSON est plus volumineux, car les noms de clés sont répétés sur chaque ligne (+30 à +100 %). Une stack trace Java complète (capture 18) le montre bien. La compression des chunks de Loki réduit fortement cet écart.
- **Coût et fiabilité de la recherche** : avec du texte brut, il faut des expressions régulières fragiles et coûteuses, propres à chaque format, et le moindre changement de format casse les requêtes et les alertes. Avec du JSON, `| json` extrait les champs de façon générique et permet des filtres typés (`status >= 500`), des agrégations par champ et la **corrélation** logs ↔ traces par `trace_id` (capture 18).
- **Indexation** : Loki n'indexe que les labels, quel que soit le format. Il faut garder en labels des valeurs à faible cardinalité (conteneur, service, niveau) et laisser les champs à forte cardinalité (`trace_id`, `user_id`) dans le corps JSON.

**Conclusion** : le JSON structuré coûte un peu plus de CPU et de stockage, mais il rend l'analyse plus fiable, plus rapide et automatisable. C'est le choix retenu en production.

## 8. Grille d'évaluation – auto-contrôle

| Critère | Points | Preuves |
|---|---|---|
| Instrumentation correcte des 3 API | /5 | captures 03, 04, 05 et section 3.5 |
| Configuration fonctionnelle de Prometheus et Docker Compose | /5 | captures 02, 06 à 10 |
| Tableaux de bord Grafana et requêtes PromQL | /5 | captures 11 à 15 et section 5 |
| Centralisation des logs Loki et scénarios de validation | /5 | captures 16 à 31 |

## 9. Arrêt

```powershell
docker-compose down       # ajouter -v pour supprimer aussi le volume Grafana (dashboards, alertes)
```
