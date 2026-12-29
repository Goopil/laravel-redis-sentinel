<?php

namespace Goopil\LaravelRedisSentinel\Connectors;

use Goopil\LaravelRedisSentinel\Exceptions\ConfigurationException;
use Illuminate\Support\Arr;

/**
 * Pure config-shape resolution and node-addressing predicates for the Redis
 * Sentinel driver: every reader in the package (connector, liveness probe,
 * sentinel:status, chaos support) routes through this class so the documented
 * schema contract cannot drift between consumers.
 */
class SentinelConfig
{
    /**
     * Namespace the node cache key by service name and Sentinel endpoints so two
     * connections pointing at different clusters sharing a service name never
     * exchange cached addresses.
     *
     * @param  array<string, mixed>  $config
     */
    public static function getNodeCacheKey(array $config): string
    {
        $service = static::serviceFromConfig($config) ?? '';

        $endpoints = [];

        foreach (static::getSentinels($config) as $sentinel) {
            $host = static::normalizeHost($sentinel['host'] ?? '');
            $port = static::normalizePort($sentinel['port'] ?? null);

            if ($host === null || $port === null) {
                continue;
            }

            $endpoints[] = $host.':'.$port;
        }

        sort($endpoints);

        return $service.'-'.hash('xxh128', implode(',', $endpoints));
    }

    /**
     * Single source of truth for the monitored master name. Nested
     * `sentinel.service` wins over the connection-level `service` key; both
     * readers in this package (connector, liveness probe) must route through
     * this resolver so the schema contract cannot drift again (see 1.9.0).
     *
     * @param  array<string, mixed>  $config
     */
    public static function serviceFromConfig(array $config): ?string
    {
        return $config['sentinel']['service'] ?? $config['service'] ?? null;
    }

    /**
     * phpredis applies each top-level key of the RedisSentinel "ssl" option
     * under the "ssl" stream context section and switches the connection to
     * TLS; the Laravel-style wrappers are unwrapped so both documented forms
     * behave identically on the data plane and the Sentinel plane.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>|null
     */
    public static function resolveSentinelSsl(array $config): ?array
    {
        $ssl = $config['sentinel']['ssl'] ?? null;

        if ($ssl === null) {
            return null;
        }

        if (! is_array($ssl)) {
            throw new ConfigurationException('The sentinel.ssl option must be an array of SSL stream context options.');
        }

        foreach (['stream', 'ssl'] as $wrapper) {
            if (isset($ssl[$wrapper]) && is_array($ssl[$wrapper])) {
                return $ssl[$wrapper];
            }
        }

        return $ssl;
    }

    /**
     * Resolve the configured Sentinel endpoints across all documented config
     * shapes (sentinels list, sentinel.sentinels, single sentinel host).
     * Public static so diagnostic readers (sentinel:status --watch) cannot
     * drift from the shapes the connector accepts.
     *
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, int|string>>
     */
    public static function getSentinels(array $config): array
    {
        $sentinels = $config['sentinels'] ?? $config['sentinel']['sentinels'] ?? null;

        if ($sentinels) {
            if (! is_array($sentinels)) {
                throw new ConfigurationException('The sentinels option must be an array of host/port pairs.');
            }

            foreach ($sentinels as $sentinel) {
                if (! is_array($sentinel)) {
                    throw new ConfigurationException(
                        'Each configured sentinel must be a host/port pair, '.get_debug_type($sentinel).' given.'
                    );
                }
            }

            return $sentinels;
        }

        return [
            [
                'host' => $config['sentinel']['host'] ?? $config['host'] ?? '',
                'port' => $config['sentinel']['port'] ?? $config['port'] ?? 26379,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public static function mergeConnectionOptions(array $config, array $options): array
    {
        $configOptions = Arr::get($config, 'options', []);

        if (isset($config['prefix'])) {
            $configOptions['prefix'] = $config['prefix'];
        }

        $config['options'] = array_merge($options, $configOptions);

        return $config;
    }

    /**
     * Resolve an integer retry setting, falling back when the configured value is
     * null (explicit) or otherwise not a usable non-negative integer, instead of
     * casting null/bool to 0. Numeric strings are accepted so env()-wrapped
     * published configs keep working.
     */
    public static function resolveRetryInt(mixed $value, int $default): int
    {
        // Booleans are never a usable retry count (FILTER_VALIDATE_INT would
        // coerce true to 1): fall back like any other unusable value.
        if (is_bool($value)) {
            return $default;
        }

        $int = filter_var($value, FILTER_VALIDATE_INT);

        return $int !== false && $int >= 0 ? $int : $default;
    }

    /**
     * Resolve a retry message list, falling back when the configured value is
     * null or not an array. An explicit empty array stays valid: it means
     * "never retry on message match".
     *
     * @param  array<int, string>  $default
     * @return array<int, string>
     */
    public static function resolveRetryMessages(mixed $value, array $default): array
    {
        if ($value === null || ! is_array($value)) {
            return $default;
        }

        return array_values(array_filter($value, 'is_string'));
    }

    /**
     * Sentinel only ever reports master-link-status ok|err: an errored link means the
     * replica is disconnected from its master (typical right after a failover or while
     * links re-establish) and would serve stale reads. Public static so the chaos
     * suite's convergence barrier uses the same replica predicate as the connector.
     *
     * @param  array<string, mixed>  $replica
     */
    public static function isHealthyReplica(array $replica): bool
    {
        $flags = $replica['flags'] ?? $replica['role-reported'] ?? '';

        return ! str_contains($flags, 's_down')
            && ! str_contains($flags, 'o_down')
            && ! str_contains($flags, 'disconnected')
            && ($replica['master-link-status'] ?? 'ok') === 'ok';
    }

    /**
     * Normalize and validate a host value.
     *
     * @return string|null Returns null if the host is invalid
     */
    public static function normalizeHost(mixed $host): ?string
    {
        $host = trim((string) $host);

        if ($host === '') {
            return null;
        }

        // Docker container and service names legally contain underscores, which
        // FILTER_FLAG_HOSTNAME rejects; accept them as a relaxed hostname form
        if (str_contains($host, '_')) {
            return preg_match('/^\w[\w.-]*\w$/', $host) === 1 ? $host : null;
        }

        return filter_var($host, FILTER_VALIDATE_IP) !== false
            || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            ? $host
            : null;
    }

    /**
     * Normalize and validate a port value.
     *
     * @return int|null Returns null if the port is invalid
     */
    public static function normalizePort(mixed $port, int $default = 26379): ?int
    {
        // Use default if null
        if ($port === null) {
            return $default;
        }

        // Cast to int
        $port = is_int($port) ? $port : (int) $port;

        // Validate range
        if ($port < 1 || $port > 65535) {
            return null;
        }

        return $port;
    }
}
