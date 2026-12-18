<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Food;

interface FoodRepository
{
    public function add(Food $food): void;

    public function isEmpty(): bool;

    public function get(string $id): ?Food;

    /** The Food with this name, ignoring case and surrounding spaces. */
    public function byName(string $name): ?Food;

    /** @return list<Food> by name, ignoring case */
    public function all(): array;
}
