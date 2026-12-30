<?php

namespace Goopil\LaravelRedisSentinel\Commands;

use Goopil\LaravelRedisSentinel\Connectors\RedisSentinelConnector;
use Goopil\LaravelRedisSentinel\Connectors\SentinelConfig;
use Goopil\LaravelRedisSentinel\Exceptions\ConfigurationException;
use Goopil\LaravelRedisSentinel\RedisSentinelManager;
use Illuminate\Console\Command;
use Redis;
use RedisException;
use Throwable;

class SentinelStatus extends Command
{
    protected const EVENT_CHANNELS = [
        '+switch-master',
        '+failover-end',
        '+sdown',
        '+odown',
        '+convert-to-slave',
        '+promoted-slave',
    ];

    protected $signature = 'sentinel:status
        {--connection=* : Sentinel connection name from `database.redis` (defaults to all)}
        {--watch : Stream Sentinel pub/sub events (blocking — Ctrl+C to stop)}
        {--json : Emit machine-readable JSON instead of tables}';

    protected $description = 'Show the Redis Sentinel topology of the configured connections';

    /**
     * Exit 0 only when every inspected connection answered; unreachable sentinels
     * are reported per-connection (the loop continues) and fail the command.
     */
    public function handle(RedisSentinelManager $manager): int
    {
        $requested = (array) $this->option('connection');
        $names = $this->sentinelConnectionNames();

        $error = $this->validationError($requested, $names);

        if ($error !== null) {
            $this->error($error);

            return 1;
        }

        if ($this->option('watch')) {
            return $this->watch((array) config('database.redis.'.$names[0]));
        }

        $failures = 0;
        $report = [];

        foreach ($names as $name) {
            try {
                $report[$name] = $this->inspect($manager, $name);
            } catch (Throwable $exception) {
                $failures++;
                $report[$name] = ['error' => $exception->getMessage()];

                if (! $this->option('json')) {
                    $this->error(sprintf('%s: %s', $name, $exception->getMessage()));
                }
            }
        }

        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->renderTables($report);
        }

        return $failures === 0 ? 0 : 1;
    }

    /**
     * Validate the requested connections and --watch usage; null when the
     * invocation is valid.
     *
     * @param  array<int, string>  $requested
     * @param  array<int, string>  $names
     */
    private function validationError(array $requested, array $names): ?string
    {
        $missing = array_diff($requested, $names);

        if ($missing !== []) {
            return 'Unknown or non-Sentinel connection(s): '.implode(', ', $missing);
        }

        if ($names === []) {
            return 'No Redis Sentinel connection defined in `database.redis`.';
        }

        if ($this->option('watch') && count($names) > 1) {
            return 'Pass exactly one --connection to watch (found: '.implode(', ', $names).').';
        }

        return null;
    }

    /**
     * Render a Sentinel pub/sub event as a single console line.
     *
     * Public static so the --watch feed formatting stays testable without
     * opening a blocking subscribe loop.
     */
    public static function formatEvent(string $channel, string $message): string
    {
        if ($channel === '+switch-master') {
            [$name, $oldIp, $oldPort, $newIp, $newPort] = array_pad(explode(' ', trim($message)), 5, '?');

            return sprintf('[+switch-master] %s %s:%s -> %s:%s', $name, $oldIp, $oldPort, $newIp, $newPort);
        }

        return sprintf('[%s] %s', $channel, trim($message));
    }

    /**
     * Arguments for the watch client's connect(): a TLS Sentinel connects with the
     * tls:// scheme and a stream context built from sentinel.ssl (same resolver the
     * connector uses); a plaintext Sentinel connects bare.
     *
     * @param  array<string, mixed>  $config
     * @return array<int, mixed>
     */
    public static function connectArguments(array $config, string $host, int $port): array
    {
        $ssl = SentinelConfig::resolveSentinelSsl($config);

        if ($ssl === null) {
            return [$host, $port, 3.0, null, 0, 0, null];
        }

        return ['tls://'.$host, $port, 3.0, null, 0, 0, ['stream' => $ssl]];
    }

    /**
     * @return list<string>
     */
    private function sentinelConnectionNames(): array
    {
        // Laravel's precedence: a per-connection `client` key overrides the
        // global `database.redis.client` — the manager and the Horizon
        // liveness command resolve the driver the same way.
        $globalClient = config('database.redis.client');
        $names = [];

        foreach ((array) config('database.redis') as $name => $config) {
            if (! is_array($config) || ($config['client'] ?? $globalClient) !== 'phpredis-sentinel') {
                continue;
            }

            if (! isset($config['sentinel']) && ! isset($config['sentinels'])) {
                continue;
            }

            $names[] = $name;
        }

        $requested = (array) $this->option('connection');

        return $requested === [] ? $names : array_values(array_intersect($names, $requested));
    }

    /**
     * Inspect a connection through the same resolution path the runtime uses
     * (connector retry/breaker/TLS handling included) — what you see here is
     * what the application sees.
     *
     * @return array<string, mixed>
     */
    private function inspect(RedisSentinelManager $manager, string $name): array
    {
        $config = (array) config('database.redis.'.$name);
        $service = SentinelConfig::serviceFromConfig($config);

        if ($service === null) {
            throw new ConfigurationException(sprintf("No service name has been specified for the Redis Sentinel connection '%s'.", $name));
        }

        /** @var RedisSentinelConnector $connector */
        $connector = $manager->resolveConnector($name);
        $sentinel = $connector->createSentinel($name);

        return [
            'service' => $service,
            'master' => (array) $sentinel->master($service),
            // phpredis renamed slaves() to replicas() across releases; support both.
            'replicas' => (array) (method_exists($sentinel, 'replicas')
                ? $sentinel->replicas($service)
                : $sentinel->slaves($service)),
            'sentinels' => (array) $sentinel->sentinels($service),
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $report
     */
    private function renderTables(array $report): void
    {
        foreach ($report as $name => $entry) {
            // Failures are reported inline by handle() before the tables render
            if (isset($entry['error'])) {
                continue;
            }

            $master = $entry['master'];

            $this->info(sprintf('%s · service "%s"', $name, $entry['service'] ?? '?'));
            $this->line(sprintf(
                '  master: %s:%s  flags=%s  quorum=%s  down-after=%sms  failover-timeout=%sms',
                $master['ip'] ?? '?',
                $master['port'] ?? '?',
                $master['flags'] ?? '?',
                $master['quorum'] ?? '?',
                $master['down-after-milliseconds'] ?? '?',
                $master['failover-timeout'] ?? '?',
            ));
            $this->line(sprintf(
                '  replicas=%s  other sentinels=%s',
                $master['num-slaves'] ?? '?',
                $master['num-other-sentinels'] ?? '?',
            ));

            foreach ($entry['replicas'] as $replica) {
                $this->line(sprintf(
                    '  replica: %s:%s  flags=%s  master-link-status=%s',
                    $replica['ip'] ?? '?',
                    $replica['port'] ?? '?',
                    $replica['flags'] ?? '?',
                    $replica['master-link-status'] ?? '?',
                ));
            }

            $peers = [];

            foreach ($entry['sentinels'] as $peer) {
                $peers[] = ($peer['ip'] ?? '?').':'.($peer['port'] ?? '?');
            }

            $this->line('  sentinel peers: '.($peers === [] ? 'none' : implode(', ', $peers)));
            $this->newLine();
        }
    }

    /**
     * Stream Sentinel events over a plain pub/sub subscribe. This blocks until
     * the process is terminated (Ctrl+C); no timeout applies while subscribed.
     *
     * @param  array<string, mixed>  $config
     */
    private function watch(array $config): int
    {
        $endpoint = $this->resolveWatchEndpoint($config);

        if ($endpoint === null) {
            return 1;
        }

        // Same contract as getSentinels: a bad sentinel.ssl is a configuration
        // error, reported inline — never a plaintext fallback connection.
        try {
            $args = self::connectArguments($config, $endpoint['host'], $endpoint['port']);
            $redis = $this->connectWatchClient($endpoint, $args);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return 1;
        }

        // @codeCoverageIgnoreStart
        // Blocking pub/sub: manually smoke-tested against a live Sentinel; not
        // exercisable in-suite because subscribe() never returns until disconnect.
        $password = (string) ($config['sentinel']['password'] ?? $config['password'] ?? '');

        if ($password !== '') {
            $redis->auth($password);
        }

        $this->info(sprintf('Watching sentinel events on %s:%d (Ctrl+C to stop).', $endpoint['host'], $endpoint['port']));

        $redis->subscribe(self::EVENT_CHANNELS, function (Redis $redis, string $channel, string $message): void {
            $this->line(self::formatEvent($channel, $message));
        });

        return 0;
        // @codeCoverageIgnoreEnd
    }

    /**
     * Resolve the Sentinel endpoint --watch streams from: rejects unresolvable
     * candidates, emitting the console error itself. TLS eligibility is
     * validated by connectArguments() in watch() — never a plaintext fallback.
     *
     * @param  array<string, mixed>  $config
     * @return array{host: string, port: int}|null
     */
    private function resolveWatchEndpoint(array $config): ?array
    {
        // Same shape resolution the connector uses, so --watch accepts every
        // documented sentinels form (list, sentinel.sentinels, single host)
        try {
            $candidates = SentinelConfig::getSentinels($config);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return null;
        }

        $host = '';
        $port = 26379;

        foreach ($candidates as $candidate) {
            $candidateHost = trim((string) ($candidate['host'] ?? ''));

            if ($candidateHost !== '') {
                $host = $candidateHost;
                $port = (int) ($candidate['port'] ?? 26379);

                break;
            }
        }

        if ($host === '') {
            $this->error('No sentinel host configured.');

            return null;
        }

        return ['host' => $host, 'port' => $port];
    }

    /**
     * Connect the --watch pub/sub client, wrapping transport failures with the
     * sentinel endpoint context the command reports inline (same contract as
     * getSentinels — never a plaintext fallback connection).
     *
     * @param  array{host: string, port: int}  $endpoint
     * @param  array<int, mixed>  $args
     */
    private function connectWatchClient(array $endpoint, array $args): Redis
    {
        $redis = new Redis;

        try {
            $connected = $redis->connect(...$args);
        } catch (RedisException $exception) {
            throw new RedisException(sprintf('Could not connect to sentinel %s:%d: %s', $endpoint['host'], $endpoint['port'], $exception->getMessage()), 0, $exception);
        }

        // @codeCoverageIgnoreStart
        // Defensive: phpredis 5.x returns false instead of throwing.
        if ($connected === false) {
            throw new RedisException(sprintf('Could not connect to sentinel %s:%d: connection refused', $endpoint['host'], $endpoint['port']));
        }
        // @codeCoverageIgnoreEnd

        return $redis;
    }
}
