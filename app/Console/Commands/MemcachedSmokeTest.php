<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class MemcachedSmokeTest extends Command
{
    protected $signature = 'cache:memcached-check {--store=memcached}';

    protected $description = 'Verify that the Memcached cache store can write and read';

    public function handle(): int
    {
        $store = (string) $this->option('store');
        $cache = Cache::store($store);

        $key = 'memcached:smoke:'.now()->getTimestamp();
        $value = ['ok' => true, 'at' => now()->toIso8601String()];

        if (! $cache->put($key, $value, 60)) {
            $this->error("Could not write to cache store [{$store}].");

            return self::FAILURE;
        }

        $read = $cache->get($key);
        $cache->forget($key);

        if ($read !== $value) {
            $this->error('Read back a different value. Check CACHE_STORE, MEMCACHED_HOST and the extension.');

            return self::FAILURE;
        }

        $this->info("Memcached is working via store [{$store}].");

        return self::SUCCESS;
    }
}
