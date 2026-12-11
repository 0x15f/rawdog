<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;

use function Rawdog\rawdog;

$passed = 0;

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function test(string $name, Closure $run): void
{
    global $passed;
    $run();
    $passed++;
    echo "PASS $name\n";
}

// A socket attempt is always a test failure. Compilation needs no live database.
$connection = new PostgresConnection(static function (): never {
    throw new RuntimeException('Unexpected PDO connection attempt');
});
$grammar = $connection->getQueryGrammar();
$connection->useDefaultSchemaGrammar();

test('Composer loads the function without a Laravel application', function () use ($grammar): void {
    check(rawdog('count(*)')->getValue($grammar) === 'count(*)', 'Function not available');
});

test('native expressions preserve every documented value type', function () use ($connection, $grammar): void {
    foreach (['', 'count(*)', 'NULL::bigint', 'COALESCE(price, 0) AS price', 0, 1, -1, 1.5] as $value) {
        $expression = rawdog($value);
        check(get_class($expression) === Expression::class, 'Expected native Expression');
        check($expression->getValue($grammar) === $connection->raw($value)->getValue($grammar), 'Value changed');
    }
    check(rawdog(value: '1')->getValue($grammar) === '1', 'Named value argument failed');
});

test('identical SQL produces fresh objects', function (): void {
    check(rawdog('1') !== rawdog('1'), 'Expressions must not be shared or cached');
});

test('select, join, where, group, having and order preserve SQL and binding order', function () use ($connection): void {
    $build = static function (callable $raw) use ($connection) {
        return $connection->query()->from($raw('products AS p'))
            ->select([$raw('p.vendor'), $raw('SUM(p.price) AS total')])
            ->selectRaw('? AS label', ['label'])
            ->join('vendors AS v', 'v.id', '=', $raw('p.vendor_id'))
            ->where($raw('lower(p.title)'), '=', "x' OR 1=1 --")
            ->whereRaw('p.price > ?', [5])
            ->groupBy($raw('p.vendor'))
            ->havingRaw('SUM(p.price) > ?', [10])
            ->orderBy($raw('SUM(p.price)'), 'desc')
            ->orderByRaw('CASE WHEN p.vendor = ? THEN 0 ELSE 1 END', ['priority']);
    };
    $native = $build($connection->raw(...));
    $replacement = $build(rawdog(...));
    check($native->toSql() === $replacement->toSql(), 'Compiled SQL differs');
    check($native->getBindings() === $replacement->getBindings(), 'Binding order differs');
    check($replacement->getBindings() === ['label', "x' OR 1=1 --", 5, 10, 'priority'], 'Unexpected bindings');
});

test('nested subquery SQL and bindings match Laravel raw expressions', function () use ($connection): void {
    $build = static function (callable $raw) use ($connection) {
        $inner = $connection->query()->from('products')->select([$raw('id')])->where('price', '>', 5);
        return $connection->query()->fromSub($inner, 'eligible')
            ->select([$raw('eligible.id')])->where('eligible.id', '<', 100);
    };
    $native = $build($connection->raw(...));
    $replacement = $build(rawdog(...));
    check($native->toSql() === $replacement->toSql(), 'Nested SQL differs');
    check($replacement->getBindings() === [5, 100], 'Nested bindings differ');
});

test('update, insert and schema defaults consume the native expression', function () use ($connection, $grammar): void {
    $query = $connection->query()->from('products')->where('id', '=', 7);
    $native = ['price' => $connection->raw('price + 1')];
    $replacement = ['price' => rawdog('price + 1')];
    check($grammar->compileUpdate($query, $native) === $grammar->compileUpdate($query, $replacement), 'Update SQL differs');
    check($query->cleanBindings(array_values($replacement)) === [], 'Expression incorrectly treated as a binding');
    check($grammar->compileInsert($query, [$native]) === $grammar->compileInsert($query, [$replacement]), 'Insert SQL differs');
    $blueprint = new Illuminate\Database\Schema\Blueprint($connection, 'events');
    $blueprint->timestamp('created_at')->default(rawdog('CURRENT_TIMESTAMP'));
    $sql = implode(' ', $blueprint->toSql());
    check(str_contains($sql, 'default CURRENT_TIMESTAMP'), 'Default expression was quoted or lost');
});

test('additional arguments fail instead of discarding bindings', function (): void {
    try {
        rawdog('price * ?', [2]);
    } catch (InvalidArgumentException) {
        return;
    }
    throw new RuntimeException('Bindings were silently ignored');
});

test('SQL text is passed verbatim, so unbound user input is not sanitized', function () use ($grammar): void {
    $sql = "0); DROP TABLE products; --";
    check(rawdog($sql)->getValue($grammar) === $sql, 'Unexpected rewriting');
});

test('no connection is resolved even with invalid default configuration', function () use ($grammar): void {
    $app = new Container;
    $app->instance('config', new Repository(['database' => ['default' => 'missing', 'connections' => []]]));
    $manager = new DatabaseManager($app, new ConnectionFactory($app));
    $app->instance('db', $manager);
    Facade::setFacadeApplication($app);
    Facade::clearResolvedInstances();
    try {
        check(rawdog('1')->getValue($grammar) === '1', 'Factory used database configuration');
        check($manager->getConnections() === [], 'Factory resolved a connection');
        try {
            DB::raw('1');
        } catch (InvalidArgumentException) {
            return;
        }
        throw new RuntimeException('Control case should fail to resolve the missing DB connection');
    } finally {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
    }
});

check($connection->getRawPdo() instanceof Closure, 'Test unexpectedly connected to PDO');
echo "$passed tests passed; no database connection opened.\n";
