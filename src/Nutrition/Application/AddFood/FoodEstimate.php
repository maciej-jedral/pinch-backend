<?php

declare(strict_types=1);

namespace App\Nutrition\Application\AddFood;

use App\Nutrition\Domain\Food\Unit;

/** A Food as the estimator sees it: unchecked until AddFood checks it. */
final readonly class FoodEstimate
{
    /**
     * @param array<string, float>                     $per100     by Standard Nutrient code, per 100 of the unit
     * @param list<array{name: string, amount: float}> $measures
     * @param list<string>                             $categories Food Category codes
     */
    public function __construct(
        public string $name,
        public Unit $unit,
        public array $per100,
        public array $measures,
        public array $categories,
    ) {}
}
