<?php

use Goopil\LaravelRedisSentinel\Connectors\RedisSentinelConnector;
use Goopil\LaravelRedisSentinel\RedisSentinelManager;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\MasterSupervisor;

const HORIZON_LIVENESS_TEST_HOST = '127.0.0.1';

beforeEach(function () {
    config(['horizon.use' => 'phpredis-sentinel']);
});

test('horizon:alive resolves the service from the documented connection-level config', function () {
    config([
        'database.redis.phpredis-sentinel' => [
            'client' => 'phpredis-sentinel',
            'service' => 'mymaster',
            'sentinel' => [
                'host' => HORIZON_LIVENESS_TEST_HOST,
                'port' => 26379,
            ],
        ],
    ]);

    $connector = Mockery::mock(RedisSentinelConnector::class);
    $sentinel = Mockery::mock(RedisSentinel::class);
    $sentinel->expects('getMasterAddrByName')
        ->with('mymaster')
        ->andReturns(['ip' => HORIZON_LIVENESS_TEST_HOST, 'port' => 26379]);
    $connector->expects('createSentinel')->andReturns($sentinel);

    $manager = Mockery::mock(RedisSentinelManager::class);
    $manager->allows('resolveConnector')
        ->with('phpredis-sentinel')
        ->andReturns($connector);

    $connection = Mockery::mock(Connection::class);
    $connection->allows('setex')->andReturns(true);
    $manager->allows('resolve')->with('phpredis-sentinel')->andReturns($connection);

    app()->instance(RedisSentinelManager::class, $manager);

    $master = new stdClass;
    $master->name = MasterSupervisor::basename().'-tst1';
    $master->status = 'running';
    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->allows('all')->andReturns([$master]);
    app()->instance(MasterSupervisorRepository::class, $repository);

    $status = Artisan::call('horizon:alive');

    expect($status)->toBe(0);
});

test('horizon:alive still resolves the service from the nested sentinel config', function () {
    config([
        'database.redis.phpredis-sentinel' => [
            'client' => 'phpredis-sentinel',
            'sentinel' => [
                'host' => HORIZON_LIVENESS_TEST_HOST,
                'port' => 26379,
                'service' => 'nestedmaster',
            ],
        ],
    ]);

    $connector = Mockery::mock(RedisSentinelConnector::class);
    $sentinel = Mockery::mock(RedisSentinel::class);
    $sentinel->expects('getMasterAddrByName')
        ->with('nestedmaster')
        ->andReturns(['ip' => HORIZON_LIVENESS_TEST_HOST, 'port' => 26379]);
    $connector->expects('createSentinel')->andReturns($sentinel);

    $manager = Mockery::mock(RedisSentinelManager::class);
    $manager->allows('resolveConnector')
        ->with('phpredis-sentinel')
        ->andReturns($connector);

    $connection = Mockery::mock(Connection::class);
    $connection->allows('setex')->andReturns(true);
    $manager->allows('resolve')->with('phpredis-sentinel')->andReturns($connection);

    app()->instance(RedisSentinelManager::class, $manager);

    $master = new stdClass;
    $master->name = MasterSupervisor::basename().'-tst1';
    $master->status = 'running';
    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->allows('all')->andReturns([$master]);
    app()->instance(MasterSupervisorRepository::class, $repository);

    $status = Artisan::call('horizon:alive');

    expect($status)->toBe(0);
});

test('horizon:alive returns 0 when all checks pass', function () {
    // 1. Mock Sentinel check (returns 1 on success)
    $connector = Mockery::mock(RedisSentinelConnector::class);
    $sentinel = Mockery::mock(RedisSentinel::class);
    $sentinel->allows('getMasterAddrByName')->andReturns([HORIZON_LIVENESS_TEST_HOST, 26379]);
    $connector->allows('createSentinel')->andReturns($sentinel);

    $manager = Mockery::mock(RedisSentinelManager::class);
    $manager->allows('resolveConnector')
        ->with('phpredis-sentinel')
        ->andReturns($connector);

    // 2. Mock Connection check (returns 0 on success)
    $connection = Mockery::mock(Connection::class);
    $connection->allows('setex')->andReturns(true);
    $manager->allows('resolve')->with('phpredis-sentinel')->andReturns($connection);

    app()->instance(RedisSentinelManager::class, $manager);

    // 3. Mock horizon:ready (returns 0 on success)
    $master = new stdClass;
    $master->name = MasterSupervisor::basename().'-tst1';
    $master->status = 'running';
    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->allows('all')->andReturns([$master]);
    app()->instance(MasterSupervisorRepository::class, $repository);

    $status = Artisan::call('horizon:alive');

    expect($status)->toBe(0);
});

test('horizon:alive uses setex with TTL for liveness check key', function () {
    $connector = Mockery::mock(RedisSentinelConnector::class);
    $sentinel = Mockery::mock(RedisSentinel::class);
    $sentinel->allows('getMasterAddrByName')->andReturns(['ip' => '127.0.0.1', 'port' => 26379]);
    $connector->allows('createSentinel')->andReturns($sentinel);

    $manager = Mockery::mock(RedisSentinelManager::class);
    $manager->allows('resolveConnector')
        ->with('phpredis-sentinel')
        ->andReturns($connector);

    $connection = Mockery::mock(Connection::class);
    $connection->expects('setex')
        ->withArgs(fn ($key, $ttl, $value) => str_starts_with($key, 'check:') && $ttl > 0 && is_int($value))
        ->andReturns(true);
    $manager->allows('resolve')->with('phpredis-sentinel')->andReturns($connection);

    app()->instance(RedisSentinelManager::class, $manager);

    $master = new stdClass;
    $master->name = MasterSupervisor::basename().'-tst1';
    $master->status = 'running';
    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->allows('all')->andReturns([$master]);
    app()->instance(MasterSupervisorRepository::class, $repository);

    $status = Artisan::call('horizon:alive');

    expect($status)->toBe(0);
});

test('horizon:alive returns 0 when sentinel returns associative array (phpredis 6.0+)', function () {
    $connector = Mockery::mock(RedisSentinelConnector::class);
    $sentinel = Mockery::mock(RedisSentinel::class);
    $sentinel->allows('getMasterAddrByName')->andReturns(['ip' => '127.0.0.1', 'port' => 26379]);
    $connector->allows('createSentinel')->andReturns($sentinel);

    $manager = Mockery::mock(RedisSentinelManager::class);
    $manager->allows('resolveConnector')
        ->with('phpredis-sentinel')
        ->andReturns($connector);

    $connection = Mockery::mock(Connection::class);
    $connection->allows('setex')->andReturns(true);
    $manager->allows('resolve')->with('phpredis-sentinel')->andReturns($connection);

    app()->instance(RedisSentinelManager::class, $manager);

    $master = new stdClass;
    $master->name = MasterSupervisor::basename().'-tst1';
    $master->status = 'running';
    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->allows('all')->andReturns([$master]);
    app()->instance(MasterSupervisorRepository::class, $repository);

    $status = Artisan::call('horizon:alive');

    expect($status)->toBe(0);
});

test('horizon:alive returns 1 when sentinel check fails (no master)', function () {
    $connector = Mockery::mock(RedisSentinelConnector::class);
    $sentinel = Mockery::mock(RedisSentinel::class);
    $sentinel->allows('getMasterAddrByName')->andReturns(false);
    $connector->allows('createSentinel')->andReturns($sentinel);

    $manager = Mockery::mock(RedisSentinelManager::class);
    $manager->allows('resolveConnector')
        ->with('phpredis-sentinel')
        ->andReturns($connector);

    $connection = Mockery::mock(Connection::class);
    $connection->allows('setex')->andReturns(true);
    $manager->allows('resolve')->andReturns($connection);

    app()->instance(RedisSentinelManager::class, $manager);

    $master = new stdClass;
    $master->name = MasterSupervisor::basename().'-tst1';
    $master->status = 'running';
    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->allows('all')->andReturns([$master]);
    app()->instance(MasterSupervisorRepository::class, $repository);

    $status = Artisan::call('horizon:alive');

    expect($status)->toBe(1);
});

test('horizon:alive returns 1 when connection check fails', function () {
    $connector = Mockery::mock(RedisSentinelConnector::class);
    $sentinel = Mockery::mock(RedisSentinel::class);
    $sentinel->allows('getMasterAddrByName')->andReturns([HORIZON_LIVENESS_TEST_HOST, 26379]);
    $connector->allows('createSentinel')->andReturns($sentinel);

    $manager = Mockery::mock(RedisSentinelManager::class);
    $manager->allows('resolveConnector')
        ->with('phpredis-sentinel')
        ->andReturns($connector);

    // Connection fails
    $manager->allows('resolve')->andThrow(new Exception('Connection failed'));

    app()->instance(RedisSentinelManager::class, $manager);

    $master = new stdClass;
    $master->name = MasterSupervisor::basename().'-tst1';
    $master->status = 'running';
    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->allows('all')->andReturns([$master]);
    app()->instance(MasterSupervisorRepository::class, $repository);

    $status = Artisan::call('horizon:alive');

    // Currently it might return 0 due to the bug
    expect($status)->toBe(1);
});

test('horizon:alive returns 1 when horizon:ready fails', function () {
    $connector = Mockery::mock(RedisSentinelConnector::class);
    $sentinel = Mockery::mock(RedisSentinel::class);
    $sentinel->allows('getMasterAddrByName')->andReturns([HORIZON_LIVENESS_TEST_HOST, 26379]);
    $connector->allows('createSentinel')->andReturns($sentinel);

    $manager = Mockery::mock(RedisSentinelManager::class);
    $manager->allows('resolveConnector')
        ->with('phpredis-sentinel')
        ->andReturns($connector);

    $connection = Mockery::mock(Connection::class);
    $connection->allows('setex')->andReturns(true);
    $manager->allows('resolve')->andReturns($connection);

    app()->instance(RedisSentinelManager::class, $manager);

    // horizon:ready fails (no masters)
    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->allows('all')->andReturns([]);
    app()->instance(MasterSupervisorRepository::class, $repository);

    $status = Artisan::call('horizon:alive');

    expect($status)->toBe(1);
});

test('horizon:alive logs a failed connection check at error level', function () {
    config(['phpredis-sentinel.log.channel' => 'single']);
    $captured = [];
    // Closure (not arrow fn): arrow functions capture $captured by value and
    // the append would be lost.
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$captured) {
        $captured[] = $e;
    });

    $manager = Mockery::mock(RedisSentinelManager::class);
    $manager->allows('resolveConnector')->with('phpredis-sentinel')->andReturns(Mockery::mock(RedisSentinelConnector::class));
    $manager->allows('resolve')->andThrow(new Exception('Connection failed'));
    app()->instance(RedisSentinelManager::class, $manager);

    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->allows('all')->andReturns([]);
    app()->instance(MasterSupervisorRepository::class, $repository);

    Artisan::call('horizon:alive');

    expect(array_filter($captured, fn (MessageLogged $e) => $e->level === 'error'
        && str_contains($e->message, 'Connection cannot write')))->not->toBeEmpty();
});

test('horizon:alive logs a failed sentinel check at error level', function () {
    config(['phpredis-sentinel.log.channel' => 'single']);
    $captured = [];
    // Closure (not arrow fn): arrow functions capture $captured by value and
    // the append would be lost.
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$captured) {
        $captured[] = $e;
    });

    $connector = Mockery::mock(RedisSentinelConnector::class);
    $connector->allows('createSentinel')->andThrow(new RedisException('Connection refused'));

    $manager = Mockery::mock(RedisSentinelManager::class);
    $manager->allows('resolveConnector')->with('phpredis-sentinel')->andReturns($connector);
    app()->instance(RedisSentinelManager::class, $manager);

    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->allows('all')->andReturns([]);
    app()->instance(MasterSupervisorRepository::class, $repository);

    Artisan::call('horizon:alive');

    expect(array_filter($captured, fn (MessageLogged $e) => $e->level === 'error'
        && str_contains($e->message, 'could not get master')))->not->toBeEmpty();
});
