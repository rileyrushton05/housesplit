# HouseSplit

[![CI](https://github.com/rileyrushton05/housesplit/actions/workflows/ci.yml/badge.svg)](https://github.com/rileyrushton05/housesplit/actions/workflows/ci.yml)

A web app for splitting shared subscriptions (Netflix, Spotify etc.) between housemates, built as four microservices and deployed on Google Kubernetes Engine.

One person pays each provider and everyone else on that subscription owes them an even share every billing cycle. HouseSplit tracks who has paid, works out who owes who, and suggests the payments that settle the house up. I built it for my own house because we kept losing track of who owed what.

It started as my individual project for INFS3208 Cloud Computing at the University of Queensland (2026), where the focus was a scalable, highly available app on Kubernetes.

![The overview tab: balances, settle up, activity feed, spending chart and shame board](docs/screenshots/overview.png)

## Features

- Accounts with a nickname per housemate, and a house you join with an invite link or code
- Subscriptions with a cost, billing cycle and the housemates on it, split evenly
- Payments marked as paid each cycle, with a payment history for every subscription
- Payments go overdue automatically when a cycle passes unpaid
- Balances showing what you owe and what you're owed
- Settle up: suggested payments that clear the house's debts
- Shame board ranking housemates by how long they take to pay
- Monthly spending total and a trend chart of past cycles (Chart.js)
- "Used this month" marks, with a "maybe cancel this?" flag on subscriptions nobody uses
- A live activity feed that updates across browsers without a refresh

| Subscriptions | Payment history |
|---|---|
| ![Subscription cards with the "maybe cancel" flag on Amazon Prime](docs/screenshots/subscriptions.png) | ![Netflix payment history, with one overdue payment](docs/screenshots/history.png) |

## Architecture

![HouseSplit architecture on GKE](docs/architecture.png)

| Service | What it does |
|---|---|
| **web** (Nginx) | Serves the frontend and routes `/api/core/` and `/api/insights/` to the two APIs |
| **core-api** (PHP-FPM) | Logins, houses, subscriptions, payments: everything that writes data |
| **insights-api** (PHP-FPM) | Read-only derived data: balances, settle up, shame board, totals, trend, cancel flags, feed |
| **worker** (PHP CLI) | Generates billing cycles, marks payments overdue and handles recalculation jobs |
| **MariaDB** | The source of truth: 8 tables, money stored as integer cents |
| **Redis** | Sessions, caching, the activity feed and the job queue |

### What Redis does

- **Sessions** are stored in Redis, so the APIs keep no state and any replica can handle any request.
- **Cache-aside for balances and the shame board**, with a 5 minute TTL. Writes that change balances delete the house's cached values, so the next read recalculates them.
- **Activity feed** as a capped list (`LPUSH` + `LTRIM`) that the browser polls every 5 seconds.
- **Job queue**: core-api pushes recalculation jobs and the worker takes them with `BRPOP`, so each job goes to exactly one worker.

Redis runs without persistence because everything in it can be rebuilt from MariaDB.

## Running on Kubernetes

The manifests in `k8s/` run each app service as a Deployment with 2 replicas, MariaDB as a StatefulSet with a persistent volume, and a LoadBalancer Service in front of `web`.

- **Scaling:** the APIs are stateless, so `kubectl scale` adds or removes replicas while the app keeps running.
- **Reliability:** each app service has 2 replicas, so if a pod or a node goes down, the other replica keeps serving while Kubernetes recreates the lost one. The database is the exception (see Limitations).
- **Zero-downtime rolling updates:** `maxUnavailable: 0`, so a new pod must pass its readiness probe before an old one is removed. Liveness probes restart stuck containers.
- **No dropped requests on GKE:** each pod waits 15 seconds in a `preStop` hook before shutting down. Without it, rolling updates on GKE returned 502s, because traffic was still routed to pods that had already stopped.
- **Rollback:** `kubectl rollout undo` returns to the previous version.
- **Safe with two workers:** a unique key on `(subscription_id, period_start)` means two worker replicas can't create the same billing cycle twice.

## Design decisions

- **Two APIs instead of one:** writes and reads are split, so the read-heavy insights side can scale on its own.
- **Money as integer cents:** avoids floating point rounding errors.
- **Greedy settle up:** the biggest debtor pays the biggest creditor, then it repeats. This clears every debt in at most n - 1 payments, but it doesn't always find the absolute minimum number of payments, which is a much harder problem.
- **Polling instead of websockets** for the activity feed: simpler, and a few seconds of delay is fine for this app.
- **One shared database:** each service owns its own tables by convention, which kept the project a manageable size.
- **CSRF protection:** the session cookie is `SameSite=Lax`, and core-api only accepts changes sent as JSON. A form on another website can't send JSON, so it can't make changes as a logged-in user.

## Limitations

- **MariaDB and Redis run as single replicas**, so the database is the one part that isn't highly available. If the `db-0` pod restarts, the app is down until it's back, though no data is lost because it's on a persistent volume. A replicated database (or a managed one like Cloud SQL) would fix this.
- **No HTTPS.** The demo is served over plain HTTP on the load balancer's IP, so the session cookie can't use the `Secure` flag. A real deployment would put an Ingress with a TLS certificate in front.
- **No rate limiting on login**, so passwords could be guessed by brute force.
- **No live demo.** The GKE cluster is deleted when it's not in use to save credit.

## Tests and CI

The settle-up algorithm has PHPUnit tests in `services/tests`, checking that the suggested payments leave everyone square in at most n - 1 payments. GitHub Actions runs them on every push, and also builds every Docker image. The PHP build stage runs `php -l` on every file, so a syntax error fails the build.

To run the tests without installing PHP:

```bash
docker run --rm -v "$PWD/services":/app -w /app composer:2 sh -c "composer install && vendor/bin/phpunit"
```

## Run it locally

You need Docker with Docker Compose.

```bash
# copy the settings file (the defaults work locally)
cp .env.example .env

# build and start everything
docker compose up --build
```

The app is on http://localhost:8080 and phpMyAdmin is on http://localhost:8081.

To fill it with a demo house, run `bash seed.sh http://localhost:8080` from the repo folder once it's up (it needs `curl` and `jq`), then log in as `riley` with the password `password123`. Every date in the demo is worked out from today, so it always looks like a house that's been using the app for a few months.

## Deploy to GKE

Every command is in `commands.sh` with a comment explaining it, split into one-time setup, deploy, demo (load balancing, scaling, reliability, rolling update and rollback) and teardown.

In short: create an Artifact Registry repo and a 2-node GKE cluster, build and push the images from Cloud Shell, then run `kubectl apply -f k8s/`.

GKE costs money while it runs, so follow the teardown section and delete the cluster when you're done.

## Project structure

```
web/                 Nginx config, Dockerfile and the frontend (HTML, CSS, JavaScript)
services/            PHP code for core-api, insights-api and worker, one multi-stage Dockerfile, and the tests
database/init.sql    database schema
k8s/                 Kubernetes manifests
docker-compose.yml   local development, and building the images
commands.sh          every deployment and demo command, with comments
seed.sh              demo data
.github/workflows/   CI: tests and image builds
```

## How I built it (AI use)

I built this with Claude (Anthropic) as a tutor and reviewer.

- **My own work:** I came up with the idea and the features and made the design decisions: the tabs layout, a StatefulSet for the database, 2 replicas of each service, building images in Cloud Shell, and deleting the cluster between sessions to save credit. I wrote the final code, tested the app myself in the browser and did all the GCP work.
- **What Claude did:** it explained concepts and helped me write the code and config as I built each feature: the PHP services, SQL schema, frontend, Dockerfiles, Compose file, Kubernetes manifests and scripts. It reviewed my code as I went and found many errors. While I was developing locally, it also ran Docker, minikube and automated browser tests on my machine to check that features worked.
- **Problems it helped me diagnose:** a slow "Got it" button caused by a double page reload; images built on Apple Silicon (arm64) not running on GKE (amd64); Cloud Shell image pushes failing, fixed with a retry loop; and 502s during rolling updates, fixed with the `preStop` sleep.
