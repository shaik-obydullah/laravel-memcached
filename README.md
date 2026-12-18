# Laravel + Memcached Demo (Docker)

A small, runnable Laravel application that demonstrates how to use **Memcached**
as the cache store — with read-through caching, cache tags, stampede
protection, and automatic invalidation.

Everything runs in Docker, so you do **not** need PHP, Composer, Memcached, or a
database server installed on your host.

| Component | Version |
| --- | --- |
| Laravel | 13.42 |
| PHP | 8.3 |
| Memcached server | 1.6 |
| `memcached` PHP extension | 3.4 |
| Database | SQLite (seeded automatically) |
| Orchestration | Docker Compose |

---

## Quick start

```bash
docker compose up -d --build
```

The first boot builds the PHP image and then automatically:

1. installs Composer dependencies,
2. creates `.env` and generates `APP_KEY`,
3. creates the SQLite database,
4. runs migrations,
5. seeds 12 demo products,
6. starts Laravel on <http://localhost:8000>.

The first build takes a few minutes because the Memcached PHP extension is
compiled inside the image. Later starts are fast. If the app does not come up,
check `docker compose logs -f app`.

Check that it is running:

```bash
docker compose ps
curl http://localhost:8000/
```

Expected response:

```json
{
  "app": "Laravel Memcached Demo",
  "cache_store": "memcached",
  "endpoints": [
    "GET /products/featured",
    "GET /products/{id}"
  ]
}
```

### Try the endpoints

```bash
curl http://localhost:8000/products/featured
curl http://localhost:8000/products/1
```

Open <http://localhost:8000/products/featured> in a browser if you prefer — the
app returns JSON, so there is no frontend build step.

### Verify the cache driver

```bash
docker compose exec app php artisan cache:memcached-check
# Memcached is working via store [memcached].
```

You can also query Memcached directly. Port `11211` is published for local
debugging (this command requires `netcat` on the host):

```bash
printf 'stats\r\nquit\r\n' | nc 127.0.0.1 11211 \
  | grep -E 'curr_items|cmd_get|get_hits|get_misses|evictions'
```

```text
STAT curr_items 2
STAT cmd_get 24
STAT get_hits 23
STAT get_misses 1
STAT evictions 0
```

Request `/products/featured` a few times and watch `get_hits` increase.

---

## What the demo shows

| Concept | Where |
| --- | --- |
| Read-through caching with `Cache::remember` | `app/Services/ProductCatalog.php` |
| Cache tags and targeted invalidation | `ProductCatalog`, `ProductObserver` |
| Stampede protection with `Cache::lock` | `ProductCatalog::featured()` |
| Automatic invalidation on model changes | `app/Observers/ProductObserver.php` |
| Registering the observer | `app/Providers/AppServiceProvider.php` |
| JSON endpoints | `app/Http/Controllers/ProductController.php` |
| Smoke-test Artisan command | `app/Console/Commands/MemcachedSmokeTest.php` |
| Memcached store configuration | `config/cache.php`, `.env.example` |
| Docker stack | `docker-compose.yml`, `docker/php/` |

### Endpoints

| Method | URI | Description |
| --- | --- | --- |
| `GET` | `/` | App info and endpoint list |
| `GET` | `/products/featured` | Cached featured products |
| `GET` | `/products/{id}` | Cached single product |
| `GET` | `/up` | Laravel health check |

---

## How the caching works

### 1. Read-through cache with tags

`ProductCatalog` caches the featured list and individual products for 10
minutes. Every entry is written under the `products` tag:

```php
public function find(int $id): ?array
{
    return Cache::tags(['products'])->remember(
        "catalog:product:{$id}",
        600,
        fn (): ?array => Product::query()->find($id)?->toArray(),
    );
}
```

The first request hits SQLite. The next requests are served from Memcached.

### 2. Stampede protection

When a hot key expires, many requests could try to rebuild it at the same time.
The featured list uses an atomic Memcached lock so only one process rebuilds,
while the others wait briefly:

```php
$key = 'catalog:featured';

if (($cached = Cache::tags(['products'])->get($key)) !== null) {
    return $cached;
}

return Cache::lock('locks:catalog:featured', 10)->block(5, function () use ($key) {
    return Cache::tags(['products'])->remember(
        $key,
        600,
        fn (): array => Product::query()
            ->where('is_featured', true)
            ->orderByDesc('popularity')
            ->limit(24)
            ->get()
            ->toArray(),
    );
});
```

### 3. Automatic invalidation

A `Product` save or delete triggers `ProductObserver`, which removes the
affected entries:

```php
private function forget(Product $product): void
{
    Cache::tags(['products'])->forget("catalog:product:{$product->id}");
    Cache::tags(['products'])->forget('catalog:featured');
}
```

You can see it in action:

```bash
docker compose exec app php artisan tinker --execute='
$catalog = app(App\Services\ProductCatalog::class);
$catalog->find(1);
echo "cached before update: ".(Cache::tags(["products"])->has("catalog:product:1") ? "yes" : "no").PHP_EOL;
App\Models\Product::find(1)->update(["popularity" => 77]);
echo "cached after update:  ".(Cache::tags(["products"])->has("catalog:product:1") ? "yes" : "no").PHP_EOL;
App\Models\Product::find(1)->update(["popularity" => 98]);
'
```

```text
cached before update: yes
cached after update:  no
```

For bulk changes, flush the whole tag instead:

```php
Cache::tags(['products'])->flush();
```

> Tagged flushes on Memcached bump a namespace version. Old values remain in
> RAM until their TTL expires, but they become unreachable — so always give
> cached entries a sensible TTL.

### 4. Model observer registration

`AppServiceProvider::boot()` wires the observer:

```php
use App\Models\Product;
use App\Observers\ProductObserver;

public function boot(): void
{
    Product::observe(ProductObserver::class);
}
```

---

## Docker setup

### Services

| Service | Image | Purpose |
| --- | --- | --- |
| `app` | built from `docker/php/Dockerfile` | PHP 8.3 CLI + Laravel + `memcached` extension |
| `memcached` | `memcached:1.6` | Cache server on port `11211` |

The app reaches Memcached through Docker's internal DNS at
`memcached:11211`. Port `8000` (HTTP) and `11211` (Memcached) are published to
the host for convenience.

> Publishing `11211` is only for local debugging. Never expose a production
> Memcached port to the public internet.

### Why the custom image?

The official `php` image does not include the Memcached extension. The
Dockerfile installs `libmemcached-dev` and compiles the extension:

```dockerfile
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip libmemcached-dev libsasl2-dev libssl-dev \
        zlib1g-dev libsqlite3-dev libonig-dev $PHPIZE_DEPS \
    && docker-php-ext-install -j"$(nproc)" mbstring pdo_sqlite opcache \
    && yes '' | pecl install memcached \
    && docker-php-ext-enable memcached
```

### What the entrypoint does

`docker/php/entrypoint.sh` makes the repo work out of the box on first boot:

- creates `.env` from `.env.example` when missing,
- runs `composer install` when `vendor/` is missing,
- generates `APP_KEY` when missing,
- creates `database/database.sqlite`,
- runs migrations and the idempotent seeder,
- then starts `php artisan serve`.

This is a **development** convenience. In production, dependencies and
migrations should be part of your build/deploy pipeline.

### File ownership

The container runs as your host UID/GID (defaults to `1000:1000`) so files
created by Composer and Laravel are not owned by root. If you use a different
UID — or see permission errors on `storage/` — start it like this:

```bash
UID=$(id -u) GID=$(id -g) docker compose up -d --build
```

---

## Project layout

```text
.
├── app/
│   ├── Console/Commands/MemcachedSmokeTest.php
│   ├── Http/Controllers/ProductController.php
│   ├── Models/Product.php
│   ├── Observers/ProductObserver.php
│   ├── Providers/AppServiceProvider.php
│   └── Services/ProductCatalog.php
├── config/cache.php               # Memcached store + client options
├── database/
│   ├── factories/ProductFactory.php
│   ├── migrations/…_create_products_table.php
│   └── seeders/ProductSeeder.php
├── docker/php/
│   ├── Dockerfile
│   └── entrypoint.sh
├── docker-compose.yml
├── routes/web.php
└── .env.example
```

---

## Common commands

| Task | Command |
| --- | --- |
| Start (and build if needed) | `docker compose up -d --build` |
| Stop | `docker compose down` |
| App logs | `docker compose logs -f app` |
| Memcached logs | `docker compose logs -f memcached` |
| Artisan | `docker compose exec app php artisan …` |
| Composer | `docker compose exec app composer …` |
| Tests | `docker compose exec app php artisan test` |
| Cache smoke test | `docker compose exec app php artisan cache:memcached-check` |
| Clear all cache keys | `docker compose exec app php artisan cache:clear` |
| Rebuild database + seed | `docker compose exec app php artisan migrate:fresh --seed` |
| Open a shell | `docker compose exec app sh` |
| Rebuild image from scratch | `docker compose build --no-cache` |

### Resetting the demo

`migrate:fresh` truncates tables without firing model events, so also clear the
cache to avoid serving stale entries until their TTL expires:

```bash
docker compose exec app php artisan cache:clear
docker compose exec app php artisan migrate:fresh --seed
```

For a completely clean slate:

```bash
docker compose down
rm -f database/database.sqlite .env
docker compose up -d --build
```

`vendor/` and `composer.lock` are kept, so the restart is quick.

### Running tests

```bash
docker compose exec app php artisan test
```

The test suite uses the `array` cache store and in-memory SQLite (configured in
`phpunit.xml`), so tests do not require the Memcached container.

---

## Configuration

The relevant `.env` values:

```dotenv
CACHE_STORE=memcached
MEMCACHED_HOST=memcached
MEMCACHED_PORT=11211

DB_CONNECTION=sqlite
```

`docker-compose.yml` sets the same values explicitly, which override `.env`:

```yaml
environment:
  CACHE_STORE: memcached
  MEMCACHED_HOST: memcached
  MEMCACHED_PORT: "11211"
```

If you run Laravel outside Docker, change `MEMCACHED_HOST` to `127.0.0.1`.

The store is configured in `config/cache.php`:

```php
'memcached' => [
    'driver' => 'memcached',
    'persistent_id' => env('MEMCACHED_PERSISTENT_ID'),
    'sasl' => [
        env('MEMCACHED_USERNAME'),
        env('MEMCACHED_PASSWORD'),
    ],
    'options' => [
        Memcached::OPT_CONNECT_TIMEOUT => 2000,
        Memcached::OPT_TCP_NODELAY => true,
        Memcached::OPT_COMPRESSION => true,
        Memcached::OPT_DISTRIBUTION => Memcached::DISTRIBUTION_CONSISTENT,
    ],
    'servers' => [
        [
            'host' => env('MEMCACHED_HOST', '127.0.0.1'),
            'port' => env('MEMCACHED_PORT', 11211),
            'weight' => 100,
        ],
    ],
],
```

| Option | Why |
| --- | --- |
| `OPT_CONNECT_TIMEOUT` | Fail fast instead of hanging when the cache is down |
| `OPT_TCP_NODELAY` | Disable Nagle's algorithm for lower latency |
| `OPT_COMPRESSION` | Compress larger values (helps stay under the 1 MB item limit) |
| `OPT_DISTRIBUTION` | Consistent hashing when you add more Memcached nodes |

`OPT_BINARY_PROTOCOL` is commented out; enable it if your server requires SASL
or TLS. `MEMCACHED_USERNAME` / `MEMCACHED_PASSWORD` support SASL-protected
servers.

---

## Production notes

This repo is a **development demo**, not a production deployment. Before using
it for real:

- Replace `php artisan serve` with PHP-FPM + Nginx (or FrankenPHP), and do not
  bind-mount the source code.
- Install Composer dependencies during the image build, not at container start.
- Run migrations as a deploy step, and keep the seeder out of production.
- Use a real database instead of the demo SQLite file.
- Keep Memcached on a private network. Do not publish port `11211`.
- Memcached is volatile: a restart or eviction loses data. The app must work
  with a cold cache.
- Default limits: **1 MB per item** and **250-byte keys**. Cache IDs or smaller
  DTOs for large result sets, and keep keys short.
- Multiple Memcached nodes are sharded client-side with no replication — losing
  a node loses that slice of the cache.
- `php artisan cache:clear` flushes the whole instance. If sessions, rate
  limiters, or other apps share it, use a separate instance/prefix and prefer
  tag-based invalidation.
- Laravel has **no Memcached queue driver**. Use database, Redis, SQS, etc. for
  queues.
- Consider a `failover` cache store if the app must degrade gracefully when
  Memcached is unavailable:

  ```php
  'failover' => [
      'driver' => 'failover',
      'stores' => ['memcached', 'database'],
  ],
  ```

---

## Troubleshooting

| Symptom | Fix |
| --- | --- |
| `port is already allocated` | Something is using `8000` or `11211`; change the host side of the mapping in `docker-compose.yml` |
| `Connection refused` to Memcached | `docker compose ps`, then `docker compose logs memcached` |
| `Class "Memcached" not found` | Rebuild the image: `docker compose build --no-cache` |
| `Permission denied` in `storage/` | Start with `UID=$(id -u) GID=$(id -g) docker compose up -d --build` |
| Stale product data | `docker compose exec app php artisan cache:clear` |
| Changes to `.env` ignored | `docker compose exec app php artisan config:clear` |
| Need to inspect cache keys | `printf 'stats items\r\nquit\r\n' \| nc 127.0.0.1 11211` |
| Full reset | `docker compose down`, remove `database/database.sqlite` and `.env`, then `docker compose up -d --build` |

---

## License

This demo follows the [MIT license](https://opensource.org/licenses/MIT), the
same as Laravel.
