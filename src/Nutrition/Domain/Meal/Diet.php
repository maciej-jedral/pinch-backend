<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Meal;

/** What a Meal suits, worked out from its Foods' Categories. A Meal may have none. */
enum Diet: string
{
    case Vegan = 'vegan';
    case Vegetarian = 'vegetarian';
}
