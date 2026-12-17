<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Nutrient;

/** A kind of value reported about a Food, with a unit: Protein (g). */
class Nutrient
{
    public function __construct(
        private string $code,
        private string $name,
        private NutrientUnit $unit,
        private int $position,
    ) {}

    /** Stable identifier: `protein`. */
    public function code(): string
    {
        return $this->code;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function unit(): NutrientUnit
    {
        return $this->unit;
    }

    /** Display order, lowest first. */
    public function position(): int
    {
        return $this->position;
    }
}
