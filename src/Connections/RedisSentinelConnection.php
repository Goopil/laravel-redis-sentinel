<?php

namespace Goopil\LaravelRedisSentinel\Connections;

use Closure;
use Goopil\LaravelRedisSentinel\Concerns\Loggable;
use Goopil\LaravelRedisSentinel\Concerns\Retryable;
use Goopil\LaravelRedisSentinel\Concerns\RoutesCommands;
use Goopil\LaravelRedisSentinel\Context\ConnectionContext;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Facades\Redis;
use RedisException;
use Throwable;

/**
 * The connection to Redis after connecting through a Sentinel using the PhpRedis extension.
 *
 * NOTE: Most Redis commands (get, set, mget, etc.) are NOT explicitly overridden here.
 * The single retry layer lives in command() (explicit framework methods route through it
 * via $this->command()) and in the wrappers below for methods that bypass command()
 * (scan-family, pipeline, transaction, subscribe-family). __call is deliberately NOT
 * overridden: the framework's __call routes dynamic commands through $this->command(),
 * so overriding it here would create nested retries (up to (limit+1)^2 attempts).
 *
 * NOTE: PacksPhpRedisValues::pack() (used by RedisStore/PhpRedisLock) reads $this->client
 * outside the swap — benign because all context clients share the same connection
 * options/serializer.
 *
 * @method mixed get(string $key) Get the value of a key
 * @method bool set(string $key, mixed $value, mixed $expireResolution = null, mixed $expireTTL = null, mixed $flag = null) Set the string value of a key
 * @method int|false del(array<int, string>|string $key, ...$other_keys) Delete one or more keys
 * @method bool exists(array<int, string>|string $key) Determine if a key exists
 * @method int expire(string $key, int $seconds) Set a key's time to live in seconds
 * @method int ttl(string $key) Get the time to live for a key in seconds
 * @method array<int, string|false> mget(array<int, string> $keys) Get the values of all the given keys
 * @method bool mset(array<string, mixed> $array) Set multiple keys to multiple values
 * @method int|false incr(string $key) Increment the integer value of a key by one
 * @method int|false decr(string $key) Decrement the integer value of a key by one
 * @method int|false incrBy(string $key, int $value) Increment the integer value of a key by the given amount
 * @method float|false incrByFloat(string $key, float $value) Increment the float value of a key by the given amount
 * @method mixed hGet(string $key, string $field) Get the value of a hash field
 * @method bool hSet(string $key, string $field, mixed $value) Set the string value of a hash field
 * @method int|false hDel(string $key, string $field, ...$other_fields) Delete one or more hash fields
 * @method bool hExists(string $key, string $field) Determine if a hash field exists
 * @method array<string, string> hGetAll(string $key) Get all the fields and values in a hash
 * @method array<int, string> hKeys(string $key) Get all the fields in a hash
 * @method array<int, string> hVals(string $key) Get all the values in a hash
 * @method int hLen(string $key) Get the number of fields in a hash
 * @method int|false lPush(string $key, ...$values) Prepend one or multiple values to a list
 * @method int|false rPush(string $key, ...$values) Append one or multiple values to a list
 * @method mixed lPop(string $key) Remove and get the first element in a list
 * @method mixed rPop(string $key) Remove and get the last element in a list
 * @method int lLen(string $key) Get the length of a list
 * @method array<int, string> lRange(string $key, int $start, int $stop) Get a range of elements from a list
 * @method int|false sAdd(string $key, ...$values) Add one or more members to a set
 * @method int|false sRem(string $key, ...$values) Remove one or more members from a set
 * @method array<int, string> sMembers(string $key) Get all the members in a set
 * @method bool sIsMember(string $key, mixed $value) Determine if a given value is a member of a set
 * @method int sCard(string $key) Get the number of members in a set
 * @method int|false zAdd(string $key, mixed $options, mixed $score1, mixed $value1 = null, mixed $score2 = null, mixed $value2 = null) Add one or more members to a sorted set, or update its score if it already exists
 * @method int|false zRem(string $key, ...$values) Remove one or more members from a sorted set
 * @method array<int|string, mixed> zRange(string $key, int $start, int $stop, bool $withScores = false) Return a range of members in a sorted set, by index
 * @method array<int|string, mixed> zRevRange(string $key, int $start, int $stop, bool $withScores = false) Return a range of members in a sorted set, by index, with scores ordered from high to low
 * @method int zCard(string $key) Get the number of members in a sorted set
 * @method float|false zScore(string $key, mixed $member) Get the score associated with the given member in a sorted set
 */
class RedisSentinelConnection extends PhpRedisConnection
{
    use Loggable;
    use Retryable;
    use RoutesCommands;

    /**
     * Allowed read-only commands.
     */
    protected const READ_ONLY_COMMAND = [
        'get', 'bitcount', 'bitpos', 'getbit', 'getrange', 'strlen', 'mget',
        'hget', 'hgetall', 'hkeys', 'hlen', 'hmget', 'hexists', 'hvals', 'hstrlen', 'hscan',
        'lindex', 'llen', 'lrange', 'lpos',
        'scard', 'sismember', 'smismember', 'smembers', 'srandmember', 'sscan',
        'zcard', 'zcount', 'zlexcount', 'zrange', 'zrank', 'zrevrange', 'zrevrank', 'zscore', 'zscan',
        'zrangebyscore', 'zrevrangebyscore', 'zrangebylex', 'zrevrangebylex',
        'exists', 'scan', 'type', 'pttl', 'ttl',
        'object',
        'time', 'dbsize',
        'geohash', 'geopos', 'geodist', 'geosearch', 'georadius_ro', 'georadiusbymember_ro',
    ];

    /** @var array<int, string>|null */
    protected ?array $readOnlyCommands = null;

    /**
     * The master client instance provided at construction time. Non-split
     * connections always use it; split connections use it as the worker/fallback
     * state master so FPM never creates extra connections.
     */
    protected \Redis $initialMaster;

    /**
     * The master connection creation callback.
     *
     * @var callable|null
     */
    protected $masterConnector;

    /**
     * The read-only connection creation callback.
     *
     * @var callable|null
     */
    protected $readConnector;

    /**
     * Per-execution-unit storage (process slot for FPM/CLI, coroutine slot for
     * Swoole/OpenSwoole). Lazily created on first state access. It is only an
     * ArrayObject holder: non-split connections short-circuit per-context
     * client creation elsewhere, so routing never builds clients from it.
     */
    private ?ConnectionContext $context = null;

    /**
     * Create a new Redis Sentinel connection.
     *
     * @param  \Redis  $client  The master client instance
     * @param  callable|null  $connector  Callback to create a new master connection
     * @param  array<string, mixed>  $config  Connection configuration
     * @param  callable|null  $readConnector  Callback to create a new read-only connection
     * @param  ConnectionContext|null  $context  Execution context store; defaults to a process/coroutine-aware one
     */
    public function __construct($client, ?callable $connector = null, array $config = [], ?callable $readConnector = null, ?ConnectionContext $context = null)
    {
        parent::__construct($client, $connector, $config);

        $this->initialMaster = $client;
        $this->masterConnector = $connector;
        $this->readConnector = $readConnector;
        $this->context = $context;

        // Seed the current (worker) slot with the constructor client: the FPM/CLI
        // fallback keeps using it and creates no extra connection.
        $this->state()->master = $client;

        $this->readOnlyCommands = array_unique(array_merge(
            self::READ_ONLY_COMMAND,
            array_map(strtolower(...), $config['read_commands'] ?? []),
        ));
    }

    /**
     * Get the underlying Redis client: the current execution unit's master.
     *
     * Laravel's own pipeline()/transaction() call this method, which routes them
     * to the right per-context master.
     */
    public function client(): \Redis
    {
        return $this->readConnector === null ? $this->initialMaster : $this->contextMaster();
    }

    /**
     * @param  array<int|string, mixed>|null  $options
     *
     * @throws Throwable
     */
    public function scan($cursor, $options = []): mixed
    {
        return $this->retry(
            function () use (&$cursor, $options) {
                return parent::scan($cursor, $options);
            },
            __FUNCTION__,
            function () use (&$cursor) {
                $cursor = null;
            }
        );
    }

    /**
     * @param  array<int|string, mixed>|null  $options
     *
     * @throws Throwable
     */
    public function zscan($key, $cursor, $options = []): mixed
    {
        return $this->retry(
            function () use ($key, &$cursor, $options) {
                return parent::zscan($key, $cursor, $options);
            },
            __FUNCTION__,
            function () use (&$cursor) {
                $cursor = null;
            }
        );
    }

    /**
     * @param  array<int|string, mixed>|null  $options
     *
     * @throws Throwable
     */
    public function hscan($key, $cursor, $options = []): mixed
    {
        return $this->retry(
            function () use ($key, &$cursor, $options) {
                return parent::hscan($key, $cursor, $options);
            },
            __FUNCTION__,
            function () use (&$cursor) {
                $cursor = null;
            }
        );
    }

    /**
     * @param  array<int|string, mixed>|null  $options
     *
     * @throws Throwable
     */
    public function sscan($key, $cursor, $options = []): mixed
    {
        return $this->retry(
            function () use ($key, &$cursor, $options) {
                return parent::sscan($key, $cursor, $options);
            },
            __FUNCTION__,
            function () use (&$cursor) {
                $cursor = null;
            }
        );
    }

    /**
     * Remove all keys from the current database and reset stickiness.
     *
     * @param  bool|null  $async  true requests a non-blocking flush, null/false blocks
     *
     * @throws Throwable
     */
    public function flushdb($async = null): mixed
    {
        try {
            return $this->command('flushdb', $this->asyncFlushArguments((bool) $async));
        } finally {
            // Reset stickiness after flushing since all data is gone
            $this->state()->wroteToMaster = false;
        }
    }

    /**
     * Remove all keys from all databases and reset stickiness.
     *
     * @param  bool|null  $sync  true/null perform a blocking flush, false requests a non-blocking flush
     *
     * @throws Throwable
     */
    public function flushall(?bool $sync = null): bool|\Redis
    {
        try {
            return $this->command('flushall', $sync === false ? $this->asyncFlushArguments(true) : []);
        } finally {
            // Reset stickiness after flushing since all data is gone
            $this->state()->wroteToMaster = false;
        }
    }

    /**
     * @return array<int, mixed>|\Redis
     *
     * @throws Throwable
     */
    public function pipeline(?callable $callback = null): array|\Redis
    {
        $state = $this->state();
        $state->transactionLevel++;

        try {
            return $this->retry(
                fn () => parent::pipeline($callback),
                __FUNCTION__
            );
        } finally {
            $state->transactionLevel--;
        }
    }

    /**
     * @return array<int, mixed>|\Redis
     *
     * @throws Throwable
     */
    public function transaction(?callable $callback = null): array|\Redis
    {
        $state = $this->state();
        $state->transactionLevel++;

        try {
            return $this->retry(
                fn () => parent::transaction($callback),
                __FUNCTION__
            );
        } finally {
            $state->transactionLevel--;
        }
    }

    /**
     * @param  array<int, string>|string  $channels
     *
     * @throws Throwable
     */
    public function subscribe($channels, Closure $callback): void
    {
        $this->retry(
            fn () => parent::subscribe($channels, $callback),
            __FUNCTION__
        );
    }

    /**
     * @param  array<int, string>|string  $channels
     *
     * @throws Throwable
     */
    public function psubscribe($channels, Closure $callback): void
    {
        $this->retry(
            fn () => parent::psubscribe($channels, $callback),
            __FUNCTION__
        );
    }

    /**
     * @param  array<int|string, mixed>  $parameters
     *
     * @throws Throwable
     * @throws RedisException
     */
    public function command($method, array $parameters = []): mixed
    {
        return $this->retry(
            function () use ($method, $parameters) {
                $connector = $this->connector;

                // Transiently inert connector: parent::command()'s catch-block
                // reconnect must not fire, this connection owns the retry path.
                /** @phpstan-ignore assign.propertyType (intentional null swap, restored in finally) */
                $this->connector = null;

                try {
                    return parent::command($method, $parameters);
                } finally {
                    $this->connector = $connector;
                }
            },
            $method
        );
    }

    /**
     * Laravel retries read-only commands internally in PhpRedisConnection::command()
     * by calling the connector closure with $refresh = false, reconnecting to the
     * cached (possibly demoted) node without dispatching events; on Laravel 13+ it
     * also nests retries. Neutralize it entirely so this connection's retry() wrapper
     * stays the single retry path.
     *
     * No-op on Laravel 10-12, where the parent has no isRetryable() method.
     *
     * The connector nulling above also neutralizes the parent's catch-block
     * reconnect (which passes $refresh = false) on all supported versions.
     *
     * @param  string  $method
     * @param  array<int|string, mixed>  $parameters
     */
    protected function isRetryable($method, array $parameters): bool
    {
        return false;
    }

    /**
     * Disconnect the current execution unit's clients. In non-split mode this
     * closes the constructor client, exactly like the parent implementation.
     */
    public function disconnect(): void
    {
        if ($this->readConnector === null) {
            parent::disconnect();

            return;
        }

        $state = $this->state();

        try {
            $state->master?->close();
        } finally {
            $state->read?->close();
            $state->master = null;
            $state->read = null;
        }
    }
}
