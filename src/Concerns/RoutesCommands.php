<?php

namespace Goopil\LaravelRedisSentinel\Concerns;

use Closure;
use Goopil\LaravelRedisSentinel\Context\ConnectionState;
use Goopil\LaravelRedisSentinel\Context\ExecutionContext;
use Goopil\LaravelRedisSentinel\Events\RedisSentinelConnectionFailed;
use Goopil\LaravelRedisSentinel\Events\RedisSentinelConnectionMaxRetryFailed;
use Goopil\LaravelRedisSentinel\Events\RedisSentinelConnectionReconnected;
use RedisException;
use Throwable;

/**
 * Client routing and retry for the Sentinel connection: resolves which client
 * (master or replica) each command runs on for the current execution context,
 * swaps it in for the duration of the attempt and refreshes the failing node
 * on error. Relies on the state and properties owned by RedisSentinelConnection.
 */
trait RoutesCommands
{
    /**
     * The state of the current execution unit: stickiness, transaction level and
     * its lazily created master/replica clients.
     */
    private function state(): ConnectionState
    {
        // Lazy fallback for partially mocked instances (no constructor ran).
        $context = $this->context ??= new ExecutionContext;

        return $context->storage()['state'] ??= new ConnectionState;
    }

    /**
     * The current execution unit's master client: the constructor client in
     * non-split mode, the context's lazily created one in split mode.
     */
    private function contextMaster(): \Redis
    {
        $state = $this->state();

        return $state->master ??= $this->masterConnector
            ? ($this->masterConnector)(false)
            : $this->initialMaster;
    }

    /**
     * Reconnect a client after a failed attempt. A reconnect that throws must
     * not short-circuit the retry loop: the next attempt rethrows the command
     * failure and the max-retry bookkeeping can still run (#47).
     */
    private function reconnectClient(callable $connector, string $name): ?\Redis
    {
        try {
            return call_user_func($connector, true);
        } catch (Throwable $reconnectException) {
            $this->log($name.' - reconnect failed', [
                'method' => $name,
                'reason' => $reconnectException->getMessage(),
                'connection' => $this->name,
            ], 'error');

            return null;
        }
    }

    /**
     * Run one attempt of the command on the client the routing picks.
     *
     * @param  \Redis|null  $usedClient  Receives the client the command actually ran on.
     *
     * @param-out \Redis $usedClient
     *
     * @throws Throwable
     */
    private function executeWithClientSwap(callable $callback, string $name, ?\Redis &$usedClient): mixed
    {
        // Determine which client to use for this command
        $targetClient = $this->resolveClientForCommand($name);
        $usedClient = $targetClient;

        // CRITICAL: Temporarily swap $this->client to the target client
        // This is necessary because parent class methods use $this->client.
        // Routing never reads $this->client outside this swap window, which
        // is what makes the swap safe under cooperative scheduling: with 3+
        // interleaved coroutines the restores cascade and can leave $this->client
        // pointing at a foreign context's master — harmless, since no command is
        // ever dispatched through the stale value.
        $previous = $this->client;
        $this->client = $targetClient;

        try {
            // phpredis >= 6 reports EVAL/EVALSHA server errors (e.g. -READONLY
            // from a node demoted by a failover) only through getLastError(),
            // returning false instead of throwing, so the retry below would
            // never see the failure and a queue push would be silently dropped.
            // A script legitimately returning nil also yields false, so the
            // stored error is the only discriminator; clear it first so a stale
            // error from a previous command cannot false-positive.
            if ($this->isScriptCommand($name)) {
                $targetClient->clearLastError();
            }

            $result = $callback();

            if ($result === false && $this->isScriptCommand($name)) {
                $error = $targetClient->getLastError();

                if ($error !== null) {
                    throw new RedisException($error);
                }
            }

            return $result;
        } finally {
            $this->client = $previous;
        }
    }

    /**
     * Refresh the node the failed attempt ran on: the read replica when the
     * attempt was a routed read, the master otherwise (write or sticky read).
     */
    private function refreshFailingNode(string $name, ?\Redis $usedClient): void
    {
        $state = $this->state();

        if ($usedClient !== $state->master && $this->readConnector) {
            // The failing attempt ran on the read replica - refresh it
            $refreshed = $this->reconnectClient($this->readConnector, $name);

            if ($refreshed !== null) {
                $state->read = $refreshed;
            }
        } elseif ($this->masterConnector) {
            // The failing attempt ran on the master (write or sticky/fallback read)
            // - refresh it
            $refreshed = $this->reconnectClient($this->masterConnector, $name);

            if ($refreshed !== null) {
                $state->master = $refreshed;
                $this->initialMaster = $refreshed;
                $this->client = $refreshed;
            }
        }
    }

    /**
     * Execute the given callback with retry logic.
     *
     * This method ensures that:
     * - Write commands ALWAYS use the master client
     * - Read commands use replica (if available) unless wroteToMaster is true
     * - Client references are never mixed or corrupted
     *
     * @throws Throwable
     */
    private function retry(callable $callback, string $name, ?Closure $onFailExtra = null): mixed
    {
        $isReadOnly = $this->isReadOnlyCommand($name);

        $usedClient = null;

        $result = $this->retryOnFailure(
            function () use ($callback, $name, &$usedClient) {
                return $this->executeWithClientSwap($callback, $name, $usedClient);
            },
            onFail: function ($exception, $attempts) use ($name, $isReadOnly, &$usedClient, $onFailExtra) {
                $this->dispatchSafely(new RedisSentinelConnectionFailed($this, $exception, $name, $attempts));

                $onFailExtra?->__invoke();

                $this->refreshFailingNode($name, $usedClient);

                $this->log($name.' - retry', [
                    'method' => $name,
                    'reason' => $exception->getMessage(),
                    'attempts' => $attempts,
                    'connection' => $this->name,
                    'read_only' => $isReadOnly,
                ], 'error');
            },
            onReconnect: function ($attempts) use ($name) {
                $this->dispatchSafely(new RedisSentinelConnectionReconnected($this, $name, $attempts));

                $this->log($name.' - reconnected', [
                    'method' => $name,
                    'connection' => $this->name,
                    'attempts' => $attempts,
                ]);
            },
            onMaxFail: function ($exception, $attempts) use ($name) {
                $this->dispatchSafely(new RedisSentinelConnectionMaxRetryFailed($this, $exception, $name, $attempts));

                $this->log($name.' - max fail', [
                    'method' => $name,
                    'reason' => $exception->getMessage(),
                    'attempts' => $attempts,
                    'connection' => $this->name,
                ], 'error');
            }
        );

        // Mark stickiness for write operations
        if (! $isReadOnly) {
            $this->state()->wroteToMaster = true;
        }

        return $result;
    }

    /**
     * Resolve the client instance for the given command.
     *
     * This method implements the read/write splitting logic:
     * - Non-split connections always use the constructor client
     * - Write commands ALWAYS return the context's master client (guaranteed)
     * - Read commands return the context's replica IF:
     *   - Not in a transaction/pipeline
     *   - No write has been performed (sticky session)
     *   - Command is actually read-only
     * - Otherwise, return the context's master client
     *
     * @return \Redis The Redis client instance to use for this command
     */
    protected function resolveClientForCommand(string $method): \Redis
    {
        // Non-split mode: everything keeps using the constructor-provided client
        if ($this->readConnector === null) {
            return $this->initialMaster;
        }

        // CRITICAL: Write commands ALWAYS use master
        if (! $this->isReadOnlyCommand($method)) {
            return $this->contextMaster();
        }

        $state = $this->state();

        // Read command: check if we can use the context's replica; fall back to
        // the context's master if in a transaction/pipeline or already sticky
        return $state->transactionLevel === 0 && ! $state->wroteToMaster
            ? $this->getReadClient()
            : $this->contextMaster();
    }

    /**
     * phpredis 5.x selects ASYNC for any truthy argument; phpredis 6.x flipped the
     * meaning (true = SYNC, false = ASYNC) — verified on the wire with MONITOR.
     * Return the argument list that selects ASYNC on the installed extension,
     * or an empty list for a blocking flush.
     *
     * @return array<int, bool|string>
     */
    private function asyncFlushArguments(bool $async): array
    {
        if (! $async) {
            return [];
        }

        return version_compare((string) phpversion('redis'), '6.0', '>=')
            ? [false]
            : ['ASYNC'];
    }

    /**
     * Reset the sticky master flag.
     */
    public function resetStickiness(): void
    {
        $state = $this->state();
        $state->wroteToMaster = false;
        $state->transactionLevel = 0;
    }

    /**
     * Get the read-only client instance of the current execution unit.
     */
    public function getReadClient(): \Redis
    {
        $state = $this->state();

        if ($state->read) {
            return $state->read;
        }

        if ($this->readConnector) {
            return $state->read = call_user_func($this->readConnector);
        }

        return $this->initialMaster;
    }

    /**
     * Determine if the given command is a read-only command.
     */
    protected function isReadOnlyCommand(string $method): bool
    {
        return in_array(strtolower($method), $this->readOnlyCommands ?? self::READ_ONLY_COMMAND);
    }

    /**
     * phpredis >= 6 reports script-invocation server errors only through
     * Redis::getLastError(), returning false instead of throwing.
     */
    private function isScriptCommand(string $method): bool
    {
        return in_array(strtolower($method), ['eval', 'evalsha', 'fcall', 'fcall_ro'], true);
    }
}
