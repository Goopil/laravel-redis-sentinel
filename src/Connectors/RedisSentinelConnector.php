<?php

namespace Goopil\LaravelRedisSentinel\Connectors;

use Closure;
use Goopil\LaravelRedisSentinel\Concerns\Loggable;
use Goopil\LaravelRedisSentinel\Concerns\Retryable;
use Goopil\LaravelRedisSentinel\Connections\RedisSentinelConnection;
use Goopil\LaravelRedisSentinel\Context\ConnectionContext;
use Goopil\LaravelRedisSentinel\Context\ExecutionContext;
use Goopil\LaravelRedisSentinel\Events\RedisSentinelMasterFailed;
use Goopil\LaravelRedisSentinel\Events\RedisSentinelMasterMaxRetryFailed;
use Goopil\LaravelRedisSentinel\Events\RedisSentinelMasterReconnected;
use Goopil\LaravelRedisSentinel\Events\RedisSentinelReplicaFallback;
use Goopil\LaravelRedisSentinel\Events\RedisSentinelResolutionBreakerOpen;
use Goopil\LaravelRedisSentinel\Exceptions\ConfigurationException;
use Goopil\LaravelRedisSentinel\Exceptions\NotImplementedException;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Redis\Connections\PhpRedisClusterConnection;
use Illuminate\Redis\Connectors\PhpRedisConnector;
use Illuminate\Support\Arr;
use Redis;
use RedisException;
use RedisSentinel;
use Throwable;

/**
 * Allows connecting to a Sentinel driven Redis master using the PhpRedis extension.
 */
class RedisSentinelConnector extends PhpRedisConnector
{
    use Loggable;
    use Retryable;

    protected NodeAddressCache $masterCache;

    protected ConfigRepository $config;

    protected ?string $phpredisVersion = null;

    private const BREAKER_THRESHOLD = 2;

    private const BREAKER_COOLDOWN_SECONDS = 5.0;

    /**
     * Per-cluster Sentinel resolution breaker state, keyed by node cache key
     * (service + Sentinel endpoints): one cluster's outage must never block
     * another cluster's resolution. An absent entry means the breaker is closed.
     *
     * @var array<string, array{failures: int, openedAt: ?float, lastException: ?Throwable}>
     */
    private static array $resolutionBreakers = [];

    /**
     * Execution-context store for the telemetry reentry flag, shared by every
     * connector instance (the manager's bind() registration news one up per
     * resolution, so per-instance stores could not see each other's flag and a
     * manager-reentrant listener would recurse). ExecutionContext scopes the
     * flag per coroutine under Swoole/OpenSwoole via coroutine storage, and to
     * the process otherwise — the same-context suppression both cases need.
     */
    private static ?ConnectionContext $telemetryContext = null;

    /**
     * Test-only seam: forces the coroutine branch of buildClientConfig() without
     * a running Swoole/OpenSwoole runtime. Must remain false in production.
     */
    public static bool $forceCoroutineDetection = false;

    public function __construct(NodeAddressCache $masterCache, ConfigRepository $config)
    {
        $this->masterCache = $masterCache;
        $this->config = $config;

        $this->setRetryLimit(SentinelConfig::resolveRetryInt($config->get('phpredis-sentinel.retry.sentinel.attempts'), $this->retryLimit))
            ->setRetryDelay(SentinelConfig::resolveRetryInt($config->get('phpredis-sentinel.retry.sentinel.delay'), $this->retryDelay))
            ->setRetryMessages(SentinelConfig::resolveRetryMessages($config->get('phpredis-sentinel.retry.sentinel.messages'), $this->retryMessages));
    }

    /**
     * {@inheritdoc}
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $options
     *
     * @throws RedisException|Throwable
     */
    public function connect(array $config, array $options): RedisSentinelConnection
    {
        $config = Arr::except($config, 'command_retries');
        $config['read_commands'] = Arr::get($config, 'read_commands')
            ?? $this->config->get('phpredis-sentinel.read_commands', []);

        $connectionConfig = SentinelConfig::mergeConnectionOptions($config, $options);
        $connector = fn ($refresh = false) => $this->createClient($connectionConfig, $refresh);

        $readConnector = null;
        if (Arr::get($config, 'read_only_replicas', false)) {
            $readConnector = fn ($refresh = false) => $this->createClient($connectionConfig, $refresh, true);
        }

        return (new RedisSentinelConnection($connector(), $connector, $config, $readConnector))
            ->setRetryLimit(SentinelConfig::resolveRetryInt(
                Arr::get($config, 'retry.redis.attempts'),
                SentinelConfig::resolveRetryInt($this->config->get('phpredis-sentinel.retry.redis.attempts'), $this->retryLimit)
            ))
            ->setRetryDelay(SentinelConfig::resolveRetryInt(
                Arr::get($config, 'retry.redis.delay'),
                SentinelConfig::resolveRetryInt($this->config->get('phpredis-sentinel.retry.redis.delay'), $this->retryDelay)
            ))
            ->setRetryMessages(SentinelConfig::resolveRetryMessages(
                Arr::get($config, 'retry.redis.messages'),
                SentinelConfig::resolveRetryMessages($this->config->get('phpredis-sentinel.retry.redis.messages'), $this->retryMessages)
            ));
    }

    /**
     * {@inheritdoc}
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $clusterOptions
     * @param  array<string, mixed>  $options
     */
    public function connectToCluster(array $config, array $clusterOptions, array $options): PhpRedisClusterConnection
    {
        throw new NotImplementedException('The Redis Sentinel driver does not support connecting to clusters.');
    }

    public function createSentinel(string $name): RedisSentinel
    {
        $config = config('database.redis.'.$name);

        if (! Arr::has($config, 'sentinel') && ! Arr::has($config, 'sentinels')) {
            throw new RedisException(sprintf('No sentinel config'));
        }

        $service = SentinelConfig::serviceFromConfig($config);

        if (empty($service)) {
            throw new ConfigurationException(sprintf("No service name has been specified for the Redis Sentinel connection '%s'.", $name));
        }

        $key = SentinelConfig::getNodeCacheKey($config);

        return $this->resolveViaSentinel($service, 'connectToSentinel', $key, fn () => $this->connectToSentinel($config));
    }

    /**
     * Create the PhpRedis client instance which connects to Redis Sentinel.
     *
     *
     * @param  array<string, mixed>  $config
     *
     * @throws ConfigurationException
     * @throws RedisException
     * @throws Throwable
     */
    protected function createClient(array $config, bool $refresh = false, bool $readOnly = false): Redis
    {
        if (! Arr::has($config, 'sentinel') && ! Arr::has($config, 'sentinels')) {
            return parent::createClient($config);
        }

        ['ip' => $ip, 'port' => $port] = $readOnly
            ? $this->getReplicaAddress($config, $refresh)
            : $this->getMasterAddress($config, $refresh);

        return parent::createClient($this->buildClientConfig($config, $ip, $port));
    }

    /**
     * Build the PhpRedis client options for a resolved node address.
     *
     * Clients created inside a coroutine must not use phpredis persistent
     * sockets: the persistent connection table is process-wide, so such a
     * client would share its socket with other coroutines and reintroduce
     * response interleaving.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    protected function buildClientConfig(array $config, string $ip, int $port): array
    {
        $persistent = self::$forceCoroutineDetection || ExecutionContext::inCoroutine()
            ? 0
            : Arr::get($config, 'persistent') ?? Arr::get($config, 'sentinel.persistent', 0);

        return array_merge(
            Arr::get($config, 'options', []),
            // Deliberately excluded: max_retries/backoff_* — this package owns the retry path.
            Arr::only($config, [
                'username', 'persistent_id', 'name', 'scan',
                'serializer', 'compression', 'compression_level', 'tcp_keepalive',
            ]),
            [
                'host' => $ip,
                'port' => $port,
                'password' => Arr::get($config, 'password', ''),
                'timeout' => Arr::get($config, 'timeout', 5.0),
                'read_timeout' => Arr::get($config, 'read_timeout', 60.0),
                'retry_interval' => Arr::get($config, 'retry_interval') ?? Arr::get($config, 'sentinel.retry_interval', 0),
                'persistent' => $persistent,
                'database' => Arr::get($config, 'database') ?? Arr::get($config, 'sentinel.database', 0),
            ]
        );
    }

    /**
     * Get the master address from Sentinel.
     *
     * @param  array<string, mixed>  $config
     * @return array{ip: string, port: int}
     *
     * @throws Throwable
     */
    protected function getMasterAddress(array $config, bool $refresh = false): array
    {
        $service = SentinelConfig::serviceFromConfig($config);

        if ($service === null) {
            throw new ConfigurationException('No service name has been specified for the Redis Sentinel connection.');
        }

        if ($refresh) {
            $this->masterCache->forgetMaster(SentinelConfig::getNodeCacheKey($config));
        }

        if ($master = $this->masterCache->get(SentinelConfig::getNodeCacheKey($config))) {
            return $master;
        }

        $key = SentinelConfig::getNodeCacheKey($config);

        ['ip' => $ip, 'port' => $port] = $this->resolveViaSentinel(
            $service,
            'getMasterAddress',
            $key,
            function () use ($config, $service) {
                if ($master = $this->connectToSentinel($config)->master($service)) {
                    return $master;
                }

                throw new RedisException(sprintf("No master found for service '%s'.", $service));
            },
        );

        $this->masterCache->set(SentinelConfig::getNodeCacheKey($config), $ip, $port);

        return ['ip' => $ip, 'port' => $port];
    }

    /**
     * Get a replica address from Sentinel.
     *
     * @param  array<string, mixed>  $config
     * @return array{ip: string, port: int}
     *
     * @throws Throwable
     */
    protected function getReplicaAddress(array $config, bool $refresh = false): array
    {
        $service = SentinelConfig::serviceFromConfig($config);

        if ($service === null) {
            throw new ConfigurationException('No service name has been specified for the Redis Sentinel connection.');
        }

        if ($refresh) {
            $this->masterCache->forgetReplicas(SentinelConfig::getNodeCacheKey($config));
        }

        $replicas = $this->masterCache->getReplicas(SentinelConfig::getNodeCacheKey($config));

        if (empty($replicas)) {
            $key = SentinelConfig::getNodeCacheKey($config);

            $slaves = $this->resolveViaSentinel(
                $service,
                'getReplicaAddress',
                $key,
                function () use ($config, $service) {
                    $result = self::sentinelReplicas($this->connectToSentinel($config), $service);

                    if ($result === false) {
                        throw new RedisException(sprintf("No replicas found for service '%s'.", $service));
                    }

                    return $result;
                },
            );

            // Filter healthy replicas
            $replicas = array_values(array_filter($slaves, SentinelConfig::isHealthyReplica(...)));

            if (empty($replicas)) {
                $this->log('No healthy replica, reads fall back to the master', ['service' => $service, 'replicas' => $slaves], 'warning');
                $this->dispatchSafely(new RedisSentinelReplicaFallback($service, $slaves));

                return $this->getMasterAddress($config, $refresh);
            }

            $this->masterCache->setReplicas(SentinelConfig::getNodeCacheKey($config), $replicas);
        }

        $replica = $replicas[random_int(0, count($replicas) - 1)];

        return [
            'ip' => $replica['ip'] ?? $replica[0],
            'port' => $replica['port'] ?? $replica[1],
        ];
    }

    /**
     * Connect to the configured Redis Sentinel instance.
     *
     * When no Sentinel host is reachable the reported cause is the LAST failure
     * observed across the node loop (most recent, most specific). Earlier failures
     * are not preserved — the ConfigurationException carries only this one.
     *
     *
     * @param  array<string, mixed>  $config
     *
     * @throws ConfigurationException
     */
    protected function connectToSentinel(array $config): RedisSentinel
    {
        $sentinels = SentinelConfig::getSentinels($config);
        $ssl = SentinelConfig::resolveSentinelSsl($config);

        if ($ssl !== null && ! $this->needParamsAsArray()) {
            throw new ConfigurationException(sprintf(
                'Sentinel TLS (sentinel.ssl) requires the phpredis array-form constructor (phpredis >= 6.0); installed: %s.',
                (string) phpversion('redis'),
            ));
        }

        $lastException = null;

        foreach ($sentinels as $sentinel) {
            $host = SentinelConfig::normalizeHost($sentinel['host'] ?? '');
            $port = SentinelConfig::normalizePort($sentinel['port'] ?? null);

            // Skip invalid hosts
            if ($host === null) {
                $this->log('Invalid sentinel host', ['host' => $sentinel['host'] ?? ''], 'warning');

                continue;
            }

            // Skip invalid ports
            if ($port === null) {
                $this->log('Invalid sentinel port', ['port' => $sentinel['port'] ?? '', 'host' => $host], 'warning');

                continue;
            }

            $options = [
                'host' => $host,
                'port' => $port,
                'connectTimeout' => $config['sentinel']['timeout'] ?? 1.0,
                'persistent' => $config['sentinel']['persistent'] ?? $config['persistent'] ?? null,
                'retryInterval' => $config['sentinel']['retry_interval'] ?? $config['retry_interval'] ?? 0,
                'readTimeout' => $config['sentinel']['read_timeout'] ?? 60.0,
            ];

            if (($password = $config['sentinel']['password'] ?? $config['password'] ?? '') !== '') {
                $options['auth'] = $password;
            }

            if ($ssl !== null) {
                $options['ssl'] = $ssl;
            }

            try {
                $instance = $this->createSentinelInstance($options);

                if ($instance->ping()) {
                    return $instance;
                }

                $lastException = new RedisException(
                    sprintf('Sentinel %s:%d did not respond to ping.', $host, $port)
                );
            } catch (Throwable $e) {
                $lastException = $e;

                continue;
            }
        }

        throw new ConfigurationException(
            'No reachable Redis Sentinel host found.',
            0,
            $lastException
        );
    }

    /**
     * phpredis renamed RedisSentinel::slaves() to replicas() in 6.0 (deprecated
     * alias kept): SentinelStatus::inspect() already read both names, and this
     * is the connector twin, so a future alias removal cannot break one side only.
     *
     * @return array<int, mixed>|false
     */
    public static function sentinelReplicas(RedisSentinel $sentinel, string $service): array|false
    {
        return method_exists($sentinel, 'replicas')
            ? $sentinel->replicas($service)
            : $sentinel->slaves($service);
    }

    /**
     * Sentinel resolution failures surface as a ConfigurationException wrapping
     * the transport cause; the connector only ever retries its own wrapped
     * failures (no user callback crosses this path), so the message-based
     * contract keeps applying to every Throwable here.
     */
    protected function isRetryableException(Throwable $exception): bool
    {
        return true;
    }

    /**
     * Shared Sentinel resolution path: the breaker is guarded outside and inside
     * the retry loop, resolutions are recorded in the breaker, and failures are
     * retried with the Sentinel event/log callbacks.
     *
     * @param  (Closure(): mixed)  $fetch
     *
     * @throws Throwable
     */
    private function resolveViaSentinel(string $service, string $method, string $key, Closure $fetch): mixed
    {
        $this->guardSentinelResolution($key, $service, $method);

        return $this->retryOnFailure(
            function () use ($fetch, $key, $service, $method) {
                // Suppressed attempts are already surfaced by the retry loop's
                // own failure event, so the inner guard stays silent.
                $this->guardSentinelResolution($key, $service, $method, emit: false);

                try {
                    $result = $fetch();

                    $this->recordSentinelSuccess($key);

                    return $result;
                } catch (Throwable $e) {
                    $this->recordSentinelFailure($key, $e);

                    throw $e;
                }
            },
            onFail: $this->onSentinelFail($service, $method),
            onReconnect: $this->onSentinelReconnect($service, $method),
            onMaxFail: $this->onSentinelMaxFail($service, $method),
        );
    }

    /**
     * Rethrow the stored resolution error while the breaker is open. The outer
     * (pre-retry) guard emits the breaker-open event and logs; the inner guard
     * runs mid-retry-loop with emit: false.
     *
     * @throws Throwable the stored resolution failure
     */
    private function guardSentinelResolution(string $key, string $service = '', string $method = '', bool $emit = true): void
    {
        $breaker = self::$resolutionBreakers[$key] ?? null;

        if ($breaker === null || $breaker['openedAt'] === null) {
            return;
        }

        if ((microtime(true) - $breaker['openedAt']) >= self::BREAKER_COOLDOWN_SECONDS) {
            unset(self::$resolutionBreakers[$key]);

            return;
        }

        $lastException = $breaker['lastException'];

        if ($lastException !== null) {
            $telemetry = self::telemetryContext()->storage();
            $flag = 'breaker-telemetry-'.$key;

            // Reentry guard: a synchronous listener (or Redis-backed log channel)
            // resolving the same unresolved connection re-enters this guard while
            // the breaker is open; without the flag recursion only ends at memory
            // exhaustion. Cleared in finally so independent commands keep receiving
            // telemetry; coroutine-scoped storage keeps concurrent coroutines
            // independent while the breaker state itself stays shared.
            if ($emit && ! isset($telemetry[$flag])) {
                $telemetry[$flag] = true;

                try {
                    $this->dispatchSafely(new RedisSentinelResolutionBreakerOpen($service, $lastException, $method));

                    $this->log($method.' - resolution suppressed by breaker', [
                        'service' => $service,
                        'method' => $method,
                        'reason' => $lastException->getMessage(),
                    ], 'warning');
                } finally {
                    unset($telemetry[$flag]);
                }
            }

            throw $lastException;
        }
    }

    private static function telemetryContext(): ConnectionContext
    {
        return self::$telemetryContext ??= new ExecutionContext;
    }

    private function recordSentinelFailure(string $key, Throwable $exception): void
    {
        // Only Sentinel unreachability (connectToSentinel exhausting all hosts) opens the breaker;
        // a reachable Sentinel that has no master/replicas for the service is not a Sentinel outage.
        if (! $exception instanceof ConfigurationException) {
            return;
        }

        $breaker = self::$resolutionBreakers[$key] ?? ['failures' => 0, 'openedAt' => null, 'lastException' => null];
        $breaker['failures']++;
        $breaker['lastException'] = $exception;

        if ($breaker['failures'] >= self::BREAKER_THRESHOLD) {
            $breaker['openedAt'] = microtime(true);
        }

        self::$resolutionBreakers[$key] = $breaker;
    }

    private function recordSentinelSuccess(string $key): void
    {
        unset(self::$resolutionBreakers[$key]);
    }

    /**
     * phpredis >= 6 accepts the option-hash constructor; older versions only
     * accept positional arguments, so the call is triaged by runtime version.
     *
     * @param  array<string, mixed>  $options
     */
    protected function createSentinelInstance(array $options): RedisSentinel
    {
        return $this->needParamsAsArray()
            ? new RedisSentinel($options)
            : new RedisSentinel(...array_values($options));
    }

    private function needParamsAsArray(): bool
    {
        if ($this->phpredisVersion === null) {
            $version = phpversion('redis');

            // @codeCoverageIgnoreStart
            // The test suite cannot run with the extension unloaded.
            if ($version === false) {
                throw new ConfigurationException('PhpRedis extension is not loaded');
            }
            // @codeCoverageIgnoreEnd

            $this->phpredisVersion = $version;
        }

        return version_compare($this->phpredisVersion, '6.0', '>=');
    }

    protected function onSentinelFail(string $service, string $method): Closure
    {
        return function ($exception, $attempts) use ($service, $method) {
            $this->dispatchSafely(new RedisSentinelMasterFailed($service, $exception, $method, $attempts));

            $this->log($method.' - fail', [
                'method' => $method,
                'reason' => $exception->getMessage(),
                'attempts' => $attempts,
                'service' => $service,
            ], 'error');
        };
    }

    protected function onSentinelReconnect(string $service, string $method): Closure
    {
        return function ($attempts) use ($service, $method) {
            $this->dispatchSafely(new RedisSentinelMasterReconnected($service, $method, $attempts));

            $this->log($method.' - reconnected', [
                'method' => $method,
                'attempts' => $attempts,
                'service' => $service,
            ]);
        };
    }

    protected function onSentinelMaxFail(string $service, string $method): Closure
    {
        return function ($exception, $attempts) use ($service, $method) {
            $this->dispatchSafely(new RedisSentinelMasterMaxRetryFailed($service, $exception, $method, $attempts));

            $this->log($method.' - max fail', [
                'method' => $method,
                'reason' => $exception->getMessage(),
                'attempts' => $attempts,
                'service' => $service,
            ], 'error');
        };
    }

    /**
     * @deprecated Use SentinelConfig::serviceFromConfig() instead. Removed in the next major.
     *
     * @param  array<string, mixed>  $config
     */
    public static function serviceFromConfig(array $config): ?string
    {
        return SentinelConfig::serviceFromConfig($config);
    }

    /**
     * @deprecated Use SentinelConfig::getSentinels() instead. Removed in the next major.
     *
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, int|string>>
     */
    public static function getSentinels(array $config): array
    {
        return SentinelConfig::getSentinels($config);
    }
}
