<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;

class ProductCatalog
{
    private const TTL_SECONDS = 600;

    /**
     * Featured products, cached for 10 minutes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function featured(): array
    {
        $key = 'catalog:featured';

        // Fast path: already cached.
        if (($cached = Cache::tags(['products'])->get($key)) !== null) {
            return $cached;
        }

        // Only one process rebuilds the list; the rest wait up to 5 seconds.
        return Cache::lock('locks:catalog:featured', 10)->block(5, function () use ($key) {
            return Cache::tags(['products'])->remember(
                $key,
                self::TTL_SECONDS,
                fn (): array => Product::query()
                    ->where('is_featured', true)
                    ->orderByDesc('popularity')
                    ->limit(24)
                    ->get()
                    ->toArray(),
            );
        });
    }

    /**
     * A single product, cached for 10 minutes.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        return Cache::tags(['products'])->remember(
            "catalog:product:{$id}",
            self::TTL_SECONDS,
            fn (): ?array => Product::query()->find($id)?->toArray(),
        );
    }

    /**
     * Invalidate every cached catalogue entry.
     */
    public function flush(): void
    {
        Cache::tags(['products'])->flush();
    }
}
