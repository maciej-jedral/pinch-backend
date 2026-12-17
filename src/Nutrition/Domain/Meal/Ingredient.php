<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Meal;

use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\Measure;
use App\Nutrition\Domain\Nutrient\Nutrition;

/** A Food in a quantity, as part of a Meal. The quantity is in the Food's unit, or in one of its Measures. */
class Ingredient
{
    /** Decimal string, as stored. */
    private string $amount;

    /** Use the Meal's constructor. */
    public function __construct(
        private string $id,
        private Meal $meal,
        private int $position,
        private Food $food,
        float $amount,
        private ?Measure $measure,
    ) {
        $this->amount = (string) $amount;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function meal(): Meal
    {
        return $this->meal;
    }

    /** 1 for the first Ingredient. */
    public function position(): int
    {
        return $this->position;
    }

    public function food(): Food
    {
        return $this->food;
    }

    /** The quantity as given: 3 (egg), or 200 (g) when there is no Measure. */
    public function amount(): float
    {
        return (float) $this->amount;
    }

    public function measure(): ?Measure
    {
        return $this->measure;
    }

    public function amountInFoodUnit(): float
    {
        return null === $this->measure ? $this->amount() : $this->measure->toFoodUnit($this->amount());
    }

    public function nutrition(): Nutrition
    {
        return $this->food->nutritionPer100()->scale($this->amountInFoodUnit() / 100);
    }
}
