<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Application\Fakes;

use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\FoodRepository;

final class InMemoryFoodRepository implements FoodRepository
{
    /** @var array<string, Food> by id */
    public array $foods = [];

    public function add(Food $food): void
    {
        $this->foods[$food->id()] = $food;
    }

    public function isEmpty(): bool
    {
        return [] === $this->foods;
    }

    public function get(string $id): ?Food
    {
        return $this->foods[$id] ?? null;
    }

    public function byName(string $name): ?Food
    {
        foreach ($this->foods as $food) {
            if (mb_strtolower($food->name()) === mb_strtolower(trim($name))) {
                return $food;
            }
        }

        return null;
    }

    public function all(): array
    {
        $foods = array_values($this->foods);
        usort($foods, static fn(Food $a, Food $b): int => strcasecmp($a->name(), $b->name()));

        return $foods;
    }
}
