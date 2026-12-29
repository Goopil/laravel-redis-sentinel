<?php

use Goopil\LaravelRedisSentinel\Connectors\SentinelConfig;

test('getSentinels accepts every documented config shape', function (array $config, array $expected) {
    expect(SentinelConfig::getSentinels($config))->toBe($expected);
})->with([
    'sentinels list' => [
        ['sentinels' => [['host' => '127.0.0.1', 'port' => 26379], ['host' => '127.0.0.2', 'port' => 26380]]],
        [['host' => '127.0.0.1', 'port' => 26379], ['host' => '127.0.0.2', 'port' => 26380]],
    ],
    'nested sentinel.sentinels' => [
        ['sentinel' => ['sentinels' => [['host' => 's1', 'port' => 26379]]]],
        [['host' => 's1', 'port' => 26379]],
    ],
    'nested single sentinel host/port' => [
        ['sentinel' => ['host' => 's1', 'port' => 26379]],
        [['host' => 's1', 'port' => 26379]],
    ],
    'top-level single sentinel host/port' => [
        ['host' => 's1', 'port' => 26380],
        [['host' => 's1', 'port' => 26380]],
    ],
]);

test('getSentinels falls back to a single default endpoint when no sentinel is configured', function () {
    expect(SentinelConfig::getSentinels([]))->toBe([['host' => '', 'port' => 26379]]);
});

test('getSentinels treats an explicitly empty sentinels list as unconfigured', function () {
    expect(SentinelConfig::getSentinels(['sentinels' => []]))->toBe([['host' => '', 'port' => 26379]]);
});

test('resolveRetryInt keeps usable non-negative values and falls back otherwise', function (mixed $value, int $expected) {
    expect(SentinelConfig::resolveRetryInt($value, 9))->toBe($expected);
})->with([
    'int' => [5, 5],
    'numeric string' => ['7', 7],
    'zero stays zero' => ['0', 0],
    'null falls back' => [null, 9],
    'negative falls back' => [-3, 9],
    'float falls back' => [3.5, 9],
    'non-numeric string falls back' => ['soon', 9],
    'bool true falls back (not coerced to 1)' => [true, 9],
    'bool false falls back' => [false, 9],
]);

test('resolveRetryMessages falls back on null or non-array values', function (mixed $value) {
    expect(SentinelConfig::resolveRetryMessages($value, ['fallback']))->toBe(['fallback']);
})->with([
    'null' => null,
    'string' => 'nope',
]);

test('resolveRetryMessages keeps an explicit empty array as "never retry on message match"', function () {
    expect(SentinelConfig::resolveRetryMessages([], ['fallback']))->toBe([]);
});

test('resolveRetryMessages keeps entries as-is; Retryable::setRetryMessages filters non-strings', function () {
    expect(SentinelConfig::resolveRetryMessages(['a', 1, null, 'b'], ['fallback']))->toBe(['a', 1, null, 'b']);
});

test('getNodeCacheKey is stable, service-scoped and endpoint-order-insensitive', function () {
    $sentinels = [['host' => '127.0.0.1', 'port' => 26379], ['host' => '127.0.0.2', 'port' => 26380]];

    expect(SentinelConfig::getNodeCacheKey(['service' => 'm', 'sentinels' => $sentinels]))
        ->toBe(SentinelConfig::getNodeCacheKey(['service' => 'm', 'sentinels' => array_reverse($sentinels)]))
        ->not->toBe(SentinelConfig::getNodeCacheKey(['service' => 'other', 'sentinels' => $sentinels]));
});

test('getNodeCacheKey survives a config where every endpoint is invalid', function () {
    $key = SentinelConfig::getNodeCacheKey(['service' => 'm', 'sentinels' => [['host' => '', 'port' => 0]]]);

    expect($key)->toStartWith('m-')
        ->toBe(SentinelConfig::getNodeCacheKey(['service' => 'm', 'sentinels' => [['host' => 'ok-host', 'port' => 99999]]]));
});

test('isHealthyReplica flags each documented unhealthy state', function (array $replica, bool $healthy) {
    expect(SentinelConfig::isHealthyReplica($replica))->toBe($healthy);
})->with([
    'healthy replica' => [['flags' => 'slave', 'master-link-status' => 'ok'], true],
    'subjectively down' => [['flags' => 'slave,s_down', 'master-link-status' => 'ok'], false],
    'objectively down' => [['flags' => 'slave,o_down', 'master-link-status' => 'ok'], false],
    'disconnected' => [['flags' => 'slave,disconnected', 'master-link-status' => 'ok'], false],
    'master link errored' => [['flags' => 'slave', 'master-link-status' => 'err'], false],
    'missing master-link-status defaults to ok' => [['flags' => 'slave'], true],
    'role-reported used when flags are absent' => [['role-reported' => 'slave'], true],
]);

test('mergeConnectionOptions lets the connection-level prefix and options win', function () {
    $config = SentinelConfig::mergeConnectionOptions(
        ['prefix' => 'cfg:', 'options' => ['serializer' => Redis::SERIALIZER_PHP]],
        ['prefix' => 'arg:', 'read_timeout' => 5],
    );

    expect($config['options'])->toBe([
        'prefix' => 'cfg:',
        'read_timeout' => 5,
        'serializer' => Redis::SERIALIZER_PHP,
    ]);
});

test('mergeConnectionOptions keeps the argument prefix when config has none', function () {
    $config = SentinelConfig::mergeConnectionOptions(['options' => []], ['prefix' => 'arg:']);

    expect($config['options']['prefix'])->toBe('arg:');
});
