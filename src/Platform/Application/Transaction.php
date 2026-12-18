<?php

declare(strict_types=1);

namespace App\Platform\Application;

/**
 * Runs work as one database transaction: everything it stores is saved, or nothing is. Throws what the work
 * throws, and UniqueViolation when storing it breaks a uniqueness rule.
 */
interface Transaction
{
    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function run(callable $work): mixed;
}
