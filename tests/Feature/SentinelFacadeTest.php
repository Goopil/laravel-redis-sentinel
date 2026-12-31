<?php

use Goopil\LaravelRedisSentinel\Exceptions\ConfigurationException;
use Goopil\LaravelRedisSentinel\Facades\Sentinel;
use Goopil\LaravelRedisSentinel\SentinelProxy;

test('Sentinel::connection resolves a proxy for the sentinel connection', function () {
    expect(Sentinel::connection('phpredis-sentinel'))->toBeInstanceOf(SentinelProxy::class)
        ->and(Sentinel::sentinel('phpredis-sentinel'))->toBeInstanceOf(SentinelProxy::class);
});

test('the proxy injects the service into service-aware calls', function () {
    $proxy = Sentinel::connection('phpredis-sentinel');

    $master = $proxy->master();

    expect($master)->toBeArray()
        ->and($master['ip'] ?? null)->toBe('127.0.0.1')
        ->and($proxy->slaves())->toBeArray()
        ->and($proxy->sentinels())->toBeArray();
});

test('the proxy forwards service-less calls untouched', function () {
    expect(Sentinel::connection('phpredis-sentinel')->ping())->toBeTrue();
});

test('the proxy reports quorum reachability', function () {
    // CKQUORUM's verdict depends on the Sentinel fleet: a single Sentinel with
    // quorum 2 legitimately answers NOQUORUM (phpredis false, no exception).
    // The proxy's contract is the call path — service injected, no error.
    expect(fn () => Sentinel::connection('phpredis-sentinel')->ckquorum())->not->toThrow(Throwable::class);
});

test('method calls are case-insensitive like PHP methods', function () {
    $master = Sentinel::connection('phpredis-sentinel')->MASTER();

    expect($master['ip'] ?? null)->toBe('127.0.0.1');
});

test('Sentinel::connection without a name targets the default connection', function () {
    // Testbench's `default` connection is not Sentinel-backed: a clean
    // configuration error proves the name resolves and validates.
    expect(fn () => Sentinel::connection())->toThrow(ConfigurationException::class);
});

test('Sentinel::connection rejects non-sentinel connections', function () {
    expect(fn () => Sentinel::connection('redis'))->toThrow(ConfigurationException::class);
});

test('Sentinel::connection rejects unknown connection names', function () {
    expect(fn () => Sentinel::connection('does-not-exist'))->toThrow(ConfigurationException::class);
});

test('a missing service name fails with a configuration error', function () {
    config()->set('database.redis.phpredis-sentinel.sentinel.service', null);

    expect(fn () => Sentinel::connection('phpredis-sentinel')->master())
        ->toThrow(ConfigurationException::class);
});

test('the proxy forwards masters() without injecting the service', function () {
    $masters = Sentinel::connection('phpredis-sentinel')->masters();

    expect($masters)->toBeArray()->not->toBeEmpty();
});

test('an explicit service argument is honored instead of injected', function () {
    // A configured service that does not exist makes the discriminator real:
    // if the proxy injected or replaced the argument, this call could not
    // resolve the real master.
    config()->set('database.redis.phpredis-sentinel.sentinel.service', 'other-service');

    expect(Sentinel::connection('phpredis-sentinel')->master('master')['ip'] ?? null)->toBe('127.0.0.1');
});

test('the horizon connection alias resolves through horizon.use', function () {
    if (! class_exists('Laravel\Horizon\Connectors\RedisConnector')) {
        $this->markTestSkipped('Horizon is not installed.');
    }

    config([
        'horizon.driver' => 'phpredis-sentinel',
        'horizon.use' => 'phpredis-sentinel',
    ]);

    expect(Sentinel::connection('horizon')->master()['ip'] ?? null)->toBe('127.0.0.1');
});
