<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;

use function Rawdog\rawdog;

$app = new Container;
$app->instance('config', new Repository(['database' => [
    'default' => 'benchmark',
    'connections' => ['benchmark' => ['driver' => 'pgsql', 'database' => 'benchmark']],
]]));
$manager = new DatabaseManager($app, new ConnectionFactory($app));
$app->instance('db', $manager);
Facade::setFacadeApplication($app);
DB::raw('1'); // Warm manager resolution; PDO remains lazy.

// No per-operation callable dispatch. Each runner times direct calls in a loop.
// Vary inputs, retain the latest object, and include equal assignment overhead.
$runners = [
    'loop baseline' => static function (int $n): int {
        for ($i = 0; $i < $n; $i++) {
            $value = $i;
        }
        return $value;
    },
    'new Expression' => static function (int $n): Expression {
        for ($i = 0; $i < $n; $i++) {
            $value = new Expression($i);
        }
        return $value;
    },
    'rawdog()' => static function (int $n): Expression {
        for ($i = 0; $i < $n; $i++) {
            $value = rawdog($i);
        }
        return $value;
    },
    'new Expression SQL' => static function (int $n): Expression {
        for ($i = 0; $i < $n; $i++) {
            $value = new Expression('count(*) AS total');
        }
        return $value;
    },
    'rawdog() SQL' => static function (int $n): Expression {
        for ($i = 0; $i < $n; $i++) {
            $value = rawdog('count(*) AS total');
        }
        return $value;
    },
    'DB::raw()' => static function (int $n): Expression {
        for ($i = 0; $i < $n; $i++) {
            $value = DB::raw($i);
        }
        return $value;
    },
];
$iterations = 200000;
$rounds = 9;
$samples = [];
foreach ($runners as $run) {
    $run(10000);
}
for ($round = 0; $round < $rounds; $round++) {
    // Rotate order to distribute position-related temperature/load effects.
    $names = array_keys($runners);
    $offset = $round % count($names);
    $names = array_merge(array_slice($names, $offset), array_slice($names, 0, $offset));
    foreach ($names as $name) {
        $start = hrtime(true);
        $result = $runners[$name]($iterations);
        $samples[$name][] = (hrtime(true) - $start) / $iterations;
        unset($result);
    }
}
$status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
printf("PHP %s; OPcache %s; JIT %s; %d calls/round; %d rounds\n", PHP_VERSION,
    ($status['opcache_enabled'] ?? false) ? 'on' : 'off',
    ($status['jit']['on'] ?? false) ? 'on' : 'off', $iterations, $rounds);
foreach ($samples as $name => $times) {
    sort($times);
    printf("%-20s median %.1f ns; range %.1f–%.1f ns\n", $name, $times[4], $times[0], $times[8]);
}
if (! ($manager->connection()->getRawPdo() instanceof Closure)) {
    throw new RuntimeException('Benchmark unexpectedly opened PDO');
}
echo "Warm construction only; includes loop overhead, excludes autoload/startup and SQL execution.\n";
