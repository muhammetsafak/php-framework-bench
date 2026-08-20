# php-framework-bench

Seven PHP frameworks, one PHP binary, one server stack, one set of routes.
Latest stable release of each, measured under identical load in isolated
containers.

| Candidate | Version | Notes |
|---|---|---|
| Laravel | 13.26.1 | Eloquent, Blade |
| Symfony | 8.1.4 (framework-bundle) | Doctrine ORM, Twig |
| CodeIgniter | 4.7.4 | CI Model, CI View |
| Yii2 | 2.0.55 | ActiveRecord, Yii View |
| Phalcon | 5.19.0 | C extension; Model, Volt |
| Laminas MVC | 3.8.0 | laminas-db TableGateway, laminas-view |
| Slim | 4.15.2 | **no data layer, no template engine of its own** |

The point of this repository is not the ranking. It is that the ranking can be
re-derived: every number in the report comes out of `bench/run.sh` and every
raw run is committed under `results/`.

## Running it

```sh
./bench/build.sh                     # build all images (Phalcon compiles, ~10 min)
STAMP=$(date -u +%F) ./bench/run.sh --all
STAMP=$(date -u +%F) ./bench/static-metrics.sh
node bench/report.mjs $(date -u +%F)
```

`./bench/run.sh --smoke <framework>` runs one short measurement against one
candidate — use it to check the harness before spending three hours.

## Protocol

* **One PHP.** 8.4.24, the highest version all seven install on. Symfony 8.1
  requires `>=8.4.1`; `laminas/laminas-mvc` 3.8 accepts `~8.4.0` and no higher.
  The window is exactly one minor version wide.
* **One opcache, one php.ini, one php-fpm pool** (`pm=static`,
  `pm.max_children=8`), one nginx config. JIT is off — no candidate documents
  it as a production step, and enabling it would add a second variable.
* **One nginx server block** with no `try_files` and no static file serving:
  every request goes straight to the front controller, so the web-server side
  is byte-identical for all seven.
* **Production mode, as each project documents it.** `php artisan
  config:cache route:cache view:cache optimize`; `APP_ENV=prod` +
  `cache:warmup`; `CI_ENVIRONMENT=production` + `spark optimize`;
  `YII_DEBUG=false` + schema cache; Laminas config and module-map caches; Slim
  route cache; Volt compiled ahead of the measurement.
* **Same install flags**: `composer install --no-dev --optimize-autoloader
  --classmap-authoritative`.
* **CPU isolation**: php-fpm on cores 0-3, nginx on 4-5, MySQL on 6-7, the load
  generator on 8-11. One candidate runs at a time.
* **Repetitions**: 5 × 30 s at 64 connections per scenario. Candidate order is
  reshuffled every repetition so thermal drift cannot settle on one framework.
  Every repetition re-creates the container, warms it up (`/json`, `/db`,
  `/template`), and discards the warm-up traffic.
* **Reported value is the median across repetitions**, never the best run.
  Latency is p50/p95/p99, never a mean.
* **Every scenario is proved to answer HTTP 200 before it is measured.** A
  non-200 is written to `results/<date>/anomalies.jsonl` and travels into the
  report.

## Scenarios

All seven candidates register **exactly 50 routes** in the same order, with the
parameterised route at position 47.

| Route | What it measures |
|---|---|
| `/plaintext` | dispatch and response, no serialisation, no data |
| `/json` | the same plus JSON serialisation |
| `/route/{id}` | a lookup in a 50-entry routing table |
| `/db` | one row by primary key, through the framework's own data layer |
| `/db/list?n=20` | 20 rows, same layer |
| `/template` | 100 rows rendered by the framework's own template engine, escaping on, **no database** |
| `/pipeline` | five middleware layers, each adding a response header |
| `/introspect` | not load tested: included files, peak memory, boot time |

## Where the comparison is not clean, and why

These are written down rather than smoothed over.

1. **The extension set forks once.** Phalcon requires `ext-psr`, and `ext-psr`
   makes Symfony fatal on PHP 8.4 — the C extension declares the PSR interfaces
   without the parameter types the userland packages use. Phalcon therefore runs
   on `pfb/base-phalcon`, everything else on `pfb/base`. Same PHP build, same
   opcache, same pool; two extra extensions on one candidate.
2. **`ext-mysqli` is installed for everyone** because CodeIgniter 4 has no PDO
   driver. The other six do not use it.
3. **Middleware is not the same concept in all seven.** CodeIgniter filters and
   Yii2 action filters are scoped to a route and cost the other scenarios
   nothing. Symfony, Laminas and Phalcon have no per-route pipeline: the
   documented equivalent is a global event listener, so all five layers are
   consulted on every request in those apps and return early. That is their
   architecture, not a handicap invented here.
4. **Slim brings no data layer and no template engine.** `/db` runs on raw PDO
   and `/template` on `slim/php-view`. Slim is doing less framework work than
   the others in those two scenarios.
5. **Laravel's routes are registered with no middleware group**, which is what
   makes them comparable — a fresh route in the other six runs no session and
   no CSRF check either. Laravel's own default for a browser route is the `web`
   group. The extra `/web/json` route measures what that group costs, with the
   file session driver (Laravel's shipped default is `database`, which would add
   a read and a write per request on top).
6. **Laminas's official skeleton has not been released for PHP 8.4.**
   `laminas/laminas-mvc-skeleton` 2.4.0 declares `~8.1.0 || ~8.2.0 || ~8.3.0`,
   so it installs only with `--ignore-platform-req=php`. The component it boots,
   `laminas/laminas-mvc` 3.8.0, does accept `~8.4.0`.
7. **Yii2 is still 2.0.x.** Yii3 has no stable release, so the latest stable
   Yii is a line whose architecture predates the others' current versions.
8. **The host is a Docker Desktop VM on Apple Silicon.** Absolute numbers do not
   represent bare-metal production. Relative comparison between candidates is
   valid: they share the same VM, the same cores and the same run.

## Layout

```
docker/     base image, Phalcon image, nginx, load generator, php/opcache/fpm config
apps/       one directory per candidate — official skeleton plus the shared routes
db/         the 10.000-row fixture, seeded deterministically
bench/      build.sh, run.sh, static-metrics.sh, report.mjs, scenarios.json
results/    raw oha JSON, summary.json, summary.csv, anomalies.jsonl
```

## Licence

MIT.
