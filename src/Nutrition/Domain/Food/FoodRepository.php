<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Food;

interface FoodRepository
{
    public function add(Food $food): void;

    public function isEmpty(): bool;
}
