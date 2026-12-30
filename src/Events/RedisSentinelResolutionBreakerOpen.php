<?php

namespace Goopil\LaravelRedisSentinel\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Throwable;

class RedisSentinelResolutionBreakerOpen
{
    use Dispatchable;

    public function __construct(
        public readonly string $service,
        public readonly Throwable $exception,
        public readonly string $context,
    ) {}
}
