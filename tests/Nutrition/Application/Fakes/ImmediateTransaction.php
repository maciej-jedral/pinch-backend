<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Application\Fakes;

use App\Platform\Application\Transaction;

final class ImmediateTransaction implements Transaction
{
    public int $runs = 0;

    public function run(callable $work): mixed
    {
        ++$this->runs;

        return $work();
    }
}
