<?php

declare(strict_types=1);

namespace App\Nutrition\Application\AddMeal;

final readonly class NewIngredient
{
    /** @param ?string $measureId null when the amount is in the Food's unit */
    public function __construct(
        public string $foodId,
        public float $amount,
        public ?string $measureId,
    ) {}
}
