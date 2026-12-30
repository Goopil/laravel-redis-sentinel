<?php

use Goopil\LaravelRedisSentinel\Connectors\NodeAddressCache;
use Goopil\LaravelRedisSentinel\Connectors\RedisSentinelConnector;
use Goopil\LaravelRedisSentinel\Context\ConnectionContext;
use Goopil\LaravelRedisSentinel\Context\ExecutionContext;
use Goopil\LaravelRedisSentinel\Events\RedisSentinelResolutionBreakerOpen;
use Goopil\LaravelRedisSentinel\Exceptions\ConfigurationException;
use Illuminate\Support\Facades\Event;

const BREAKER_TEST_HOST = '127.0.0.1';

function breakerConnector(int &$calls, int $failuresBeforeSuccess = PHP_INT_MAX, ?ConnectionContext $context = null): RedisSentinelConnector
{
    // failuresBeforeSuccess defaults to PHP_INT_MAX so the connector never succeeds (all Sentinels unreachable);
    // a positive value fails that many resolutions before returning a working Sentinel.
    return new class($calls, $failuresBeforeSuccess, $context) extends RedisSentinelConnector
    {
        public function __construct(public int &$calls, public int $failuresBeforeSuccess, ?ConnectionContext $context)
        {
            parent::__construct(app(NodeAddressCache::class), app('config'), $context);
        }

        public function getMasterAddress(array $config, bool $refresh = false): array
        {
            return parent::getMasterAddress($config, $refresh);
        }

        protected function connectToSentinel(array $config): RedisSentinel
        {
            $this->calls++;

            if ($this->calls > $this->failuresBeforeSuccess) {
                $sentinel = Mockery::mock(RedisSentinel::class);
                $sentinel->shouldReceive('master')->andReturn(['ip' => '127.0.0.1', 'port' => 6379]);

                return $sentinel;
            }

            throw new ConfigurationException('No reachable Redis Sentinel host found.');
        }
    };
}

test('breaker fails fast after threshold failures and records per-attempt count', function () {
    $calls = 0;
    $connector = breakerConnector($calls);

    $master = null;

    try {
        $connector->getMasterAddress(['sentinel' => ['service' => 'master', 'host' => BREAKER_TEST_HOST]]);
    } catch (Throwable $e) {
        $master = $e;
    }

    expect($master)->toBeInstanceOf(ConfigurationException::class)
        ->and($calls)->toBe(2);

    $start = microtime(true);

    try {
        $connector->getMasterAddress(['sentinel' => ['service' => 'master', 'host' => BREAKER_TEST_HOST]]);
    } catch (Throwable $e) {
        $master = $e;
    }

    expect($master)->toBeInstanceOf(ConfigurationException::class)
        ->and($calls)->toBe(2)
        ->and((microtime(true) - $start) * 1000)->toBeLessThan(50.0);
});

test('breaker closes after the cooldown and a full resolution cycle runs again', function () {
    $calls = 0;
    $connector = breakerConnector($calls);

    try {
        $connector->getMasterAddress(['sentinel' => ['service' => 'master', 'host' => BREAKER_TEST_HOST]]);
    } catch (Throwable) {
    }

    expect($calls)->toBe(2);

    $openedAt = new ReflectionProperty(RedisSentinelConnector::class, 'resolutionBreakers');
    $state = $openedAt->getValue();
    $key = array_key_first($state);
    $state[$key]['openedAt'] = microtime(true) - 10.0;
    $openedAt->setValue(null, $state);

    try {
        $connector->getMasterAddress(['sentinel' => ['service' => 'master', 'host' => BREAKER_TEST_HOST]]);
    } catch (Throwable) {
    }

    expect($calls)->toBe(4);
});

test('a successful resolution resets the breaker counter', function () {
    $calls = 0;
    $connector = breakerConnector($calls, 1);

    $master = $connector->getMasterAddress(['sentinel' => ['service' => 'master', 'host' => BREAKER_TEST_HOST]]);

    expect($master)->toBeArray()
        ->and($calls)->toBe(2);

    $failures = new ReflectionProperty(RedisSentinelConnector::class, 'resolutionBreakers');

    expect($failures->getValue())->toBe([]);
});

test('a cluster outage does not block other clusters', function () {
    $calls = 0;
    $connector = breakerConnector($calls);

    // Trip the breaker on cluster A (127.0.0.1 endpoints)
    try {
        $connector->getMasterAddress(['sentinel' => ['service' => 'master', 'host' => BREAKER_TEST_HOST]]);
    } catch (Throwable) {
    }

    expect($calls)->toBe(2);

    // Cluster B (different Sentinel host) must still attempt a real resolution
    try {
        $connector->getMasterAddress(['sentinel' => ['service' => 'master', 'host' => '127.0.0.2']]);
    } catch (Throwable) {
    }

    expect($calls)->toBe(4);
});

test('a breaker-suppressed resolution emits exactly one breaker-open event', function () {
    Event::fake([RedisSentinelResolutionBreakerOpen::class]);

    $calls = 0;
    $connector = breakerConnector($calls);

    foreach ([1, 2] as $i) {
        try {
            $connector->getMasterAddress(['sentinel' => ['service' => 'master', 'host' => BREAKER_TEST_HOST]]);
        } catch (Throwable) {
        }
    }

    // Call 1 opens the breaker (its suppressed attempts are surfaced by the
    // retry loop's own failure events); call 2 is suppressed by the outer
    // guard, which must emit the breaker-open event exactly once.
    expect($calls)->toBe(2);

    Event::assertDispatchedTimes(RedisSentinelResolutionBreakerOpen::class, 1);
    Event::assertDispatched(fn (RedisSentinelResolutionBreakerOpen $event) => $event->service === 'master'
        && $event->context === 'getMasterAddress'
        && $event->exception instanceof ConfigurationException);
});

test('a listener re-entering the open breaker does not re-emit telemetry', function () {
    $calls = 0;
    $connector = breakerConnector($calls);
    $config = ['sentinel' => ['service' => 'master', 'host' => BREAKER_TEST_HOST]];
    $emissions = 0;
    $reentries = 0;

    // Real dispatcher: a synchronous listener that touches the same unresolved
    // connection re-enters the open breaker through a fresh resolution attempt;
    // it must not re-emit telemetry, or recursion only ends at memory exhaustion.
    Event::listen(RedisSentinelResolutionBreakerOpen::class, function () use ($connector, $config, &$emissions, &$reentries) {
        $emissions++;

        if (++$reentries < 3) {
            try {
                $connector->getMasterAddress($config);
            } catch (Throwable) {
                // The reentrant resolution fails like any other; irrelevant here.
            }
        }
    });

    foreach ([1, 2] as $i) {
        try {
            $connector->getMasterAddress($config);
        } catch (Throwable) {
        }
    }

    expect($emissions)->toBe(1)
        ->and($calls)->toBe(2);
});

test('an independent execution context re-entering the open breaker emits its own telemetry', function () {
    $calls = 0;
    $config = ['sentinel' => ['service' => 'master', 'host' => BREAKER_TEST_HOST]];
    $bEntered = false;
    $emissionsFromB = 0;

    $connectorA = breakerConnector($calls);
    // Stands in for a concurrent coroutine in a Swoole worker: own execution
    // context, while breaker state stays shared across the worker (by design).
    $connectorB = breakerConnector($calls, PHP_INT_MAX, new ExecutionContext);

    Event::listen(RedisSentinelResolutionBreakerOpen::class, function () use ($connectorB, $config, &$bEntered, &$emissionsFromB) {
        if (! $bEntered) {
            // A's telemetry dispatch re-enters the open breaker from another
            // execution context; under per-process suppression B stays silent.
            $bEntered = true;

            try {
                $connectorB->getMasterAddress($config);
            } catch (Throwable) {
            }
        } else {
            $emissionsFromB++;
        }
    });

    foreach ([1, 2] as $i) {
        try {
            $connectorA->getMasterAddress($config);
        } catch (Throwable) {
        }
    }

    // Call 1 opens the breaker (2 resolution attempts); call 2 and B's reentry
    // fast-fail through the guard without reaching Sentinel — only B's
    // telemetry is independent, the shared breaker still suppresses attempts.
    expect($emissionsFromB)->toBe(1)
        ->and($calls)->toBe(2);
});
