<?php

use Goopil\LaravelRedisSentinel\Connectors\NodeAddressCache;
use Goopil\LaravelRedisSentinel\Connectors\RedisSentinelConnector;

function clientConfigConnector(): RedisSentinelConnector
{
    return new class(app(NodeAddressCache::class), app('config')) extends RedisSentinelConnector
    {
        public function testBuildClientConfig(array $config, string $ip, int $port): array
        {
            return $this->buildClientConfig($config, $ip, $port);
        }
    };
}

afterEach(function () {
    RedisSentinelConnector::$forceCoroutineDetection = false;
});

test('persistent is preserved for worker-created clients', function () {
    $connector = clientConfigConnector();
    $config = ['persistent' => 30, 'timeout' => 1];

    $result = $connector->testBuildClientConfig($config, '127.0.0.1', 6380);

    expect($result['persistent'])->toBe(30);
});

test('persistent is forced to zero for coroutine-created clients', function () {
    $connector = clientConfigConnector();
    RedisSentinelConnector::$forceCoroutineDetection = true;

    $result = $connector->testBuildClientConfig(['persistent' => 30], '127.0.0.1', 6380);

    expect($result['persistent'])->toBe(0);
});

test('sentinel.persistent fallback is preserved for workers and forced to zero in coroutines', function () {
    $config = ['sentinel' => ['persistent' => 30]];

    expect(clientConfigConnector()->testBuildClientConfig($config, '127.0.0.1', 6380)['persistent'])->toBe(30);

    RedisSentinelConnector::$forceCoroutineDetection = true;

    expect(clientConfigConnector()->testBuildClientConfig($config, '127.0.0.1', 6380)['persistent'])->toBe(0);
});

test('TLS scheme and stream context from options survive the client config merge', function () {
    $built = clientConfigConnector()->testBuildClientConfig([
        'options' => [
            'scheme' => 'tls',
            'context' => ['stream' => ['cafile' => '/tmp/ca.crt']],
        ],
    ], '10.0.0.1', 6380);

    expect($built['scheme'])->toBe('tls')
        ->and($built['context'])->toBe(['stream' => ['cafile' => '/tmp/ca.crt']])
        ->and($built['host'])->toBe('10.0.0.1')
        ->and($built['port'])->toBe(6380);
});

test('Laravel client options pass through to the data client config', function () {
    $built = clientConfigConnector()->testBuildClientConfig([
        'username' => 'app',
        'persistent_id' => 'sentinel-pool',
        'name' => 'web-1',
        'scan' => Redis::SCAN_RETRY,
        'serializer' => Redis::SERIALIZER_PHP,
        'compression' => Redis::COMPRESSION_NONE,
        'compression_level' => 3,
        'tcp_keepalive' => 120,
        'max_retries' => 3,
    ], '10.0.0.1', 6380);

    expect($built['username'])->toBe('app')
        ->and($built['persistent_id'])->toBe('sentinel-pool')
        ->and($built['name'])->toBe('web-1')
        ->and($built['scan'])->toBe(Redis::SCAN_RETRY)
        ->and($built['serializer'])->toBe(Redis::SERIALIZER_PHP)
        ->and($built['compression'])->toBe(Redis::COMPRESSION_NONE)
        ->and($built['compression_level'])->toBe(3)
        ->and($built['tcp_keepalive'])->toBe(120)
        ->and($built)->not->toHaveKey('max_retries');
});

test('sentinel-resolved address and normalized options win over the raw config', function () {
    $built = clientConfigConnector()->testBuildClientConfig([
        'host' => 'from-config',
        'port' => 9999,
        'password' => 'secret',
        'database' => 2,
        'persistent' => 10,
        'timeout' => 2,
        'read_timeout' => 30,
    ], '10.0.0.1', 6380);

    expect($built['host'])->toBe('10.0.0.1')
        ->and($built['port'])->toBe(6380)
        ->and($built['password'])->toBe('secret')
        ->and($built['database'])->toBe(2)
        ->and($built['persistent'])->toBe(10)
        ->and($built['timeout'])->toBe(2)
        ->and($built['read_timeout'])->toBe(30);
});
