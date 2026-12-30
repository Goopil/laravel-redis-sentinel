<?php

use Goopil\LaravelRedisSentinel\Connectors\NodeAddressCache;
use Goopil\LaravelRedisSentinel\Connectors\RedisSentinelConnector;
use Goopil\LaravelRedisSentinel\Events\RedisSentinelResolutionBreakerOpen;
use Goopil\LaravelRedisSentinel\Exceptions\ConfigurationException;
use Illuminate\Support\Facades\Event;

const BREAKER_TEST_HOST = '127.0.0.1';

function breakerConnector(int &$calls, int $failuresBeforeSuccess = PHP_INT_MAX): RedisSentinelConnector
{
    // failuresBeforeSuccess defaults to PHP_INT_MAX so the connector never succeeds (all Sentinels unreachable);
    // a positive value fails that many resolutions before returning a working Sentinel.
    return new class($calls, $failuresBeforeSuccess) extends RedisSentinelConnector
    {
        public function __construct(public int &$calls, public int $failuresBeforeSuccess)
        {
            parent::__construct(app(NodeAddressCache::class), app('config'));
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

test('a fresh connector instance re-entering from the same call stack is suppressed', function () {
    // Real-world shape of the original recursion bug: the listener resolves
    // through the Redis manager, whose bind() registration news up a FRESH
    // connector for every resolution. Same process, same execution context —
    // the in-flight flag must be shared across connector instances or each
    // nested connector re-emits and the dispatch recurses until exhaustion.
    $calls = 0;
    $config = ['sentinel' => ['service' => 'master', 'host' => BREAKER_TEST_HOST]];
    $emissions = 0;

    $connectorA = breakerConnector($calls);
    $connectorB = breakerConnector($calls);

    Event::listen(RedisSentinelResolutionBreakerOpen::class, function () use ($connectorB, $config, &$emissions) {
        $emissions++;

        if ($emissions === 1) {
            try {
                $connectorB->getMasterAddress($config);
            } catch (Throwable) {
            }
        }
    });

    foreach ([1, 2] as $i) {
        try {
            $connectorA->getMasterAddress($config);
        } catch (Throwable) {
        }
    }

    // Call 1 opens the breaker (2 resolution attempts); call 2 is suppressed
    // and emits once; B's nested guard must NOT emit again.
    expect($emissions)->toBe(1)
        ->and($calls)->toBe(2);
});
