<?php

namespace Goopil\LaravelRedisSentinel\Facades;

use Goopil\LaravelRedisSentinel\RedisSentinelManager;
use Goopil\LaravelRedisSentinel\SentinelProxy;
use Illuminate\Support\Facades\Facade;

/**
 * Sentinel access for configured Sentinel connections.
 *
 * @method static SentinelProxy sentinel(string|null $name = null)
 *
 * @see RedisSentinelManager::sentinel()
 *
 * Known alias collision: Cartalyst Sentinel registers the same `Sentinel`
 * alias — fully-qualify this facade or re-alias it in config/app.php.
 */
class Sentinel extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return RedisSentinelManager::class;
    }

    // Real static method shadowing __callStatic: the accessor is the manager,
    // whose inherited connection() returns a Redis connection, not a proxy.
    public static function connection(?string $name = null): SentinelProxy
    {
        /** @var RedisSentinelManager $manager */
        $manager = static::getFacadeRoot();

        return $manager->sentinel($name);
    }
}
