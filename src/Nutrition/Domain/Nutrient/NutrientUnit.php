<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Nutrient;

enum NutrientUnit: string
{
    case Kcal = 'kcal';
    case Gram = 'g';
    case Milligram = 'mg';
    case Microgram = 'µg';
}
