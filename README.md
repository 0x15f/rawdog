# rawdog for PHP

Native Laravel raw expressions without facade dispatch or database connection resolution.

```php
use function Rawdog\rawdog;

$query->select(rawdog('count(*) AS total'));
```

`rawdog()` returns Laravel's own `Illuminate\Database\Query\Expression`. It constructs a fresh object directly, with no service provider, application boot, connection lookup, or expression cache.

## Installation

```sh
composer require 0x15f/rawdog
```

Requires PHP 8.3+ and Illuminate Database 12 or 13. Laravel 13 requires PHP 8.4+. Composer loads the namespaced function automatically.

To develop against a local checkout, add it as a Composer path repository:

```sh
composer config repositories.rawdog path /absolute/path/to/php-rawdog
composer require '0x15f/rawdog:@dev'
```

## Usage

Replace `DB::raw(...)` with `rawdog(...)` and import the function:

```php
use function Rawdog\rawdog;

$query
    ->select(['vendor', rawdog('SUM(price) AS total')])
    ->where(rawdog('lower(title)'), '=', $title)
    ->groupBy('vendor')
    ->orderBy(rawdog('SUM(price)'), 'desc');
```

The expression works in the same query-builder positions as a native raw expression, including select, join, where, order, insert/update values, and schema defaults. Existing builder bindings retain their order. It preserves the supplied SQL text and accepts the documented `DB::raw` inputs: trusted SQL strings, integers, and floats.

Custom connection subclasses that override `raw()` are bypassed. Any side effects from resolving the default connection are also bypassed. The package does not add `DB::rawdog()` to the original Laravel facade.

## SQL safety

The SQL text is inserted verbatim, with the same injection risks as `DB::raw()`. Use trusted SQL and bind user values through the builder:

```php
$query->where(rawdog('lower(title)'), '=', $title);
$query->selectRaw('price * ? AS total', [$rate]);
```

`rawdog('price * ?', [$rate])` throws `InvalidArgumentException`: Laravel expressions do not carry bindings. A placeholder inside the SQL string needs bindings supplied separately through the appropriate builder method. Identifiers cannot be bound as values; allowlist user-selectable columns and use the builder's identifier handling.

The function includes a generic `literal-string|int|float` annotation for static analysis. PHP does not enforce literal strings at runtime. Extend your existing raw-SQL analysis rules to cover `Rawdog\rawdog()` when adopting the package.

## Performance

The function removes the facade → database manager → connection dispatch path. It still allocates a native expression for every call; it never caches SQL text or expression objects. Direct `new Expression(...)` remains the baseline.

Measured locally on PHP 8.4.7 with Illuminate 13.46.0, using the SQL string `count(*) AS total` for the first two columns:

| Mode                       | `new Expression(...)` | `rawdog(...)` | `DB::raw(...)` (varying integer) |
| -------------------------- | --------------------: | ------------: | -------------------------------: |
| OPcache off, JIT off       |               53.9 ns |      104.3 ns |                       2,181.7 ns |
| OPcache on, JIT off        |               52.1 ns |      104.5 ns |                       1,896.5 ns |
| OPcache on, tracing JIT on |               33.4 ns |       47.7 ns |                         891.6 ns |

These are host-specific warm-call medians. In this run the JIT-enabled function's SQL-string rounds ranged from 46.7 to 48.5 ns. The function also measures varying integers; its medians were 107.0 ns, 105.2 ns, and 47.2 ns in the same three modes. The binding-argument rejection check is included in every function measurement.

Run the included benchmark to measure your environment:

```sh
composer benchmark
php -d opcache.enable_cli=1 -d opcache.file_update_protection=0 -d opcache.jit=disable benchmarks/run.php
php -d opcache.enable_cli=1 -d opcache.file_update_protection=0 -d opcache.jit=tracing -d opcache.jit_buffer_size=64M benchmarks/run.php
```

The benchmark compares direct construction, the imported function, and `DB::raw()` with a warm database manager. Each operation runs directly in its loop, using varying numeric inputs; direct construction and the function also have fixed-SQL-string cases. No per-operation benchmark callback is included. It reports medians and ranges across nine rounds and includes loop/assignment overhead. It opens no database socket and executes no SQL. OPcache and JIT are reported separately. Nanosecond results depend on PHP, hardware, configuration and host load; there is no universal sub-100 ns guarantee or implied SQL execution speedup.

## Development

```sh
composer install
composer validate --strict
composer lint
composer test
```

Tests cover Composer function loading without a Laravel application, native expression/value parity, fresh objects, SQL and binding ordering, nested subqueries, write compilation, schema defaults, unsupported binding arguments, the SQL safety boundary, and operation with invalid default connection configuration. No live database is required.

CI is configured for Illuminate 12 on PHP 8.3–8.5 and Illuminate 13 on PHP 8.4–8.5, including an OPcache-enabled test run.

Locally verified on PHP 8.4.7 with Illuminate 13.46.0: all 9 tests passed with JIT disabled and enabled, Composer validation passed, and PHP syntax checks passed. The other configured CI versions have not been executed by this checkout.

Install Node.js 24+ and run `npm ci` to enable Conventional Commit checks and staged formatting. See [CONTRIBUTING.md](CONTRIBUTING.md) for development and release instructions.

## Publishing

Source is hosted at [0x15f/php-rawdog](https://github.com/0x15f/php-rawdog) and the Composer package is [0x15f/rawdog](https://packagist.org/packages/0x15f/rawdog). Tag semantic releases such as `v0.1.0`; Composer derives versions from Git tags.

Conventional commits drive release-please release PRs with automatic changelog and version updates. The release workflow runs CI before publishing a tagged source archive and checksums. Both release-please tags and manually pushed stable version tags use that pipeline.
