<?php

use Goopil\LaravelRedisSentinel\Connectors\SentinelConfig;

test('normalizePort accepts valid ports', function () {
    expect(SentinelConfig::normalizePort(80))->toBe(80)
        ->and(SentinelConfig::normalizePort(443))->toBe(443)
        ->and(SentinelConfig::normalizePort(6379))->toBe(6379)
        ->and(SentinelConfig::normalizePort(26379))->toBe(26379)
        ->and(SentinelConfig::normalizePort(65535))->toBe(65535);
});

test('normalizePort returns default for null', function () {
    expect(SentinelConfig::normalizePort(null))->toBe(26379)
        ->and(SentinelConfig::normalizePort(null, 6379))->toBe(6379);
});

test('normalizePort accepts string numeric ports', function () {
    expect(SentinelConfig::normalizePort('6379'))->toBe(6379)
        ->and(SentinelConfig::normalizePort('26379'))->toBe(26379)
        ->and(SentinelConfig::normalizePort('80'))->toBe(80);
});

test('normalizePort rejects out-of-range ports', function () {
    expect(SentinelConfig::normalizePort(0))->toBeNull()
        ->and(SentinelConfig::normalizePort(-1))->toBeNull()
        ->and(SentinelConfig::normalizePort(65536))->toBeNull()
        ->and(SentinelConfig::normalizePort(100000))->toBeNull();
});

test('normalizePort rejects non-numeric string values', function () {
    expect(SentinelConfig::normalizePort('abc'))->toBeNull()
        ->and(SentinelConfig::normalizePort('12abc'))->toBe(12);
});

test('normalizePort accepts port 1 as minimum', function () {
    expect(SentinelConfig::normalizePort(1))->toBe(1);
});
