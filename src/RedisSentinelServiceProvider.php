<?php

namespace Goopil\LaravelRedisSentinel;

use Goopil\LaravelRedisSentinel\Commands\HorizonWorkerLiveness;
use Goopil\LaravelRedisSentinel\Commands\HorizonWorkerPreStop;
use Goopil\LaravelRedisSentinel\Commands\HorizonWorkerReadiness;
use Goopil\LaravelRedisSentinel\Commands\SentinelStatus;
use Goopil\LaravelRedisSentinel\Connections\RedisSentinelConnection;
use Goopil\LaravelRedisSentinel\Connectors\NodeAddressCache;
use Goopil\LaravelRedisSentinel\Connectors\RedisSentinelConnector;
use Goopil\LaravelRedisSentinel\Exceptions\ConfigurationException;
use Goopil\LaravelRedisSentinel\Horizon\HorizonServiceBindings;
use Illuminate\Broadcasting\Broadcasters\RedisBroadcaster;
use Illuminate\Cache\CacheManager;
use Illuminate\Cache\RedisStore;
use Illuminate\Container\Container;
use Illuminate\Contracts\Broadcasting\Factory as BroadcastFactory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Queue\Connectors\RedisConnector;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Session\CacheBasedSessionHandler;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;

class RedisSentinelServiceProvider extends ServiceProvider
{
    private const HORIZON_REDIS_CONNECTOR = 'Laravel\\Horizon\\Connectors\\RedisConnector';

    protected string $name = 'phpredis-sentinel';

    public function register(): void
    {
        $this->registerAssets();
        $this->registerCustomManager();
        $this->registerHorizonBindings();
    }

    public function boot(): void
    {
        $this->bootAssets();
        $this->bootConnector();
        $this->bootOverrides();
        $this->bootBroadcaster();
        $this->bootCacheStore();
        $this->bootSessionHandler();
        $this->bootQueue();
        $this->bootQueueEvents();
        $this->bootCommands();
        // Ops-facing, available regardless of Horizon's presence.
        $this->commands([SentinelStatus::class]);
        $this->bootOctane();
    }

    protected function bootOctane(): void
    {
        if (! $this->app->bound('octane') || ! $this->app->bound('events')) {
            return;
        }

        $resetCallback = fn () => $this->resetAllStickiness();

        foreach (['RequestReceived', 'TickReceived', 'TaskReceived', 'OperationTerminated'] as $event) {
            $this->app->make(Dispatcher::class)->listen("Laravel\\Octane\\Events\\{$event}", $resetCallback);
        }
    }

    private function resetAllStickiness(): void
    {
        // The facade resolves the CURRENT worker's app under Octane (the app is
        // cloned per worker), not the provider's original instance.
        $app = Facade::getFacadeApplication() ?? Container::getInstance();

        if (! $app instanceof Application || ! $app->bound(RedisSentinelManager::class)) {
            return;
        }

        foreach ($app->make(RedisSentinelManager::class)->connections() as $connection) {
            if ($connection instanceof RedisSentinelConnection) {
                $connection->resetStickiness();
            }
        }
    }

    public function isHorizonContext(): bool
    {
        return
            class_exists(self::HORIZON_REDIS_CONNECTOR) &&
            $this->app->make(Repository::class)->get('horizon.driver') === $this->name;
    }

    protected function registerAssets(): void
    {
        $this->mergeConfigFrom(
            __DIR__."/../config/{$this->name}.php",
            $this->name
        );
    }

    protected function registerCustomManager(): void
    {
        $this->app->alias(RedisSentinelManager::class, $this->name);

        $this->app->singleton(
            RedisSentinelManager::class,
            fn ($app) => new RedisSentinelManager(
                $app,
                $app['config']->get('database.redis.client', 'phpredis'),
                $app['config']->get('database.redis', [])
            )
        );

        $this->app->singleton(NodeAddressCache::class, fn ($app) => new NodeAddressCache(
            NodeAddressCache::ttlFromConfig($app['config']->get('phpredis-sentinel.node_cache.ttl'))
        ));
        $this->app->bind('redis.sentinel', RedisSentinelConnector::class);
    }

    protected function bootAssets(): void
    {
        $this->publishes([
            __DIR__."/../config/{$this->name}.php" => $this->app->configPath("{$this->name}.php"),
        ], 'config');
    }

    protected function bootOverrides(): void
    {
        if (! $this->app->make(Repository::class)->get("{$this->name}.override_laravel_redis", true)) {
            return;
        }

        // The deferred-services contract only exists on the concrete foundation
        // Application; the contracts interface lags behind.
        /** @phpstan-ignore method.notFound (deferred-services API lives on the concrete Application, not the contract) */
        $deferredServices = $this->app->getDeferredServices();

        unset(
            $deferredServices['redis'],
            $deferredServices['redis.connection']
        );

        /** @phpstan-ignore method.notFound (see above) */
        $this->app->setDeferredServices($deferredServices);

        $this->app->singleton(
            'redis',
            fn () => $this->app->make($this->name)
        );

        $this->app->bind(
            'redis.connection',
            fn () => $this->app->make($this->name)->connection()
        );
    }

    protected function bootConnector(): void
    {
        $app = $this->app;
        $name = $this->name;

        $this->app->make(RedisSentinelManager::class)->extend(
            $name,
            fn () => $app->make('redis.sentinel')
        );
    }

    protected function bootBroadcaster(): void
    {
        $sentinelName = $this->name;

        $this->callAfterResolving(BroadcastFactory::class, function ($factory, $app) use ($sentinelName) {
            $factory->extend(
                $sentinelName,
                fn ($app, $conf) => new RedisBroadcaster(
                    $app->make($sentinelName),
                    Arr::get($conf, 'connection', 'default')
                )
            );
        });
    }

    protected function bootCacheStore(): void
    {
        $this->callAfterResolving('cache', function ($cache, $app) {
            $cache->extend(
                $this->name,
                fn ($app, $conf) => $app->make('cache')->repository(
                    new RedisStore(
                        $app->make(RedisSentinelManager::class),
                        $app->make('config')->get('cache.prefix'),
                        Arr::get($conf, 'connection', 'default'))
                )
            );
        });
    }

    protected function bootSessionHandler(): void
    {
        $this->callAfterResolving('session', function ($session, Application $app) {
            $name = $this->name;
            $config = $app->make('config');

            $session->extend($name, function () use ($app, $name, $config) {
                $cacheDriver = clone $app->make(CacheManager::class)->driver($name);
                $store = $cacheDriver->getStore();

                if (! $store instanceof RedisStore) {
                    throw new ConfigurationException(sprintf('[%s] session store must be a Redis store.', $name));
                }

                $store->setConnection($config->get('session.connection'));

                return new CacheBasedSessionHandler(
                    $cacheDriver,
                    $config->get('session.lifetime')
                );
            });
        });
    }

    protected function registerHorizonBindings(): void
    {
        if (! $this->isHorizonContext()) {
            return;
        }

        collect(new HorizonServiceBindings)
            ->map(fn ($serviceClass) => $this->app->when($serviceClass)
                ->needs(RedisFactory::class)
                ->give(fn () => $this->app->make($this->name))
            );
    }

    protected function bootQueue(): void
    {
        $app = $this->app;
        $name = $this->name;

        $connector = $this->isHorizonContext()
            ? self::HORIZON_REDIS_CONNECTOR
            : RedisConnector::class;

        $this->callAfterResolving('queue', function ($queue) use ($app, $name, $connector) {
            $queue->extend($name, fn () => new $connector($app->make($name)));
        });
    }

    protected function bootQueueEvents(): void
    {
        if (! $this->app->bound('events')) {
            return;
        }

        $this->app->make(Dispatcher::class)->listen(JobProcessing::class, function () {
            if (! $this->app->resolved(RedisSentinelManager::class)) {
                return;
            }

            $this->resetAllStickiness();
        });
    }

    protected function bootCommands(): void
    {
        if (! class_exists(self::HORIZON_REDIS_CONNECTOR)) {
            return;
        }

        $this->commands([
            HorizonWorkerLiveness::class,
            HorizonWorkerReadiness::class,
            HorizonWorkerPreStop::class,
        ]);
    }
}
