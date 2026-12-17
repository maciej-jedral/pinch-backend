<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Food;

/** The unit a Food is weighed or measured in, fixed per Food. */
enum Unit: string
{
    case Gram = 'g';
    case Millilitre = 'ml';
}
