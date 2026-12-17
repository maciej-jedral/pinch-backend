<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Food;

use App\Nutrition\Domain\Nutrient\Nutrient;

/** How much of one Nutrient a Food has per 100 of its unit. Part of the Food aggregate. */
class NutrientAmount
{
    /** Decimal string, as stored. */
    private string $amount;

    public function __construct(
        private Food $food,
        private Nutrient $nutrient,
        float $amount,
    ) {
        $this->amount = (string) $amount;
    }

    public function food(): Food
    {
        return $this->food;
    }

    public function nutrient(): Nutrient
    {
        return $this->nutrient;
    }

    public function amount(): float
    {
        return (float) $this->amount;
    }
}
