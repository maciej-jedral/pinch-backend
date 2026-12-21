<?php

declare(strict_types=1);

namespace App\Nutrition\Application\AddFood;

final readonly class AddedFood
{
    /**
     * @param array{id: string, name: string, unit: string, categories: list<string>, measures: list<array{id: string, name: string, amount: float}>, per100: array<string, float>} $food
     * @param bool                                                                                                                                                                  $created false when the Food was already in the catalog
     */
    public function __construct(
        public array $food,
        public bool $created,
    ) {}
}
