<?php

namespace Goopil\LaravelRedisSentinel\Concerns;

use Goopil\LaravelRedisSentinel\Context\ConnectionContext;
use Goopil\LaravelRedisSentinel\Context\ExecutionContext;
use Goopil\LaravelRedisSentinel\Events\RedisSentinelResolutionBreakerOpen;
use Goopil\LaravelRedisSentinel\Exceptions\ConfigurationException;
use Throwable;

/**
 * Sentinel resolution circuit breaker: repeated Sentinel unreachability for a
 * cluster temporarily suppresses further resolution attempts instead of hammering
 * every node on each request.
 *
 * State is static and lives per consuming class — adding the trait to another class
 * gives it an independent breaker (tests reset the connector's state via reflection
 * on RedisSentinelConnector).
 */
trait GuardsSentinelResolution
{
    private const BREAKER_THRESHOLD = 2;

    private const BREAKER_COOLDOWN_SECONDS = 5.0;

    /**
     * Per-cluster Sentinel resolution breaker state, keyed by node cache key
     * (service + Sentinel endpoints): one cluster's outage must never block
     * another cluster's resolution. An absent entry means the breaker is closed.
     *
     * @var array<string, array{failures: int, openedAt: ?float, lastException: ?Throwable}>
     */
    private static array $resolutionBreakers = [];

    /**
     * Execution-context store for the telemetry reentry flag, shared by every
     * connector instance (the manager's bind() registration news one up per
     * resolution, so per-instance stores could not see each other's flag and a
     * manager-reentrant listener would recurse). ExecutionContext scopes the
     * flag per coroutine under Swoole/OpenSwoole via coroutine storage, and to
     * the process otherwise — the same-context suppression both cases need.
     */
    private static ?ConnectionContext $telemetryContext = null;

    private static function telemetryContext(): ConnectionContext
    {
        return self::$telemetryContext ??= new ExecutionContext;
    }

    /**
     * Rethrow the stored resolution error while the breaker is open. The outer
     * (pre-retry) guard emits the breaker-open event and logs; the inner guard
     * runs mid-retry-loop with emit: false.
     *
     * @throws Throwable the stored resolution failure
     */
    private function guardSentinelResolution(string $key, string $service = '', string $method = '', bool $emit = true): void
    {
        $breaker = self::$resolutionBreakers[$key] ?? null;

        if ($breaker === null || $breaker['openedAt'] === null) {
            return;
        }

        if ((microtime(true) - $breaker['openedAt']) >= self::BREAKER_COOLDOWN_SECONDS) {
            unset(self::$resolutionBreakers[$key]);

            return;
        }

        $lastException = $breaker['lastException'];

        if ($lastException !== null) {
            $telemetry = self::telemetryContext()->storage();
            $flag = 'breaker-telemetry-'.$key;

            // Reentry guard: a synchronous listener (or Redis-backed log channel)
            // resolving the same unresolved connection re-enters this guard while
            // the breaker is open; without the flag recursion only ends at memory
            // exhaustion. Cleared in finally so independent commands keep receiving
            // telemetry; coroutine-scoped storage keeps concurrent coroutines
            // independent while the breaker state itself stays shared.
            if ($emit && ! isset($telemetry[$flag])) {
                $telemetry[$flag] = true;

                try {
                    $this->dispatchSafely(new RedisSentinelResolutionBreakerOpen($service, $lastException, $method));

                    $this->log($method.' - resolution suppressed by breaker', [
                        'service' => $service,
                        'method' => $method,
                        'reason' => $lastException->getMessage(),
                    ], 'warning');
                } finally {
                    unset($telemetry[$flag]);
                }
            }

            throw $lastException;
        }
    }

    private function recordSentinelFailure(string $key, Throwable $exception): void
    {
        // Only Sentinel unreachability (connectToSentinel exhausting all hosts) opens the breaker;
        // a reachable Sentinel that has no master/replicas for the service is not a Sentinel outage.
        if (! $exception instanceof ConfigurationException) {
            return;
        }

        $breaker = self::$resolutionBreakers[$key] ?? ['failures' => 0, 'openedAt' => null, 'lastException' => null];
        $breaker['failures']++;
        $breaker['lastException'] = $exception;

        if ($breaker['failures'] >= self::BREAKER_THRESHOLD) {
            $breaker['openedAt'] = microtime(true);
        }

        self::$resolutionBreakers[$key] = $breaker;
    }

    private function recordSentinelSuccess(string $key): void
    {
        unset(self::$resolutionBreakers[$key]);
    }
}
