<?php

declare(strict_types=1);

namespace Rawdog;

use Illuminate\Database\Query\Expression;
use InvalidArgumentException;

/**
 * Create a native Laravel expression without resolving a database connection.
 *
 * SQL is trusted verbatim. Bind user values through the query builder instead.
 *
 * @template TValue of literal-string|int|float
 * @param TValue $value
 * @return Expression<TValue>
 */
function rawdog($value): Expression
{
    if (func_num_args() !== 1) {
        throw new InvalidArgumentException('rawdog() does not accept bindings; use a query builder binding method.');
    }

    return new Expression($value);
}
