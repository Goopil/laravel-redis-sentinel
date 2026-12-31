## [1.14.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.13.0...1.14.0) (2026-12-30)


### Features

* Add PHP 8.6 support with Laravel 13 lanes ([#144](https://github.com/Goopil/laravel-redis-sentinel/issues/144)) ([39b8ecf](https://github.com/Goopil/laravel-redis-sentinel/commit/39b8ecf68d7412d7414215638879298dd809860b))
* add valkey test bench for wire compatibility ([#44](https://github.com/Goopil/laravel-redis-sentinel/issues/44)) ([12225d8](https://github.com/Goopil/laravel-redis-sentinel/commit/12225d87d20527dab70a9992815628266f6bc6e4))
* allow disabling redis connection override ([#23](https://github.com/Goopil/laravel-redis-sentinel/issues/23)) ([5a4788c](https://github.com/Goopil/laravel-redis-sentinel/commit/5a4788c442755e36f19fa2f5a078caf11b54ee29))
* apply audit fixes across connector, read splitting, probes and commands ([#148](https://github.com/Goopil/laravel-redis-sentinel/issues/148)) ([65b9376](https://github.com/Goopil/laravel-redis-sentinel/commit/65b93767ab4f2c9ccbcad8be3d9ee476bb352b72))
* **commands:** support TLS sentinels in sentinel:status --watch ([00ed73a](https://github.com/Goopil/laravel-redis-sentinel/commit/00ed73aa54dfe305e11d30ae92fc81e5fc67a1eb))
* **connector:** emit RedisSentinelResolutionBreakerOpen on suppressed resolutions ([86d2fe1](https://github.com/Goopil/laravel-redis-sentinel/commit/86d2fe182e4b5b8e4347fa754b1465d24353072f))
* **connector:** emit resolution-breaker event and harden phpredis replicas compat ([#154](https://github.com/Goopil/laravel-redis-sentinel/issues/154)) ([65fa545](https://github.com/Goopil/laravel-redis-sentinel/commit/65fa5450fc495ce8806d88b68e6002428ab2bde8))
* **connector:** pass through Laravel client options (ACL username, serializer, compression) to data clients ([132bcc0](https://github.com/Goopil/laravel-redis-sentinel/commit/132bcc0975a4bc79219d5d0e0f6c188b317789de))
* emit worker lifecycle events in Horizon probe commands ([#43](https://github.com/Goopil/laravel-redis-sentinel/issues/43)) ([bb48f21](https://github.com/Goopil/laravel-redis-sentinel/commit/bb48f21ca27c96d13276cd0dc4bde6bd22d72ffe))
* isolate connection state per execution context for coroutine safety ([#94](https://github.com/Goopil/laravel-redis-sentinel/issues/94)) ([3048f2c](https://github.com/Goopil/laravel-redis-sentinel/commit/3048f2c083f43b6b2a8fefc164aa0674ec98dd99))
* make read-only command list configurable ([367350a](https://github.com/Goopil/laravel-redis-sentinel/commit/367350a376d34f32449aec08d2a5e58201a22f8a))
* opt-in error_log notice when swallowed log failures drop telemetry ([#86](https://github.com/Goopil/laravel-redis-sentinel/issues/86)) ([ed9cc2e](https://github.com/Goopil/laravel-redis-sentinel/commit/ed9cc2e2983426bb9ecc7d66190f0842bdb028c1))
* php 8.5 support ([#9](https://github.com/Goopil/laravel-redis-sentinel/issues/9)) ([ad7f1c4](https://github.com/Goopil/laravel-redis-sentinel/commit/ad7f1c4f56d903082ba19912fe313bd36a7c2cd9))
* production-readiness remediation (single retry path, sentinel auth decoupling, node cache ttl, lazy boot) ([#35](https://github.com/Goopil/laravel-redis-sentinel/issues/35)) ([27211be](https://github.com/Goopil/laravel-redis-sentinel/commit/27211be1fccb615f05095f2bd1654f7c0d31ca50))
* sentinel:status command (fleet topology + --watch event feed) ([#113](https://github.com/Goopil/laravel-redis-sentinel/issues/113)) ([7de3d36](https://github.com/Goopil/laravel-redis-sentinel/commit/7de3d3657a96a2a34133192d85d0103055aaefb7))
* **splitting:** route geospatial, lpos, time and dbsize reads to replicas ([ab4b511](https://github.com/Goopil/laravel-redis-sentinel/commit/ab4b5119f94cb31a30fbbab7269a5dcc29af44db))
* surface the no-healthy-replica master fallback with a warning log and event ([#77](https://github.com/Goopil/laravel-redis-sentinel/issues/77)) ([2ac5a2b](https://github.com/Goopil/laravel-redis-sentinel/commit/2ac5a2b9b0d969cec9e93ba97d01d821b9c82604))
* TLS support for Sentinel and data connections ([#108](https://github.com/Goopil/laravel-redis-sentinel/issues/108)) ([f26c200](https://github.com/Goopil/laravel-redis-sentinel/commit/f26c2008ada586f17ecc3a6992464a46c6a798c6))


### Bug Fixes

* add cancellation mechanism to blocking subscribe calls ([b45ce26](https://github.com/Goopil/laravel-redis-sentinel/commit/b45ce26b44835c5d80f80f0e0128cebd2db525ea))
* add iterable value type for readOnlyCommands (phpstan) ([6b4e538](https://github.com/Goopil/laravel-redis-sentinel/commit/6b4e5383490f7792e5d3cc74ad5c70796595da4c))
* add missing read-only commands to allowlist ([367350a](https://github.com/Goopil/laravel-redis-sentinel/commit/367350a376d34f32449aec08d2a5e58201a22f8a))
* add missing single instance ([f94cfe3](https://github.com/Goopil/laravel-redis-sentinel/commit/f94cfe3356d65e352254004c3b56e5174053df2b))
* add TTL to liveness check key to prevent Redis key leak ([8cd6fb6](https://github.com/Goopil/laravel-redis-sentinel/commit/8cd6fb6d0e8931caea6820b0823401e677abafce))
* add TTL to NodeAddressCache to prevent stale entries ([f1f2096](https://github.com/Goopil/laravel-redis-sentinel/commit/f1f20964c39ac31df661f5efc0fbab5e344f5633))
* address code review findings (crash, mutations, events, config injection) ([5d9e775](https://github.com/Goopil/laravel-redis-sentinel/commit/5d9e775a2c97bb35143cafc380e9764b7677d941))
* avoid thread-unsafe client mutation in Octane coroutine context ([55e21fd](https://github.com/Goopil/laravel-redis-sentinel/commit/55e21fd5cf758c575529328c73a7d8c422a33a89))
* **ci:** improve e2e coverage & allow parallel testing on multiple redis, laravel & php versions ([c8353c4](https://github.com/Goopil/laravel-redis-sentinel/commit/c8353c479918cc568263e65ca94860297ab53c0f))
* **ci:** Use env context in Sonar scan guard ([4822ffb](https://github.com/Goopil/laravel-redis-sentinel/commit/4822ffba69efc79f297d041f3b3160c466ef5899))
* **ci:** use env context in Sonar scan guard ([#135](https://github.com/Goopil/laravel-redis-sentinel/issues/135)) ([4822ffb](https://github.com/Goopil/laravel-redis-sentinel/commit/4822ffba69efc79f297d041f3b3160c466ef5899))
* code quality reports ([fb8a8cf](https://github.com/Goopil/laravel-redis-sentinel/commit/fb8a8cfb54c9bb85cdc92e51ae9e0b98a75edaed))
* **connector:** prefer replicas() with slaves() fallback for phpredis compat ([9b69e02](https://github.com/Goopil/laravel-redis-sentinel/commit/9b69e02dbf5fcedc393fb076d93fb7aac56e829b))
* **connector:** prevent recursive breaker telemetry during Sentinel outages ([f080928](https://github.com/Goopil/laravel-redis-sentinel/commit/f08092803ae96ba7b8cfbdcfa316b7217d129f45))
* **connector:** scope breaker telemetry reentry flag to the execution context ([69a056e](https://github.com/Goopil/laravel-redis-sentinel/commit/69a056ed0b064ea2a8bcfa77ceb22e6bf4b68e86))
* **connector:** share breaker telemetry context across connector instances ([48d51c1](https://github.com/Goopil/laravel-redis-sentinel/commit/48d51c10d92740eec53af9d6ab37ed9b5e7c47e9))
* correct cluster detection check in RedisSentinelManager ([0a540f7](https://github.com/Goopil/laravel-redis-sentinel/commit/0a540f78e1522d47c51d686e18ab8bedc95d2986))
* correct flushall/flushdb ASYNC semantics and select the argument per installed phpredis major ([#83](https://github.com/Goopil/laravel-redis-sentinel/issues/83)) ([f416811](https://github.com/Goopil/laravel-redis-sentinel/commit/f416811e0d8784f62cfb9ece401825ccceca4139))
* correct off-by-one error in retry attempt counting ([bae594a](https://github.com/Goopil/laravel-redis-sentinel/commit/bae594a7c65fe9e1f3618982953aac073a4fae1f))
* create RedisStore before passing it to repository in session handler ([55c5cf3](https://github.com/Goopil/laravel-redis-sentinel/commit/55c5cf3b8cf16f1fe8981bb84f42b0574dcf2fd8))
* default node_cache.ttl to 15s so long-lived workers detect failovers ([#72](https://github.com/Goopil/laravel-redis-sentinel/issues/72)) ([4e4fd97](https://github.com/Goopil/laravel-redis-sentinel/commit/4e4fd97c43c720293b0a3bf5e847b9a509393c5c))
* default read_timeout to 60s to prevent indefinite hangs on half-open sockets ([#70](https://github.com/Goopil/laravel-redis-sentinel/issues/70)) ([bd225b2](https://github.com/Goopil/laravel-redis-sentinel/commit/bd225b272211b99d4b815f0988a5fb58cb8342f7))
* define $resetCallback before using it in bootOctane foreach loop ([86ed0fa](https://github.com/Goopil/laravel-redis-sentinel/commit/86ed0faddb3dbd8e41388645e6147ac5b3a803f2))
* exclude replicas with a disconnected master link from read routing ([#71](https://github.com/Goopil/laravel-redis-sentinel/issues/71)) ([a1fe7ac](https://github.com/Goopil/laravel-redis-sentinel/commit/a1fe7ac33454ba7bf22b642b58cbcd60cabea506))
* fail fast when all sentinels are unreachable (~30s stall per command) ([#74](https://github.com/Goopil/laravel-redis-sentinel/issues/74)) ([7f21a0a](https://github.com/Goopil/laravel-redis-sentinel/commit/7f21a0a5f9993156da4322d2c008602bbc0b6fa5))
* fall back to documented retry defaults on null or invalid config values ([#85](https://github.com/Goopil/laravel-redis-sentinel/issues/85)) ([2529e65](https://github.com/Goopil/laravel-redis-sentinel/commit/2529e65cc4df75ec6d8b98c1e29774ce9ebd1e4f))
* flush resolved redis instances on boot override ([1b84d46](https://github.com/Goopil/laravel-redis-sentinel/commit/1b84d46e87217b4f5aca7f9176c604965c65b31b))
* guard against unloaded phpredis extension in version detection ([3b34cc7](https://github.com/Goopil/laravel-redis-sentinel/commit/3b34cc780cda2c489de4e712e95bde95c54caa1a))
* handle associative array from phpredis 6.0+ in liveness probe ([99d3971](https://github.com/Goopil/laravel-redis-sentinel/commit/99d3971387656f12d2c61a1cedc9f22a90d2db45))
* handle multi-line pgrep output in preStop PID extraction ([268a3dd](https://github.com/Goopil/laravel-redis-sentinel/commit/268a3dd5319ff0f78f1ca49ec58378644496eb73))
* handle specific log channel & add new message to retry ([aab4a9b](https://github.com/Goopil/laravel-redis-sentinel/commit/aab4a9be4802b1b4e40d3a6ee6035045e80528dc))
* harden redis connection readWrite logic ([#25](https://github.com/Goopil/laravel-redis-sentinel/issues/25)) ([ad6a771](https://github.com/Goopil/laravel-redis-sentinel/commit/ad6a771ee9b203cd0422b92415ae37d76c6030ae))
* harden replicas random selection ([#22](https://github.com/Goopil/laravel-redis-sentinel/issues/22)) ([70abf74](https://github.com/Goopil/laravel-redis-sentinel/commit/70abf7466358566c68d380b91c9ff1d45c613c60))
* harden testing when Horizon is not installed ([#24](https://github.com/Goopil/laravel-redis-sentinel/issues/24)) ([eabbaed](https://github.com/Goopil/laravel-redis-sentinel/commit/eabbaed4be8c1d7682a50b327a9e487bb5ff082e))
* honor the global read_commands configuration ([#105](https://github.com/Goopil/laravel-redis-sentinel/issues/105)) ([30c7e45](https://github.com/Goopil/laravel-redis-sentinel/commit/30c7e4540775bd97f15cd0eefd7b6d8df6ad75e4))
* increase default sentinel connect timeout to 1.0s ([f7fc6e2](https://github.com/Goopil/laravel-redis-sentinel/commit/f7fc6e237939a158ab4a47fd2b37bc79746c2b3c))
* initialize connections array so fresh workers never hit null foreach ([#107](https://github.com/Goopil/laravel-redis-sentinel/issues/107)) ([0166173](https://github.com/Goopil/laravel-redis-sentinel/commit/0166173a189f93d38acc9045e0ac1790624b1a38))
* inject config instead of using global helper in connector ([eff89d1](https://github.com/Goopil/laravel-redis-sentinel/commit/eff89d144661a8564b18335dca307f597895766d))
* isolate Sentinel node timeouts from the data connection timeouts ([#88](https://github.com/Goopil/laravel-redis-sentinel/issues/88)) ([88e4e7e](https://github.com/Goopil/laravel-redis-sentinel/commit/88e4e7ef1c9b919e79bc73eae9c338968156d229))
* keep operational command families off the replicas ([#95](https://github.com/Goopil/laravel-redis-sentinel/issues/95)) ([d71eeaf](https://github.com/Goopil/laravel-redis-sentinel/commit/d71eeaf18947958ead887ab95566c1ce9d3b447a))
* keep the retry loop alive when the reconnect throws ([#98](https://github.com/Goopil/laravel-redis-sentinel/issues/98)) ([e372948](https://github.com/Goopil/laravel-redis-sentinel/commit/e37294896163e89d54df26442b8975835ebea876))
* key the Sentinel resolution breaker by cluster ([#97](https://github.com/Goopil/laravel-redis-sentinel/issues/97)) ([f24c630](https://github.com/Goopil/laravel-redis-sentinel/commit/f24c630c2178d71cc212ee969de8da9b1d89f630))
* listen to all Octane events for stickiness reset ([99352f2](https://github.com/Goopil/laravel-redis-sentinel/commit/99352f2587441f288ef64043324ba00117daa67b))
* make boolean retry config fall back to the default ([3052ac1](https://github.com/Goopil/laravel-redis-sentinel/commit/3052ac1b8f20a5c1d456e205711b8f4a0e4a472b))
* make event dispatch best-effort so observability cannot break retries ([#99](https://github.com/Goopil/laravel-redis-sentinel/issues/99)) ([2602efb](https://github.com/Goopil/laravel-redis-sentinel/commit/2602efb1007036dfba156c481e9fae67358de5a8))
* match Horizon master supervisor names by hostname basename with delimiter ([#80](https://github.com/Goopil/laravel-redis-sentinel/issues/80)) ([2f9fc25](https://github.com/Goopil/laravel-redis-sentinel/commit/2f9fc25764ca7d099b3cf5162bbd3a2d9f1a5791))
* missing ) ([4652f85](https://github.com/Goopil/laravel-redis-sentinel/commit/4652f8552278319fd63d447a4cb5abf11132b78a))
* missing password ([8b2e886](https://github.com/Goopil/laravel-redis-sentinel/commit/8b2e886ca1642ce22a412edad225077de9c0e788))
* namespace node address cache keys per Sentinel cluster endpoints ([#82](https://github.com/Goopil/laravel-redis-sentinel/issues/82)) ([ba42c5a](https://github.com/Goopil/laravel-redis-sentinel/commit/ba42c5af2e1f8a05395ccf622117649c1bff1654))
* neutralize Laravel 13 parent command() retry and reconnect side effects ([e3a1320](https://github.com/Goopil/laravel-redis-sentinel/commit/e3a1320a44df1fcd863ba2bbcdc1246c8703141a))
* neutralize parent command() retry and reconnect side effects ([#78](https://github.com/Goopil/laravel-redis-sentinel/issues/78)) ([e3a1320](https://github.com/Goopil/laravel-redis-sentinel/commit/e3a1320a44df1fcd863ba2bbcdc1246c8703141a))
* never replay non-transport exceptions thrown inside retried code ([#96](https://github.com/Goopil/laravel-redis-sentinel/issues/96)) ([b7561b8](https://github.com/Goopil/laravel-redis-sentinel/commit/b7561b8422691ae66961da4abe2e8001745745cf))
* partial npm audit fix ([c471389](https://github.com/Goopil/laravel-redis-sentinel/commit/c471389bb3dead25629dd1d2a110c9ca3a125c99))
* pass driver explicitly to connector to avoid singleton mutation ([9e09346](https://github.com/Goopil/laravel-redis-sentinel/commit/9e0934665bbb723c3fe6847317e8fa1e4f46fb33))
* pass normalized name to parent::resolve ([f8ee46d](https://github.com/Goopil/laravel-redis-sentinel/commit/f8ee46da327f7ae8255da221edcc68ae18597787))
* patch dependency vulnerabilities and add blocking security audit gate ([#31](https://github.com/Goopil/laravel-redis-sentinel/issues/31)) ([c144f9b](https://github.com/Goopil/laravel-redis-sentinel/commit/c144f9bd7d4e2f148df6d327979b239a829ebdfd))
* Potential fix for code scanning alert no. 2: Workflow does not contain permissions ([#6](https://github.com/Goopil/laravel-redis-sentinel/issues/6)) ([a4bb880](https://github.com/Goopil/laravel-redis-sentinel/commit/a4bb880e40ae1cda555721b2e6a5e789e1bb7874))
* prevent cache store corruption from shallow clone ([19beb1a](https://github.com/Goopil/laravel-redis-sentinel/commit/19beb1acfed4deb54add1bb0abeace1e6baa217f))
* prevent retry on all exceptions when retryMessages is empty ([e42e49b](https://github.com/Goopil/laravel-redis-sentinel/commit/e42e49bc00c701e8122bf9e1f63e99ee516ac36d))
* prevent retry on application exceptions in pipeline/transaction ([88bb524](https://github.com/Goopil/laravel-redis-sentinel/commit/88bb524c8a390b469341ced69fb22f2da6174e2b))
* **probes:** log Horizon liveness check failures at error level ([c4d228d](https://github.com/Goopil/laravel-redis-sentinel/commit/c4d228ded2561342abbd686ca91491995249d531))
* read horizon liveness service from the documented config schema ([#109](https://github.com/Goopil/laravel-redis-sentinel/issues/109)) ([c6e2d24](https://github.com/Goopil/laravel-redis-sentinel/commit/c6e2d24ae5ec4f8383c0a1ca1324905cd85cb489))
* reconcile retry-message contract and --watch error context after [#148](https://github.com/Goopil/laravel-redis-sentinel/issues/148) merge ([d838540](https://github.com/Goopil/laravel-redis-sentinel/commit/d83854049a7b1e8523c537449531dacf2579bec0))
* relax pgrep pattern matching in preStop command ([3cf760d](https://github.com/Goopil/laravel-redis-sentinel/commit/3cf760d3f2d421c853204d56655b5ca0c0fc91de))
* **release:** declare the simple release type (generic is invalid) ([ce07827](https://github.com/Goopil/laravel-redis-sentinel/commit/ce078278b9f3e1db8815ac7c7033be42a1aa6443))
* remove llm folders ([d6c0872](https://github.com/Goopil/laravel-redis-sentinel/commit/d6c08723b8a75cf96e27aa30b9c213e3bbc751f6))
* remove password on single instance ([8bf1df2](https://github.com/Goopil/laravel-redis-sentinel/commit/8bf1df2366a9e4fd721e449faace340751afd447))
* reset transaction level in resetStickiness to prevent master-only reads ([8c040e2](https://github.com/Goopil/laravel-redis-sentinel/commit/8c040e2ddeecfe1453561361890ed5f1df428614))
* resolve merge fallout with main (retry semantics, octane events, probe stubs) ([18c127f](https://github.com/Goopil/laravel-redis-sentinel/commit/18c127f3ff26dc12bd7a68f8a6902195717626db))
* restore imports and PHPStan annotations lost in the refactor ([6bf30c9](https://github.com/Goopil/laravel-redis-sentinel/commit/6bf30c90e047bdfb415e251031ac90f33e709397))
* return masterClient explicitly in getReadClient fallback ([7a0f8b0](https://github.com/Goopil/laravel-redis-sentinel/commit/7a0f8b08c518f16f503572ced9b088460962fbb3))
* return non-zero exit code on preStop failure ([0067018](https://github.com/Goopil/laravel-redis-sentinel/commit/006701873caa00e5d25e3e4b0ba73ab30a7bbe05))
* revive CI — phpstan 2.3 repairs, dependabot composer/actions, npm audit scoping ([#120](https://github.com/Goopil/laravel-redis-sentinel/issues/120)) ([77a01db](https://github.com/Goopil/laravel-redis-sentinel/commit/77a01dbacdcce308c751530c7111c374de329e03))
* roast follow-ups — stale replica filter, silent fcall errors, leak guard ([#115](https://github.com/Goopil/laravel-redis-sentinel/issues/115)) ([c6d97f5](https://github.com/Goopil/laravel-redis-sentinel/commit/c6d97f5e1e7909d4d8560ebf7088c7edf0c33729))
* run horizon-context manager tests only when Horizon is installed ([b8e31de](https://github.com/Goopil/laravel-redis-sentinel/commit/b8e31de0a9a8e41e85b5cc323e645f40d59de2c3))
* sentinel:status honors global database.redis.client in detection ([1673cb4](https://github.com/Goopil/laravel-redis-sentinel/commit/1673cb468deb3fcd4112e3d7a772f6dc95ef46b4))
* skip HorizonServiceBindingsTest when Horizon is not installed ([36cc521](https://github.com/Goopil/laravel-redis-sentinel/commit/36cc521239be4a6d05e8ca5048fca893ff4dfd60))
* sonarcloud code smells ([#30](https://github.com/Goopil/laravel-redis-sentinel/issues/30)) ([17bf23c](https://github.com/Goopil/laravel-redis-sentinel/commit/17bf23ca44bdc4289eeb9c06acb343e7268bb672))
* split NodeAddressCache cleanup methods for master & replicas ([#21](https://github.com/Goopil/laravel-redis-sentinel/issues/21)) ([498570f](https://github.com/Goopil/laravel-redis-sentinel/commit/498570f05d1a187666cfc9d6550f80a5abf83120))
* strict npm version & installation ([7fa3745](https://github.com/Goopil/laravel-redis-sentinel/commit/7fa37453eb105bcc2d1a1cdf0445b1528335ff34))
* surface phpredis 6 silent EVAL errors to the retry layer ([#114](https://github.com/Goopil/laravel-redis-sentinel/issues/114)) ([a399e83](https://github.com/Goopil/laravel-redis-sentinel/commit/a399e83b639bb3619d5a6630106dcaec394e532c))
* tighten default redis retry messages to specific transient failures ([#79](https://github.com/Goopil/laravel-redis-sentinel/issues/79)) ([ffb26e5](https://github.com/Goopil/laravel-redis-sentinel/commit/ffb26e5f2de5de02ad1ac7bf5fd9f14cdd735b68))
* typo in container name ([e71beb5](https://github.com/Goopil/laravel-redis-sentinel/commit/e71beb5457d96bcb965b68e37b7d77d4fa8ec0f6))
* unquote horizon:pre-stop start-command default and return 1 on kill failure ([#76](https://github.com/Goopil/laravel-redis-sentinel/issues/76)) ([244bd6a](https://github.com/Goopil/laravel-redis-sentinel/commit/244bd6adc09512322070b7645f6c99185589515e))
* use cryptographically safe random_int for replica selection ([4d6e812](https://github.com/Goopil/laravel-redis-sentinel/commit/4d6e8124732e2b8ae8af60bfc0739645abd84ecf))
* use proper fingerprint for cache key ([319de30](https://github.com/Goopil/laravel-redis-sentinel/commit/319de30f2542e21b1c8b35d271ec02f60230198d))
* use str_starts_with to avoid false hostname matches in preStop ([fcbbff7](https://github.com/Goopil/laravel-redis-sentinel/commit/fcbbff710783799b80eff2dd234a5b49e257779b))
* use str_starts_with to avoid false hostname matches in readiness ([a0c85d4](https://github.com/Goopil/laravel-redis-sentinel/commit/a0c85d4df5a3e620482bc5a0a47ccb2df9696f2e))
* validate horizon.use config when in horizon context ([655dce9](https://github.com/Goopil/laravel-redis-sentinel/commit/655dce92048bc6cbc2b0895ad534c507a7925b89))

## [1.15.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.14.0...1.15.0) (2026-12-31)


### Features

* expose Sentinel facade for Sentinel topology access ([f0775ed](https://github.com/Goopil/laravel-redis-sentinel/commit/f0775edcfb7d67131e9fad829cd73e4ba0ffd9f9))
* expose Sentinel facade for Sentinel topology access ([#159](https://github.com/Goopil/laravel-redis-sentinel/issues/159)) ([26fa386](https://github.com/Goopil/laravel-redis-sentinel/commit/26fa38632283d993844c06358457b6b7069954d4))


### Bug Fixes

* **proxy:** correct Sentinel service-aware method list ([aca4929](https://github.com/Goopil/laravel-redis-sentinel/commit/aca49295e3179957bee3d5bb63b0970dfebc34b3))
* **proxy:** patch Horizon alias name and honor explicit service args ([cdd1fbf](https://github.com/Goopil/laravel-redis-sentinel/commit/cdd1fbf64e2da6b5df8c47d3c92682bd45f19858))

## [1.13.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.12.1...1.13.0) (2026-12-30)


### Features

* **connector:** emit RedisSentinelResolutionBreakerOpen on suppressed resolutions ([86d2fe1](https://github.com/Goopil/laravel-redis-sentinel/commit/86d2fe182e4b5b8e4347fa754b1465d24353072f))
* **connector:** emit resolution-breaker event and harden phpredis replicas compat ([#154](https://github.com/Goopil/laravel-redis-sentinel/issues/154)) ([65fa545](https://github.com/Goopil/laravel-redis-sentinel/commit/65fa5450fc495ce8806d88b68e6002428ab2bde8))


### Bug Fixes

* **connector:** prefer replicas() with slaves() fallback for phpredis compat ([9b69e02](https://github.com/Goopil/laravel-redis-sentinel/commit/9b69e02dbf5fcedc393fb076d93fb7aac56e829b))
* **connector:** prevent recursive breaker telemetry during Sentinel outages ([f080928](https://github.com/Goopil/laravel-redis-sentinel/commit/f08092803ae96ba7b8cfbdcfa316b7217d129f45))
* **connector:** scope breaker telemetry reentry flag to the execution context ([69a056e](https://github.com/Goopil/laravel-redis-sentinel/commit/69a056ed0b064ea2a8bcfa77ceb22e6bf4b68e86))
* **connector:** share breaker telemetry context across connector instances ([48d51c1](https://github.com/Goopil/laravel-redis-sentinel/commit/48d51c10d92740eec53af9d6ab37ed9b5e7c47e9))
* **release:** declare the simple release type (generic is invalid) ([ce07827](https://github.com/Goopil/laravel-redis-sentinel/commit/ce078278b9f3e1db8815ac7c7033be42a1aa6443))

## [1.12.1](https://github.com/Goopil/laravel-redis-sentinel/compare/1.12.0...1.12.1) (2026-12-30)

### Bug Fixes

* make boolean retry config fall back to the default ([3052ac1](https://github.com/Goopil/laravel-redis-sentinel/commit/3052ac1b8f20a5c1d456e205711b8f4a0e4a472b))
* reconcile retry-message contract and --watch error context after [#148](https://github.com/Goopil/laravel-redis-sentinel/issues/148) merge ([d838540](https://github.com/Goopil/laravel-redis-sentinel/commit/d83854049a7b1e8523c537449531dacf2579bec0))
* restore imports and PHPStan annotations lost in the refactor ([6bf30c9](https://github.com/Goopil/laravel-redis-sentinel/commit/6bf30c90e047bdfb415e251031ac90f33e709397))

## [1.12.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.11.0...1.12.0) (2026-12-29)

### Bug Fixes

* **probes:** log Horizon liveness check failures at error level ([c4d228d](https://github.com/Goopil/laravel-redis-sentinel/commit/c4d228ded2561342abbd686ca91491995249d531))

### Features

* apply audit fixes across connector, read splitting, probes and commands ([#148](https://github.com/Goopil/laravel-redis-sentinel/issues/148)) ([65b9376](https://github.com/Goopil/laravel-redis-sentinel/commit/65b93767ab4f2c9ccbcad8be3d9ee476bb352b72))
* **commands:** support TLS sentinels in sentinel:status --watch ([00ed73a](https://github.com/Goopil/laravel-redis-sentinel/commit/00ed73aa54dfe305e11d30ae92fc81e5fc67a1eb))
* **connector:** pass through Laravel client options (ACL username, serializer, compression) to data clients ([132bcc0](https://github.com/Goopil/laravel-redis-sentinel/commit/132bcc0975a4bc79219d5d0e0f6c188b317789de))
* **splitting:** route geospatial, lpos, time and dbsize reads to replicas ([ab4b511](https://github.com/Goopil/laravel-redis-sentinel/commit/ab4b5119f94cb31a30fbbab7269a5dcc29af44db))

## [1.11.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.10.6...1.11.0) (2026-12-19)

### Features

* Add PHP 8.6 support with Laravel 13 lanes ([#144](https://github.com/Goopil/laravel-redis-sentinel/issues/144)) ([39b8ecf](https://github.com/Goopil/laravel-redis-sentinel/commit/39b8ecf68d7412d7414215638879298dd809860b))

## [1.10.6](https://github.com/Goopil/laravel-redis-sentinel/compare/1.10.5...1.10.6) (2026-12-12)


### Bug Fixes

* use proper fingerprint for cache key ([319de30](https://github.com/Goopil/laravel-redis-sentinel/commit/319de30f2542e21b1c8b35d271ec02f60230198d))

## [1.10.5](https://github.com/Goopil/laravel-redis-sentinel/compare/1.10.4...1.10.5) (2026-12-12)


### Bug Fixes

* **ci:** use env context in Sonar scan guard ([#135](https://github.com/Goopil/laravel-redis-sentinel/issues/135)) ([4822ffb](https://github.com/Goopil/laravel-redis-sentinel/commit/4822ffba69efc79f297d041f3b3160c466ef5899))

## [1.10.4](https://github.com/Goopil/laravel-redis-sentinel/compare/1.10.3...1.10.4) (2026-10-22)


### Bug Fixes

* revive CI — phpstan 2.3 repairs, dependabot composer/actions, npm audit scoping ([#120](https://github.com/Goopil/laravel-redis-sentinel/issues/120)) ([77a01db](https://github.com/Goopil/laravel-redis-sentinel/commit/77a01dbacdcce308c751530c7111c374de329e03))

## [1.10.3](https://github.com/Goopil/laravel-redis-sentinel/compare/1.10.2...1.10.3) (2026-09-12)


### Bug Fixes

* roast follow-ups — stale replica filter, silent fcall errors, leak guard ([#115](https://github.com/Goopil/laravel-redis-sentinel/issues/115)) ([c6d97f5](https://github.com/Goopil/laravel-redis-sentinel/commit/c6d97f5e1e7909d4d8560ebf7088c7edf0c33729))

## [1.10.2](https://github.com/Goopil/laravel-redis-sentinel/compare/1.10.1...1.10.2) (2026-09-11)


### Bug Fixes

* surface phpredis 6 silent EVAL errors to the retry layer ([#114](https://github.com/Goopil/laravel-redis-sentinel/issues/114)) ([a399e83](https://github.com/Goopil/laravel-redis-sentinel/commit/a399e83b639bb3619d5a6630106dcaec394e532c))

## [1.10.1](https://github.com/Goopil/laravel-redis-sentinel/compare/1.10.0...1.10.1) (2026-09-06)


### Bug Fixes

* sentinel:status honors global database.redis.client in detection ([1673cb4](https://github.com/Goopil/laravel-redis-sentinel/commit/1673cb468deb3fcd4112e3d7a772f6dc95ef46b4))

## [1.10.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.9.0...1.10.0) (2026-09-06)


### Features

* sentinel:status command (fleet topology + --watch event feed) ([#113](https://github.com/Goopil/laravel-redis-sentinel/issues/113)) ([7de3d36](https://github.com/Goopil/laravel-redis-sentinel/commit/7de3d3657a96a2a34133192d85d0103055aaefb7))

## [1.9.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.8.8...1.9.0) (2026-09-05)


### Features

* TLS support for Sentinel and data connections ([#108](https://github.com/Goopil/laravel-redis-sentinel/issues/108)) ([f26c200](https://github.com/Goopil/laravel-redis-sentinel/commit/f26c2008ada586f17ecc3a6992464a46c6a798c6))

## [1.8.8](https://github.com/Goopil/laravel-redis-sentinel/compare/1.8.7...1.8.8) (2026-09-05)


### Bug Fixes

* read horizon liveness service from the documented config schema ([#109](https://github.com/Goopil/laravel-redis-sentinel/issues/109)) ([c6e2d24](https://github.com/Goopil/laravel-redis-sentinel/commit/c6e2d24ae5ec4f8383c0a1ca1324905cd85cb489))

## [1.8.7](https://github.com/Goopil/laravel-redis-sentinel/compare/1.8.6...1.8.7) (2026-09-05)


### Bug Fixes

* initialize connections array so fresh workers never hit null foreach ([#107](https://github.com/Goopil/laravel-redis-sentinel/issues/107)) ([0166173](https://github.com/Goopil/laravel-redis-sentinel/commit/0166173a189f93d38acc9045e0ac1790624b1a38))

## [1.8.6](https://github.com/Goopil/laravel-redis-sentinel/compare/1.8.5...1.8.6) (2026-09-05)


### Bug Fixes

* honor the global read_commands configuration ([#105](https://github.com/Goopil/laravel-redis-sentinel/issues/105)) ([30c7e45](https://github.com/Goopil/laravel-redis-sentinel/commit/30c7e4540775bd97f15cd0eefd7b6d8df6ad75e4))

## [1.8.5](https://github.com/Goopil/laravel-redis-sentinel/compare/1.8.4...1.8.5) (2026-09-05)


### Bug Fixes

* make event dispatch best-effort so observability cannot break retries ([#99](https://github.com/Goopil/laravel-redis-sentinel/issues/99)) ([2602efb](https://github.com/Goopil/laravel-redis-sentinel/commit/2602efb1007036dfba156c481e9fae67358de5a8))

## [1.8.4](https://github.com/Goopil/laravel-redis-sentinel/compare/1.8.3...1.8.4) (2026-09-05)


### Bug Fixes

* keep the retry loop alive when the reconnect throws ([#98](https://github.com/Goopil/laravel-redis-sentinel/issues/98)) ([e372948](https://github.com/Goopil/laravel-redis-sentinel/commit/e37294896163e89d54df26442b8975835ebea876)), closes [#47](https://github.com/Goopil/laravel-redis-sentinel/issues/47)

## [1.8.3](https://github.com/Goopil/laravel-redis-sentinel/compare/1.8.2...1.8.3) (2026-09-04)


### Bug Fixes

* key the Sentinel resolution breaker by cluster ([#97](https://github.com/Goopil/laravel-redis-sentinel/issues/97)) ([f24c630](https://github.com/Goopil/laravel-redis-sentinel/commit/f24c630c2178d71cc212ee969de8da9b1d89f630))

## [1.8.2](https://github.com/Goopil/laravel-redis-sentinel/compare/1.8.1...1.8.2) (2026-09-04)


### Bug Fixes

* never replay non-transport exceptions thrown inside retried code ([#96](https://github.com/Goopil/laravel-redis-sentinel/issues/96)) ([b7561b8](https://github.com/Goopil/laravel-redis-sentinel/commit/b7561b8422691ae66961da4abe2e8001745745cf))

## [1.8.1](https://github.com/Goopil/laravel-redis-sentinel/compare/1.8.0...1.8.1) (2026-09-04)


### Bug Fixes

* keep operational command families off the replicas ([#95](https://github.com/Goopil/laravel-redis-sentinel/issues/95)) ([d71eeaf](https://github.com/Goopil/laravel-redis-sentinel/commit/d71eeaf18947958ead887ab95566c1ce9d3b447a))

## [1.8.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.7.1...1.8.0) (2026-09-04)


### Features

* isolate connection state per execution context for coroutine safety ([#94](https://github.com/Goopil/laravel-redis-sentinel/issues/94)) ([3048f2c](https://github.com/Goopil/laravel-redis-sentinel/commit/3048f2c083f43b6b2a8fefc164aa0674ec98dd99))

## [1.7.1](https://github.com/Goopil/laravel-redis-sentinel/compare/1.7.0...1.7.1) (2026-09-03)


### Bug Fixes

* isolate Sentinel node timeouts from the data connection timeouts ([#88](https://github.com/Goopil/laravel-redis-sentinel/issues/88)) ([88e4e7e](https://github.com/Goopil/laravel-redis-sentinel/commit/88e4e7ef1c9b919e79bc73eae9c338968156d229))

## [1.7.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.6.3...1.7.0) (2026-09-03)


### Bug Fixes

* fall back to documented retry defaults on null or invalid config values ([#85](https://github.com/Goopil/laravel-redis-sentinel/issues/85)) ([2529e65](https://github.com/Goopil/laravel-redis-sentinel/commit/2529e65cc4df75ec6d8b98c1e29774ce9ebd1e4f))


### Features

* opt-in error_log notice when swallowed log failures drop telemetry ([#86](https://github.com/Goopil/laravel-redis-sentinel/issues/86)) ([ed9cc2e](https://github.com/Goopil/laravel-redis-sentinel/commit/ed9cc2e2983426bb9ecc7d66190f0842bdb028c1))

## [1.6.3](https://github.com/Goopil/laravel-redis-sentinel/compare/1.6.2...1.6.3) (2026-09-02)


### Bug Fixes

* correct flushall/flushdb ASYNC semantics and select the argument per installed phpredis major ([#83](https://github.com/Goopil/laravel-redis-sentinel/issues/83)) ([f416811](https://github.com/Goopil/laravel-redis-sentinel/commit/f416811e0d8784f62cfb9ece401825ccceca4139))
* namespace node address cache keys per Sentinel cluster endpoints ([#82](https://github.com/Goopil/laravel-redis-sentinel/issues/82)) ([ba42c5a](https://github.com/Goopil/laravel-redis-sentinel/commit/ba42c5af2e1f8a05395ccf622117649c1bff1654))

## [1.6.2](https://github.com/Goopil/laravel-redis-sentinel/compare/1.6.1...1.6.2) (2026-09-02)


### Bug Fixes

* match Horizon master supervisor names by hostname basename with delimiter ([#80](https://github.com/Goopil/laravel-redis-sentinel/issues/80)) ([2f9fc25](https://github.com/Goopil/laravel-redis-sentinel/commit/2f9fc25764ca7d099b3cf5162bbd3a2d9f1a5791))
* tighten default redis retry messages to specific transient failures ([#79](https://github.com/Goopil/laravel-redis-sentinel/issues/79)) ([ffb26e5](https://github.com/Goopil/laravel-redis-sentinel/commit/ffb26e5f2de5de02ad1ac7bf5fd9f14cdd735b68))

## [1.6.1](https://github.com/Goopil/laravel-redis-sentinel/compare/1.6.0...1.6.1) (2026-09-02)


### Bug Fixes

* neutralize parent command() retry and reconnect side effects ([#78](https://github.com/Goopil/laravel-redis-sentinel/issues/78)) ([e3a1320](https://github.com/Goopil/laravel-redis-sentinel/commit/e3a1320a44df1fcd863ba2bbcdc1246c8703141a))

## [1.6.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.5.2...1.6.0) (2026-09-02)


### Features

* surface the no-healthy-replica master fallback with a warning log and event ([#77](https://github.com/Goopil/laravel-redis-sentinel/issues/77)) ([2ac5a2b](https://github.com/Goopil/laravel-redis-sentinel/commit/2ac5a2b9b0d969cec9e93ba97d01d821b9c82604))

## [1.5.2](https://github.com/Goopil/laravel-redis-sentinel/compare/1.5.1...1.5.2) (2026-09-02)


### Bug Fixes

* fail fast when all sentinels are unreachable (~30s stall per command) ([#74](https://github.com/Goopil/laravel-redis-sentinel/issues/74)) ([7f21a0a](https://github.com/Goopil/laravel-redis-sentinel/commit/7f21a0a5f9993156da4322d2c008602bbc0b6fa5))
* unquote horizon:pre-stop start-command default and return 1 on kill failure ([#76](https://github.com/Goopil/laravel-redis-sentinel/issues/76)) ([244bd6a](https://github.com/Goopil/laravel-redis-sentinel/commit/244bd6adc09512322070b7645f6c99185589515e))

## [1.5.1](https://github.com/Goopil/laravel-redis-sentinel/compare/1.5.0...1.5.1) (2026-09-02)


### Bug Fixes

* default node_cache.ttl to 15s so long-lived workers detect failovers ([#72](https://github.com/Goopil/laravel-redis-sentinel/issues/72)) ([4e4fd97](https://github.com/Goopil/laravel-redis-sentinel/commit/4e4fd97c43c720293b0a3bf5e847b9a509393c5c))
* default read_timeout to 60s to prevent indefinite hangs on half-open sockets ([#70](https://github.com/Goopil/laravel-redis-sentinel/issues/70)) ([bd225b2](https://github.com/Goopil/laravel-redis-sentinel/commit/bd225b272211b99d4b815f0988a5fb58cb8342f7))
* exclude replicas with a disconnected master link from read routing ([#71](https://github.com/Goopil/laravel-redis-sentinel/issues/71)) ([a1fe7ac](https://github.com/Goopil/laravel-redis-sentinel/commit/a1fe7ac33454ba7bf22b642b58cbcd60cabea506))

## [1.5.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.4.0...1.5.0) (2026-09-01)


### Bug Fixes

* add cancellation mechanism to blocking subscribe calls ([b45ce26](https://github.com/Goopil/laravel-redis-sentinel/commit/b45ce26b44835c5d80f80f0e0128cebd2db525ea))
* add iterable value type for readOnlyCommands (phpstan) ([6b4e538](https://github.com/Goopil/laravel-redis-sentinel/commit/6b4e5383490f7792e5d3cc74ad5c70796595da4c))
* add TTL to liveness check key to prevent Redis key leak ([8cd6fb6](https://github.com/Goopil/laravel-redis-sentinel/commit/8cd6fb6d0e8931caea6820b0823401e677abafce))
* add TTL to NodeAddressCache to prevent stale entries ([f1f2096](https://github.com/Goopil/laravel-redis-sentinel/commit/f1f20964c39ac31df661f5efc0fbab5e344f5633))
* address code review findings (crash, mutations, events, config injection) ([5d9e775](https://github.com/Goopil/laravel-redis-sentinel/commit/5d9e775a2c97bb35143cafc380e9764b7677d941))
* avoid thread-unsafe client mutation in Octane coroutine context ([55e21fd](https://github.com/Goopil/laravel-redis-sentinel/commit/55e21fd5cf758c575529328c73a7d8c422a33a89))
* correct cluster detection check in RedisSentinelManager ([0a540f7](https://github.com/Goopil/laravel-redis-sentinel/commit/0a540f78e1522d47c51d686e18ab8bedc95d2986))
* correct off-by-one error in retry attempt counting ([bae594a](https://github.com/Goopil/laravel-redis-sentinel/commit/bae594a7c65fe9e1f3618982953aac073a4fae1f))
* create RedisStore before passing it to repository in session handler ([55c5cf3](https://github.com/Goopil/laravel-redis-sentinel/commit/55c5cf3b8cf16f1fe8981bb84f42b0574dcf2fd8))
* define $resetCallback before using it in bootOctane foreach loop ([86ed0fa](https://github.com/Goopil/laravel-redis-sentinel/commit/86ed0faddb3dbd8e41388645e6147ac5b3a803f2))
* flush resolved redis instances on boot override ([1b84d46](https://github.com/Goopil/laravel-redis-sentinel/commit/1b84d46e87217b4f5aca7f9176c604965c65b31b))
* guard against unloaded phpredis extension in version detection ([3b34cc7](https://github.com/Goopil/laravel-redis-sentinel/commit/3b34cc780cda2c489de4e712e95bde95c54caa1a))
* handle associative array from phpredis 6.0+ in liveness probe ([99d3971](https://github.com/Goopil/laravel-redis-sentinel/commit/99d3971387656f12d2c61a1cedc9f22a90d2db45))
* handle multi-line pgrep output in preStop PID extraction ([268a3dd](https://github.com/Goopil/laravel-redis-sentinel/commit/268a3dd5319ff0f78f1ca49ec58378644496eb73))
* increase default sentinel connect timeout to 1.0s ([f7fc6e2](https://github.com/Goopil/laravel-redis-sentinel/commit/f7fc6e237939a158ab4a47fd2b37bc79746c2b3c))
* inject config instead of using global helper in connector ([eff89d1](https://github.com/Goopil/laravel-redis-sentinel/commit/eff89d144661a8564b18335dca307f597895766d))
* listen to all Octane events for stickiness reset ([99352f2](https://github.com/Goopil/laravel-redis-sentinel/commit/99352f2587441f288ef64043324ba00117daa67b))
* missing ) ([4652f85](https://github.com/Goopil/laravel-redis-sentinel/commit/4652f8552278319fd63d447a4cb5abf11132b78a))
* pass driver explicitly to connector to avoid singleton mutation ([9e09346](https://github.com/Goopil/laravel-redis-sentinel/commit/9e0934665bbb723c3fe6847317e8fa1e4f46fb33))
* pass normalized name to parent::resolve ([f8ee46d](https://github.com/Goopil/laravel-redis-sentinel/commit/f8ee46da327f7ae8255da221edcc68ae18597787))
* prevent cache store corruption from shallow clone ([19beb1a](https://github.com/Goopil/laravel-redis-sentinel/commit/19beb1acfed4deb54add1bb0abeace1e6baa217f))
* prevent retry on all exceptions when retryMessages is empty ([e42e49b](https://github.com/Goopil/laravel-redis-sentinel/commit/e42e49bc00c701e8122bf9e1f63e99ee516ac36d))
* prevent retry on application exceptions in pipeline/transaction ([88bb524](https://github.com/Goopil/laravel-redis-sentinel/commit/88bb524c8a390b469341ced69fb22f2da6174e2b))
* relax pgrep pattern matching in preStop command ([3cf760d](https://github.com/Goopil/laravel-redis-sentinel/commit/3cf760d3f2d421c853204d56655b5ca0c0fc91de))
* reset transaction level in resetStickiness to prevent master-only reads ([8c040e2](https://github.com/Goopil/laravel-redis-sentinel/commit/8c040e2ddeecfe1453561361890ed5f1df428614))
* resolve merge fallout with main (retry semantics, octane events, probe stubs) ([18c127f](https://github.com/Goopil/laravel-redis-sentinel/commit/18c127f3ff26dc12bd7a68f8a6902195717626db)), closes [#30](https://github.com/Goopil/laravel-redis-sentinel/issues/30)
* return masterClient explicitly in getReadClient fallback ([7a0f8b0](https://github.com/Goopil/laravel-redis-sentinel/commit/7a0f8b08c518f16f503572ced9b088460962fbb3))
* return non-zero exit code on preStop failure ([0067018](https://github.com/Goopil/laravel-redis-sentinel/commit/006701873caa00e5d25e3e4b0ba73ab30a7bbe05))
* run horizon-context manager tests only when Horizon is installed ([b8e31de](https://github.com/Goopil/laravel-redis-sentinel/commit/b8e31de0a9a8e41e85b5cc323e645f40d59de2c3))
* skip HorizonServiceBindingsTest when Horizon is not installed ([36cc521](https://github.com/Goopil/laravel-redis-sentinel/commit/36cc521239be4a6d05e8ca5048fca893ff4dfd60))
* use cryptographically safe random_int for replica selection ([4d6e812](https://github.com/Goopil/laravel-redis-sentinel/commit/4d6e8124732e2b8ae8af60bfc0739645abd84ecf))
* use str_starts_with to avoid false hostname matches in preStop ([fcbbff7](https://github.com/Goopil/laravel-redis-sentinel/commit/fcbbff710783799b80eff2dd234a5b49e257779b))
* use str_starts_with to avoid false hostname matches in readiness ([a0c85d4](https://github.com/Goopil/laravel-redis-sentinel/commit/a0c85d4df5a3e620482bc5a0a47ccb2df9696f2e))
* validate horizon.use config when in horizon context ([655dce9](https://github.com/Goopil/laravel-redis-sentinel/commit/655dce92048bc6cbc2b0895ad534c507a7925b89))


### Features

* make read-only command list configurable ([367350a](https://github.com/Goopil/laravel-redis-sentinel/commit/367350a376d34f32449aec08d2a5e58201a22f8a))

## [1.4.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.3.0...1.4.0) (2026-08-31)


### Features

* add valkey test bench for wire compatibility ([#44](https://github.com/Goopil/laravel-redis-sentinel/issues/44)) ([12225d8](https://github.com/Goopil/laravel-redis-sentinel/commit/12225d87d20527dab70a9992815628266f6bc6e4)), closes [#5](https://github.com/Goopil/laravel-redis-sentinel/issues/5) [#5](https://github.com/Goopil/laravel-redis-sentinel/issues/5) [#5](https://github.com/Goopil/laravel-redis-sentinel/issues/5) [#5](https://github.com/Goopil/laravel-redis-sentinel/issues/5) [#4](https://github.com/Goopil/laravel-redis-sentinel/issues/4)
* emit worker lifecycle events in Horizon probe commands ([#43](https://github.com/Goopil/laravel-redis-sentinel/issues/43)) ([bb48f21](https://github.com/Goopil/laravel-redis-sentinel/commit/bb48f21ca27c96d13276cd0dc4bde6bd22d72ffe)), closes [#4](https://github.com/Goopil/laravel-redis-sentinel/issues/4) [#4](https://github.com/Goopil/laravel-redis-sentinel/issues/4) [#4](https://github.com/Goopil/laravel-redis-sentinel/issues/4) [#4](https://github.com/Goopil/laravel-redis-sentinel/issues/4)

## [1.3.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.2.5...1.3.0) (2026-08-31)


### Features

* production-readiness remediation (single retry path, sentinel auth decoupling, node cache ttl, lazy boot) ([#35](https://github.com/Goopil/laravel-redis-sentinel/issues/35)) ([27211be](https://github.com/Goopil/laravel-redis-sentinel/commit/27211be1fccb615f05095f2bd1654f7c0d31ca50))

## [1.2.5](https://github.com/Goopil/laravel-redis-sentinel/compare/1.2.4...1.2.5) (2026-08-30)


### Bug Fixes

* patch dependency vulnerabilities and add blocking security audit gate ([#31](https://github.com/Goopil/laravel-redis-sentinel/issues/31)) ([c144f9b](https://github.com/Goopil/laravel-redis-sentinel/commit/c144f9bd7d4e2f148df6d327979b239a829ebdfd))

## [1.2.4](https://github.com/Goopil/laravel-redis-sentinel/compare/1.2.3...1.2.4) (2026-08-16)


### Bug Fixes

* remove llm folders ([d6c0872](https://github.com/Goopil/laravel-redis-sentinel/commit/d6c08723b8a75cf96e27aa30b9c213e3bbc751f6))
* sonarcloud code smells ([#30](https://github.com/Goopil/laravel-redis-sentinel/issues/30)) ([17bf23c](https://github.com/Goopil/laravel-redis-sentinel/commit/17bf23ca44bdc4289eeb9c06acb343e7268bb672))

## [1.2.3](https://github.com/Goopil/laravel-redis-sentinel/compare/1.2.2...1.2.3) (2026-05-22)


### Bug Fixes

* harden testing when Horizon is not installed ([#24](https://github.com/Goopil/laravel-redis-sentinel/issues/24)) ([eabbaed](https://github.com/Goopil/laravel-redis-sentinel/commit/eabbaed4be8c1d7682a50b327a9e487bb5ff082e))

## [1.2.2](https://github.com/Goopil/laravel-redis-sentinel/compare/1.2.1...1.2.2) (2026-05-21)


### Bug Fixes

* split NodeAddressCache cleanup methods for master & replicas ([#21](https://github.com/Goopil/laravel-redis-sentinel/issues/21)) ([498570f](https://github.com/Goopil/laravel-redis-sentinel/commit/498570f05d1a187666cfc9d6550f80a5abf83120))

## [1.2.1](https://github.com/Goopil/laravel-redis-sentinel/compare/1.2.0...1.2.1) (2026-05-21)


### Bug Fixes

* harden replicas random selection ([#22](https://github.com/Goopil/laravel-redis-sentinel/issues/22)) ([70abf74](https://github.com/Goopil/laravel-redis-sentinel/commit/70abf7466358566c68d380b91c9ff1d45c613c60))

## [1.2.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.1.0...1.2.0) (2026-05-21)


### Features

* allow disabling redis connection override ([#23](https://github.com/Goopil/laravel-redis-sentinel/issues/23)) ([5a4788c](https://github.com/Goopil/laravel-redis-sentinel/commit/5a4788c442755e36f19fa2f5a078caf11b54ee29))

## [1.1.0](https://github.com/Goopil/laravel-redis-sentinel/compare/1.0.1...1.1.0) (2026-02-21)


### Features

* php 8.5 support ([#9](https://github.com/Goopil/laravel-redis-sentinel/issues/9)) ([ad7f1c4](https://github.com/Goopil/laravel-redis-sentinel/commit/ad7f1c4f56d903082ba19912fe313bd36a7c2cd9))

## [1.0.1](https://github.com/Goopil/laravel-redis-sentinel/compare/v1.0.0...1.0.1) (2026-02-20)


### Bug Fixes

* partial npm audit fix ([c471389](https://github.com/Goopil/laravel-redis-sentinel/commit/c471389bb3dead25629dd1d2a110c9ca3a125c99))

## 1.0.0 (2026-01-12)


### Bug Fixes

* add missing single instance ([f94cfe3](https://github.com/Goopil/laravel-redis-sentinel/commit/f94cfe3356d65e352254004c3b56e5174053df2b))
* **ci:** improve e2e coverage & allow parallel testing on multiple redis, laravel & php versions ([c8353c4](https://github.com/Goopil/laravel-redis-sentinel/commit/c8353c479918cc568263e65ca94860297ab53c0f))
* code quality reports ([fb8a8cf](https://github.com/Goopil/laravel-redis-sentinel/commit/fb8a8cfb54c9bb85cdc92e51ae9e0b98a75edaed))
* handle specific log channel & add new message to retry ([aab4a9b](https://github.com/Goopil/laravel-redis-sentinel/commit/aab4a9be4802b1b4e40d3a6ee6035045e80528dc))
* missing password ([8b2e886](https://github.com/Goopil/laravel-redis-sentinel/commit/8b2e886ca1642ce22a412edad225077de9c0e788))
* Potential fix for code scanning alert no. 2: Workflow does not contain permissions ([#6](https://github.com/Goopil/laravel-redis-sentinel/issues/6)) ([a4bb880](https://github.com/Goopil/laravel-redis-sentinel/commit/a4bb880e40ae1cda555721b2e6a5e789e1bb7874))
* remove password on single instance ([8bf1df2](https://github.com/Goopil/laravel-redis-sentinel/commit/8bf1df2366a9e4fd721e449faace340751afd447))
* strict npm version & installation ([7fa3745](https://github.com/Goopil/laravel-redis-sentinel/commit/7fa37453eb105bcc2d1a1cdf0445b1528335ff34))
* typo in container name ([e71beb5](https://github.com/Goopil/laravel-redis-sentinel/commit/e71beb5457d96bcb965b68e37b7d77d4fa8ec0f6))
