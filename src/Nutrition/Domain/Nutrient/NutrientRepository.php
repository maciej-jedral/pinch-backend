<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Nutrient;

interface NutrientRepository
{
    /** @return list<Nutrient> in display order */
    public function all(): array;
}
