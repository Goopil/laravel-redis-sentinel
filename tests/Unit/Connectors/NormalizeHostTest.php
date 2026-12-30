<?php

use Goopil\LaravelRedisSentinel\Connectors\SentinelConfig;

test('normalizeHost accepts valid IPv4 addresses', function () {
    expect(SentinelConfig::normalizeHost('127.0.0.1'))->toBe('127.0.0.1')
        ->and(SentinelConfig::normalizeHost('192.168.1.1'))->toBe('192.168.1.1')
        ->and(SentinelConfig::normalizeHost('10.0.0.1'))->toBe('10.0.0.1');
});

test('normalizeHost accepts valid IPv6 addresses', function () {
    expect(SentinelConfig::normalizeHost('::1'))->toBe('::1')
        ->and(SentinelConfig::normalizeHost('fe80::1'))->toBe('fe80::1');
});

test('normalizeHost accepts valid domain names', function () {
    expect(SentinelConfig::normalizeHost('localhost'))->toBe('localhost')
        ->and(SentinelConfig::normalizeHost('redis.example.com'))->toBe('redis.example.com')
        ->and(SentinelConfig::normalizeHost('redis-sentinel.internal'))->toBe('redis-sentinel.internal');
});

test('normalizeHost returns null for empty string', function () {
    expect(SentinelConfig::normalizeHost(''))->toBeNull();
});

test('normalizeHost returns null for whitespace-only input', function () {
    expect(SentinelConfig::normalizeHost('   '))->toBeNull();
    expect(SentinelConfig::normalizeHost("\t\n"))->toBeNull();
});

test('normalizeHost trims whitespace', function () {
    expect(SentinelConfig::normalizeHost('  127.0.0.1  '))->toBe('127.0.0.1')
        ->and(SentinelConfig::normalizeHost(" localhost\n"))->toBe('localhost');
});

test('normalizeHost rejects injection attempts', function () {
    expect(SentinelConfig::normalizeHost('127.0.0.1; rm -rf /'))->toBeNull()
        ->and(SentinelConfig::normalizeHost('localhost | cat /etc/passwd'))->toBeNull()
        ->and(SentinelConfig::normalizeHost('$(whoami)'))->toBeNull()
        ->and(SentinelConfig::normalizeHost('`whoami`'))->toBeNull()
        ->and(SentinelConfig::normalizeHost('127.0.0.1\n'))->toBeNull();
});

test('normalizeHost rejects invalid formats', function () {
    expect(SentinelConfig::normalizeHost('-invalid-host'))->toBeNull()
        ->and(SentinelConfig::normalizeHost('host with spaces'))->toBeNull();
});

test('normalizeHost accepts underscore hostnames (Docker service names)', function () {
    expect(SentinelConfig::normalizeHost('redis_main'))->toBe('redis_main')
        ->and(SentinelConfig::normalizeHost('my_service.staging.internal'))->toBe('my_service.staging.internal')
        ->and(SentinelConfig::normalizeHost('node_1'))->toBe('node_1');
});

test('normalizeHost rejects malformed underscore hostnames', function () {
    expect(SentinelConfig::normalizeHost('bad_host!'))->toBeNull()
        ->and(SentinelConfig::normalizeHost('host name_x'))->toBeNull();
});
