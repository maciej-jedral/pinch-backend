<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Application;

use App\Assistant\Application\MealCatalog;
use App\Assistant\Application\MealOutline;

final readonly class FakeMealCatalog implements MealCatalog
{
    /** @param list<MealOutline> $outlines */
    public function __construct(
        private array $outlines,
    ) {}

    public function outlines(): array
    {
        return $this->outlines;
    }
}
