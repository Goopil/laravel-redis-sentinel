<?php

namespace Goopil\LaravelRedisSentinel;

use Goopil\LaravelRedisSentinel\Connectors\RedisSentinelConnector;
use Goopil\LaravelRedisSentinel\Connectors\SentinelConfig;
use Goopil\LaravelRedisSentinel\Exceptions\ConfigurationException;
use RedisSentinel;

/**
 * A per-connection handle on a Redis Sentinel client: the service name is
 * resolved from the connection config and injected into service-aware calls,
 * everything else forwards verbatim — the full phpredis RedisSentinel API,
 * present and future, without re-implementing it.
 *
 * The client is created lazily through the connector's Sentinel resolution
 * path (retry and breaker included) and never recreated: create a fresh proxy
 * instead of caching one across requests. An explicitly passed service
 * argument is forwarded as-is — injection only happens when the call has no
 * arguments.
 *
 * @method bool ping()
 * @method string myid()
 * @method bool flushconfig()
 * @method array<array-key, mixed>|false master(string $service = null)
 * @method array<array-key, array<array-key, mixed>> masters()
 * @method array<array-key, mixed>|false slaves(string $service = null)
 * @method array<array-key, array<array-key, mixed>> sentinels(string $service = null)
 * @method bool ckquorum(string $service = null)
 * @method bool failover(string $service = null)
 * @method bool reset(string $service = null)
 * @method array<array-key, mixed>|false getMasterAddrByName(string $service = null)
 */
class SentinelProxy
{
    /**
     * phpredis Sentinel methods whose first argument is the monitored service
     * name (lowercase — PHP method calls are case-insensitive).
     */
    private const SERVICE_AWARE = [
        'ckquorum', 'failover', 'getmasteraddrbyname', 'master',
        'replicas', 'reset', 'sentinels', 'slaves',
    ];

    private ?RedisSentinel $client = null;

    private ?string $service = null;

    public function __construct(
        private readonly RedisSentinelConnector $connector,
        private readonly string $connectionName,
    ) {}

    /**
     * @param  array<int, mixed>  $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        if ($arguments === [] && in_array(strtolower($method), self::SERVICE_AWARE, true)) {
            array_unshift($arguments, $this->service());
        }

        return $this->client()->{$method}(...$arguments);
    }

    private function client(): RedisSentinel
    {
        return $this->client ??= $this->connector->createSentinel($this->connectionName);
    }

    private function service(): string
    {
        return $this->service ??= (SentinelConfig::serviceFromConfig((array) config('database.redis.'.$this->connectionName))
            ?: throw new ConfigurationException(sprintf("No service name has been specified for the Redis Sentinel connection '%s'.", $this->connectionName)));
    }
}
