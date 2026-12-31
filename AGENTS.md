# AGENTS.md

High-signal guidance for OpenCode sessions working in this repo.

## Commands

```bash
composer test                 # Run all tests (vendor/bin/pest)
composer test:coverage        # Tests + coverage, min 70%
composer lint                 # Pint check (does not modify)
composer format               # Pint auto-fix
composer rector               # Rector apply (PHP 8.2 idioms, src/)
composer rector:check         # Rector dry-run — fails if src/ drifts from 8.2 idioms
composer rector:downgrade     # Rector downgrade probe to PHP 8.2 (mutates src/, use in CI with git diff)

vendor/bin/pest tests/Unit/NodeAddressCacheTest.php          # Single file
vendor/bin/pest --filter=testName                            # Single test
vendor/bin/pest tests/Feature/Orchestra                      # Directory
```

CI runs `lint` as a gate before the test matrix. Always run `composer lint` before `composer test` locally.

## Tests require live Redis Sentinel

Tests do NOT mock Redis. A real Sentinel cluster must be running or tests will hang/fail.

```bash
docker compose up -d          # Root compose file: master 6380, replicas 6381/6382, sentinel 26379, standalone 6379
docker compose down           # Stop
```

All Redis services use password `test`. Two compose files exist:
- `docker-compose.yml` — local dev, hardcoded ports (use this for local testing)
- `tests/ci/docker-compose.yml` — CI only, ports via env vars, do not call directly

The same compose file also ships a Valkey bench (:6385-6388) — no dedicated Valkey tests; the suite is re-run against it in CI (`tests-valkey` job) via env vars.

Gotcha: `redis` (standalone) binds host port 6379. If anything else holds it locally (e.g. an SSH tunnel), its tests fail with `WRONGPASS` no matter the code. Workaround: `docker run -d -p 16379:6379 redis:alpine redis-server --requirepass "test" --port 6379` then `REDIS_STANDALONE_PORT=16379 composer test`.

## TLS tests

```bash
./tests/tls/generate-certs.sh && docker compose -f docker-compose.yml -f docker-compose.tls.yml up -d
```
Adds `tls-main` (Redis TLS :6393) and `tls-sentinel` (Sentinel TLS :26383, monitors `tls-master` over TLS, requires `tls-replication yes`). `tests/Feature/TlsConnectionTest.php` skips when the overlay is down.

## Chaos tests (toxiproxy)

```bash
docker compose -f docker-compose.yml -f docker-compose.chaos.yml up -d   # overlay: toxiproxy API :8474, proxies 16380/16381/16382
vendor/bin/pest --group=toxiproxy                                        # run only the chaos tests
```

The overlay gives Sentinel a quorum of 1, a 5000 ms down-after and a 5000 ms failover-timeout, so cutting the master proxy triggers a real promotion and the post-failover cool-down is only ~10 s (tests may trigger promotions back-to-back). The 5000 ms down-after gives 5x headroom over the worst Sentinel ping-reply jitter observed on Docker Desktop (~1 s); a lower value self-sustains sdown/odown flapping even when idle. Chaos tests skip automatically when the overlay is not running.

`SoakTest.php` (group `soak`, ~20 s) asserts bounded memory/FD growth across 300 uncached `resolve()` calls and 2 forced failovers. It skips unless `SOAK=1` — run via `composer test:soak` or the chaos CI job, never in the default suite.

`tests/Feature/Octane/SoakTest.php` (group `octane-soak`) boots a **real** Octane/Swoole server via `vendor/bin/testbench octane:start` and asserts bounded memory/FD growth on the live worker across 1000 requests (sequential + concurrent bursts). Requires `ext-swoole` + `laravel/octane` (installed on the fly by the dedicated CI job, never in require-dev — it would break the multi-version matrix). Config/endpoint come from `workbench/app/Providers/OctaneSoakProvider.php`, guarded by `OCTANE_WORKER=1` so the in-process suite is untouched. Skips unless `OCTANE_SOAK=1` — run via `composer test:octane`.

## Test wiring

`tests/TestCase.php` defines two connections for comparison testing:
- `phpredis-sentinel` — Sentinel-backed connection
- `redis` — standalone Redis (uses `REDIS_STANDALONE_PORT`, not the master port)

Pest helpers in `tests/Pest.php`: `getRedisSentinelConnection()` / `getRedisConnection()`.
Retry delays are overridden to 1ms in `TestCase` for speed.

## Horizon tests are conditional

`tests/Feature/Horizon/*` runs only when `laravel/horizon` is installed. CI has a dedicated job (`tests-without-horizon`) that removes Horizon and excludes those tests via a PHP file filter. If you remove Horizon locally, expect those tests to be skipped/excluded.

## SonarCloud

Config lives in `sonar-project.properties` — organization must stay `goopil` (the project key `Goopil_laravel-redis-sentinel` only exists there; any other org silently drops the scan). Rule exclusions: S3011 (all files — reflection access to private members is a legitimate test pattern, `setAccessible` is a no-op on PHP 8.1+), S3776/S138 (tests only — E2E Pest closures are verbose by design). The dashboard only refreshes when a scan runs and nothing in CI triggers one currently: before acting on SonarCloud numbers, check the issue dates in the report — a stale report describes code that no longer exists.

## Architecture

- `RedisSentinelManager` extends Laravel's `RedisManager`; registers the `phpredis-sentinel` driver via `RedisSentinelConnector`.
- `RedisSentinelConnection` extends `PhpRedisConnection` and implements read/write splitting with per-execution-context state (`src/Context/`): each coroutine (Swoole/OpenSwoole) or worker process owns its master/replica clients, stickiness and transaction level. The per-command swap still mutates `$this->client` but targets context clients and restores the previous value; split mode creates per-context clients lazily, non-split keeps the shared constructor client.
- The Sentinel resolution breaker lives in the `GuardsSentinelResolution` trait; its static state is per consuming class and tests reset it via reflection on `RedisSentinelConnector`.
- Retry logic lives in the `Retryable` trait (shared by connection + connector): `shouldRetry()` decides replay (retryable transport error AND message matching `retryMessages`), `registerFailure()` handles count → `onFail` → limit → `onMaxFail`/`throw` → backoff. Any other `Throwable` — e.g. exceptions raised inside user callbacks — propagates immediately, never replayed.
- `NodeAddressCache` is an in-memory singleton — not shared across workers/processes, but persists between requests in Octane. Stale cache can mask failovers in long-running processes.
- `RedisSentinelServiceProvider` overrides Laravel's global `redis`/`redis.connection` bindings by default (`override_laravel_redis: true`). Disabling this breaks Horizon compatibility — Horizon resolves Redis through the global binding.
- Read-only command allowlist is hardcoded in `RedisSentinelConnection::READ_ONLY_COMMAND` (not configurable).

## Conventional Commits required

Releases are automated via `release-please` (config: `release-please-config.json`, state: `.release-please-manifest.json`; runs on `main` after the Tests workflow passes).
- `feat:` → minor, `fix:` → patch, `BREAKING CHANGE` footer → major
- Branch `dev-*` triggers CI but does not release
- Releases ship as a `chore(main): release X.Y.Z` PR; merging it creates the tag + GitHub release

## Dist export (.gitattributes)

Dist archives (Packagist zip/tar) ship only `src/`, `config/`, `composer.json` and `LICENSE` — everything else needs an `export-ignore` entry. When adding a root-level file or directory, add it to `.gitattributes` or it ends up in user installs; matching is case-sensitive (`README.md`, not `readme.md`). Verify what an export contains with `git archive --format=tar HEAD | tar -t`.

## Style

- Pint with `laravel` preset (PSR-12)
- Type-hint all parameters and return types
- PHPDoc blocks on complex methods only
- No comments unless explaining non-obvious intent (see `RedisSentinelConnection` header for the nested-retry avoidance rationale)
