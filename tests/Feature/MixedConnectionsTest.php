<?php

use Goopil\LaravelRedisSentinel\RedisSentinelManager;
use Illuminate\Support\Facades\Redis;

test('a per-connection phpredis client override resolves a standard connection under a sentinel-wide manager', function () {
    // README documented setup: sentinel-wide manager, one standard connection exception.
    config()->set('database.redis.client', 'phpredis-sentinel');
    config()->set('database.redis.redis.client', 'phpredis');

    app()->forgetInstance('redis');
    // forgetInstance() does not resolve aliases in this framework version:
    // forget the concrete class, not the 'phpredis-sentinel' alias.
    app()->forgetInstance(RedisSentinelManager::class);

    $manager = app('redis');
    // A rebuilt manager loses the connector registered by bootConnector.
    $manager->extend('phpredis-sentinel', fn () => app('redis.sentinel'));

    expect($manager)->toBeInstanceOf(RedisSentinelManager::class);

    $standard = $manager->connection('redis');

    expect($standard)->toBeARedisConnection()
        ->and($standard)->not->toBeARedisSentinelConnection()
        ->and($standard->ping())->toBeTrue();

    // Sentinel connections keep working under the same manager.
    expect($manager->connection('phpredis-sentinel'))->toBeARedisSentinelConnection();

    // The facade resolves through the same overridden manager.
    expect(Redis::connection('redis'))->toBeARedisConnection();
});

test('connections without a client key inherit the global sentinel client', function () {
    config()->set('database.redis.client', 'phpredis-sentinel');
    // Plain host/port config, no sentinel keys: the connector falls back to a
    // standard phpredis client wrapped in a RedisSentinelConnection.
    config()->set('database.redis.cache', [
        'host' => env('REDIS_HOST', '127.0.0.1'),
        'password' => env('REDIS_PASSWORD', 'test'),
        'port' => env('REDIS_STANDALONE_PORT', env('REDIS_PORT', 6379)),
        'database' => 0,
    ]);

    app()->forgetInstance('redis');
    app()->forgetInstance(RedisSentinelManager::class);

    $manager = app('redis');
    $manager->extend('phpredis-sentinel', fn () => app('redis.sentinel'));

    $connection = $manager->connection('cache');

    expect($connection)->toBeARedisSentinelConnection()
        ->and($connection->ping())->toBeTrue();
});
