<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Food;

/** A household way of counting a Food, in its unit: 1 egg = 50 g. Part of the Food aggregate. */
class Measure
{
    /** Decimal string, as stored. */
    private string $amount;

    /** Use Food::addMeasure(). */
    public function __construct(
        private string $id,
        private Food $food,
        private string $name,
        float $amount,
    ) {
        $this->amount = (string) $amount;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function food(): Food
    {
        return $this->food;
    }

    public function name(): string
    {
        return $this->name;
    }

    /** How much of the Food's unit one of this Measure is. */
    public function amount(): float
    {
        return (float) $this->amount;
    }

    /** 3 egg → 150 g. */
    public function toFoodUnit(float $quantity): float
    {
        return $quantity * $this->amount();
    }
}
