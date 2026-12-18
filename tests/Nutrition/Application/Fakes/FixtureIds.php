<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Application\Fakes;

use App\Platform\Application\IdGenerator;
use App\Tests\Nutrition\Domain\Fixtures;

final class FixtureIds implements IdGenerator
{
    public function next(): string
    {
        return Fixtures::id();
    }
}
