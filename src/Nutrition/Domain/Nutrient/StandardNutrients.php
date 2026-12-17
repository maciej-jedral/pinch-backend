<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Nutrient;

/** The six Nutrients every Food must report, by code. */
final class StandardNutrients
{
    public const array CODES = ['energy', 'protein', 'carbohydrate', 'sugar', 'fat', 'fibre'];
}
