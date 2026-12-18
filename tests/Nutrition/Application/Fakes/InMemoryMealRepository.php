<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Application\Fakes;

use App\Nutrition\Domain\Meal\Meal;
use App\Nutrition\Domain\Meal\MealRepository;

final class InMemoryMealRepository implements MealRepository
{
    /** @var array<string, Meal> by id */
    public array $meals = [];

    public function add(Meal $meal): void
    {
        $this->meals[$meal->id()] = $meal;
    }

    public function isEmpty(): bool
    {
        return [] === $this->meals;
    }

    public function get(string $id): ?Meal
    {
        return $this->meals[$id] ?? null;
    }

    public function all(): array
    {
        $meals = array_values($this->meals);
        usort($meals, static fn(Meal $a, Meal $b): int => strcasecmp($a->name(), $b->name()));

        return $meals;
    }
}
