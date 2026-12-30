<?php

use Goopil\LaravelRedisSentinel\Connections\RedisSentinelConnection;
use Goopil\LaravelRedisSentinel\Connectors\NodeAddressCache;
use Goopil\LaravelRedisSentinel\Connectors\RedisSentinelConnector;
use Goopil\LaravelRedisSentinel\Connectors\SentinelConfig;
use Goopil\LaravelRedisSentinel\Exceptions\ConfigurationException;
use Goopil\LaravelRedisSentinel\Exceptions\NotImplementedException;
use Illuminate\Redis\Connections\PhpRedisConnection;

const CONNECTOR_TEST_HOST = '127.0.0.1';

test('connectToCluster throws NotImplementedException', function () {
    $connector = new RedisSentinelConnector(app(NodeAddressCache::class), app('config'));
    $connector->connectToCluster([], [], []);
})->throws(NotImplementedException::class, 'The Redis Sentinel driver does not support connecting to clusters.');

test('connector uses injected config instead of global helper', function () {
    config(['phpredis-sentinel.retry.sentinel.attempts' => 7]);
    config(['phpredis-sentinel.retry.sentinel.delay' => 500]);
    config(['phpredis-sentinel.retry.sentinel.messages' => ['test error']]);

    $connector = new RedisSentinelConnector(app(NodeAddressCache::class), app('config'));

    $reflection = new ReflectionClass($connector);
    $limitProp = $reflection->getProperty('retryLimit');
    $delayProp = $reflection->getProperty('retryDelay');
    $messagesProp = $reflection->getProperty('retryMessages');

    expect($limitProp->getValue($connector))->toBe(7)
        ->and($delayProp->getValue($connector))->toBe(500)
        ->and($messagesProp->getValue($connector))->toBe(['test error']);
});

test('createSentinel throws ConfigurationException if host is missing', function () {
    config(['database.redis.my-sentinel' => [
        'sentinel' => [
            'service' => 'master',
            'port' => 26379,
        ],
    ]]);

    $connector = new RedisSentinelConnector(app(NodeAddressCache::class), app('config'));
    $connector->createSentinel('my-sentinel');
})->throws(ConfigurationException::class, 'No reachable Redis Sentinel host found.');

test('createSentinel throws ConfigurationException if service is missing', function () {
    config(['database.redis.my-sentinel' => [
        'sentinel' => [
            'host' => CONNECTOR_TEST_HOST,
        ],
    ]]);

    $connector = new RedisSentinelConnector(app(NodeAddressCache::class), app('config'));
    $connector->createSentinel('my-sentinel');
})->throws(ConfigurationException::class, "No service name has been specified for the Redis Sentinel connection 'my-sentinel'.");

test('createSentinel throws RedisException if sentinel config is missing', function () {
    config(['database.redis.my-sentinel' => []]);

    $connector = new RedisSentinelConnector(app(NodeAddressCache::class), app('config'));
    $connector->createSentinel('my-sentinel');
})->throws(RedisException::class, 'No sentinel config');

test('getMasterAddress and getReplicaAddress refuse a config without a service name', function () {
    $connector = new class(app(NodeAddressCache::class), app('config')) extends RedisSentinelConnector
    {
        public function masterAddress(array $config): array
        {
            return $this->getMasterAddress($config);
        }

        public function replicaAddress(array $config): array
        {
            return $this->getReplicaAddress($config);
        }
    };

    $config = ['sentinel' => ['host' => CONNECTOR_TEST_HOST]];

    expect(fn () => $connector->masterAddress($config))
        ->toThrow(ConfigurationException::class, 'No service name has been specified for the Redis Sentinel connection.')
        ->and(fn () => $connector->replicaAddress($config))
        ->toThrow(ConfigurationException::class, 'No service name has been specified for the Redis Sentinel connection.');
});

test('connect preserves merged options across reconnects', function () {
    $connector = new class(app(NodeAddressCache::class), app('config')) extends RedisSentinelConnector
    {
        public array $configs = [];

        protected function getMasterAddress(array $config, bool $refresh = false): array
        {
            return ['ip' => CONNECTOR_TEST_HOST, 'port' => 6379];
        }

        protected function createClient(array $config, bool $refresh = false, bool $readOnly = false): Redis
        {
            $this->configs[] = $config;

            return Mockery::mock(Redis::class);
        }
    };

    $config = [
        'sentinel' => [
            'service' => 'master',
            'host' => CONNECTOR_TEST_HOST,
        ],
        'options' => [
            'prefix' => 'conn:',
            'serializer' => Redis::SERIALIZER_PHP,
        ],
    ];

    $options = [
        'prefix' => 'global:',
        'read_timeout' => 5,
    ];

    $connection = $connector->connect($config, $options);

    $property = new ReflectionProperty(PhpRedisConnection::class, 'connector');
    $reconnector = $property->getValue($connection);
    $reconnector(true);

    expect($connector->configs)->toHaveCount(2);
    foreach ($connector->configs as $captured) {
        expect($captured['options']['prefix'])->toBe('conn:');
        expect($captured['options']['read_timeout'])->toBe(5);
        expect($captured['options']['serializer'])->toBe(Redis::SERIALIZER_PHP);
    }
});

test('connect applies redis retry config with overrides', function () {
    config([
        'phpredis-sentinel.retry.redis.attempts' => 2,
        'phpredis-sentinel.retry.redis.delay' => 250,
    ]);

    $connector = new class(app(NodeAddressCache::class), app('config')) extends RedisSentinelConnector
    {
        protected function getMasterAddress(array $config, bool $refresh = false): array
        {
            return ['ip' => CONNECTOR_TEST_HOST, 'port' => 6379];
        }

        protected function createClient(array $config, bool $refresh = false, bool $readOnly = false): Redis
        {
            return Mockery::mock(Redis::class);
        }
    };

    $connection = $connector->connect([
        'sentinel' => [
            'service' => 'master',
            'host' => CONNECTOR_TEST_HOST,
        ],
        'retry' => [
            'redis' => [
                'attempts' => 4,
                'delay' => 500,
            ],
        ],
    ], []);

    $limitProperty = new ReflectionProperty(RedisSentinelConnection::class, 'retryLimit');
    $delayProperty = new ReflectionProperty(RedisSentinelConnection::class, 'retryDelay');

    expect($limitProperty->getValue($connection))->toBe(4);
    expect($delayProperty->getValue($connection))->toBe(500);
});

test('the data client does not inherit the sentinel password', function () {
    $connector = new class(app(NodeAddressCache::class), app('config')) extends RedisSentinelConnector
    {
        public array $captured = [];

        protected function getMasterAddress(array $config, bool $refresh = false): array
        {
            return ['ip' => CONNECTOR_TEST_HOST, 'port' => 6379];
        }

        protected function establishConnection($client, array $config): void
        {
            $this->captured[] = $config;

            throw new RuntimeException('abort before any network I/O');
        }
    };

    try {
        $connector->connect([
            'sentinel' => ['service' => 'master', 'host' => CONNECTOR_TEST_HOST, 'password' => 'sentinel-secret'],
            'options' => ['prefix' => 'conn:'],
        ], []);
    } catch (RuntimeException) {
        // establishConnection captures the built client config and aborts before any network I/O
    }

    expect($connector->captured[0]['password'])->toBe('');
});

test('the data client timeout is not coupled to the sentinel timeout', function () {
    $connector = new class(app(NodeAddressCache::class), app('config')) extends RedisSentinelConnector
    {
        public array $captured = [];

        protected function getMasterAddress(array $config, bool $refresh = false): array
        {
            return ['ip' => CONNECTOR_TEST_HOST, 'port' => 6379];
        }

        protected function establishConnection($client, array $config): void
        {
            $this->captured[] = $config;

            throw new RuntimeException('abort before any network I/O');
        }
    };

    try {
        $connector->connect([
            'sentinel' => ['service' => 'master', 'host' => CONNECTOR_TEST_HOST, 'timeout' => 0.2],
            'options' => [],
        ], []);
    } catch (RuntimeException) {
        // establishConnection captures the built client config and aborts before any network I/O
    }

    expect($connector->captured[0]['timeout'])->toBe(5.0);

    try {
        $connector->connect([
            'sentinel' => ['service' => 'master', 'host' => CONNECTOR_TEST_HOST, 'timeout' => 0.2],
            'timeout' => 2.5,
            'options' => [],
        ], []);
    } catch (RuntimeException) {
        // establishConnection captures the built client config and aborts before any network I/O
    }

    expect($connector->captured[1]['timeout'])->toBe(2.5);
});

test('createClient defaults read_timeout to 60 when config omits it', function () {
    $connector = new class(app(NodeAddressCache::class), app('config')) extends RedisSentinelConnector
    {
        protected function getMasterAddress(array $config, bool $refresh = false): array
        {
            return ['ip' => CONNECTOR_TEST_HOST, 'port' => (int) env('REDIS_STANDALONE_PORT', 6379)];
        }
    };

    $client = (new ReflectionMethod($connector, 'createClient'))->invoke($connector, [
        'sentinel' => ['service' => 'master', 'host' => CONNECTOR_TEST_HOST],
        'password' => env('REDIS_PASSWORD', 'test'),
    ]);

    expect((float) $client->getOption(Redis::OPT_READ_TIMEOUT))->toBe(60.0);
});

test('createClient preserves explicit read_timeout override', function () {
    $connector = new class(app(NodeAddressCache::class), app('config')) extends RedisSentinelConnector
    {
        protected function getMasterAddress(array $config, bool $refresh = false): array
        {
            return ['ip' => CONNECTOR_TEST_HOST, 'port' => (int) env('REDIS_STANDALONE_PORT', 6379)];
        }
    };

    $client = (new ReflectionMethod($connector, 'createClient'))->invoke($connector, [
        'sentinel' => ['service' => 'master', 'host' => CONNECTOR_TEST_HOST],
        'password' => env('REDIS_PASSWORD', 'test'),
        'read_timeout' => 5,
    ]);

    expect((float) $client->getOption(Redis::OPT_READ_TIMEOUT))->toBe(5.0);
});

test('connect strips command_retries from the connection config', function () {
    $connector = new class(app(NodeAddressCache::class), app('config')) extends RedisSentinelConnector
    {
        protected function getMasterAddress(array $config, bool $refresh = false): array
        {
            return ['ip' => CONNECTOR_TEST_HOST, 'port' => 6379];
        }

        protected function createClient(array $config, bool $refresh = false, bool $readOnly = false): Redis
        {
            return Mockery::mock(Redis::class);
        }
    };

    $connection = $connector->connect([
        'sentinel' => ['service' => 'master', 'host' => CONNECTOR_TEST_HOST],
        'command_retries' => 3,
    ], []);

    $config = (new ReflectionProperty(PhpRedisConnection::class, 'config'))->getValue($connection);

    expect($config['command_retries'] ?? null)->toBeNull();
});

test('createSentinel defaults Sentinel client readTimeout to 60', function () {
    $connector = new class(app(NodeAddressCache::class), app('config')) extends RedisSentinelConnector
    {
        public ?array $capturedOptions = null;

        protected function createSentinelInstance(array $options): RedisSentinel
        {
            $this->capturedOptions = $options;

            return parent::createSentinelInstance($options);
        }
    };

    config(['database.redis.my-sentinel' => [
        'sentinel' => [
            'host' => CONNECTOR_TEST_HOST,
            'port' => (int) env('REDIS_SENTINEL_PORT', 26379),
            'service' => 'master',
            'password' => env('REDIS_PASSWORD', 'test'),
        ],
    ]]);

    $connector->createSentinel('my-sentinel');

    expect($connector->capturedOptions['readTimeout'])->toBe(60.0);
});

test('Sentinel connectTimeout is pinned to its own sentinel.timeout and ignores the data timeout', function () {
    $connector = new class(app(NodeAddressCache::class), app('config')) extends RedisSentinelConnector
    {
        public ?array $capturedOptions = null;

        protected function createSentinelInstance(array $options): RedisSentinel
        {
            $this->capturedOptions = $options;

            return parent::createSentinelInstance($options);
        }
    };

    config(['database.redis.my-sentinel' => [
        'sentinel' => [
            'host' => CONNECTOR_TEST_HOST,
            'port' => (int) env('REDIS_SENTINEL_PORT', 26379),
            'service' => 'master',
            'password' => env('REDIS_PASSWORD', 'test'),
        ],
        'timeout' => 5.0,
    ]]);

    $connector->createSentinel('my-sentinel');

    expect($connector->capturedOptions['connectTimeout'])->toBe(1.0);

    config(['database.redis.my-sentinel' => [
        'sentinel' => [
            'host' => CONNECTOR_TEST_HOST,
            'port' => (int) env('REDIS_SENTINEL_PORT', 26379),
            'service' => 'master',
            'password' => env('REDIS_PASSWORD', 'test'),
            'timeout' => 1.5,
        ],
        'timeout' => 5.0,
    ]]);

    $connector->createSentinel('my-sentinel');

    expect($connector->capturedOptions['connectTimeout'])->toBe(1.5);
});

test('Sentinel readTimeout is pinned to its own sentinel.read_timeout and ignores the data read_timeout', function () {
    $connector = new class(app(NodeAddressCache::class), app('config')) extends RedisSentinelConnector
    {
        public ?array $capturedOptions = null;

        protected function createSentinelInstance(array $options): RedisSentinel
        {
            $this->capturedOptions = $options;

            return parent::createSentinelInstance($options);
        }
    };

    config(['database.redis.my-sentinel' => [
        'sentinel' => [
            'host' => CONNECTOR_TEST_HOST,
            'port' => (int) env('REDIS_SENTINEL_PORT', 26379),
            'service' => 'master',
            'password' => env('REDIS_PASSWORD', 'test'),
        ],
        'read_timeout' => 5,
    ]]);

    $connector->createSentinel('my-sentinel');

    expect($connector->capturedOptions['readTimeout'])->toBe(60.0);

    config(['database.redis.my-sentinel' => [
        'sentinel' => [
            'host' => CONNECTOR_TEST_HOST,
            'port' => (int) env('REDIS_SENTINEL_PORT', 26379),
            'service' => 'master',
            'password' => env('REDIS_PASSWORD', 'test'),
            'read_timeout' => 2,
        ],
        'read_timeout' => 5,
    ]]);

    $connector->createSentinel('my-sentinel');

    expect($connector->capturedOptions['readTimeout'])->toBe(2);
});

test('getSentinels rejects a non-array sentinels option', function () {
    SentinelConfig::getSentinels(['sentinels' => '127.0.0.1:26379']);
})->throws(ConfigurationException::class, 'The sentinels option must be an array of host/port pairs.');

test('getSentinels rejects sentinels entries that are not host/port pairs', function () {
    SentinelConfig::getSentinels([
        'sentinels' => [
            ['host' => '127.0.0.1', 'port' => 26379],
            'oops',
        ],
    ]);
})->throws(ConfigurationException::class, 'Each configured sentinel must be a host/port pair, string given.');

test('deprecated delegates still resolve config through SentinelConfig', function () {
    $config = ['sentinel' => ['service' => 'master', 'sentinels' => [['host' => '127.0.0.1', 'port' => 26379]]]];

    expect(RedisSentinelConnector::serviceFromConfig($config))
        ->toBe(SentinelConfig::serviceFromConfig($config))
        ->toBe('master')
        ->and(RedisSentinelConnector::getSentinels($config))
        ->toBe(SentinelConfig::getSentinels($config));
});
