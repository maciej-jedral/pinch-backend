<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Food;

/** What a Food is made of, in the everyday sense. A mixture has several. Cases are in their display order. */
enum FoodCategory: string
{
    case Plant = 'plant';
    case Dairy = 'dairy';
    case Egg = 'egg';
    case Honey = 'honey';
    /** Seafood included. */
    case Fish = 'fish';
    case Meat = 'meat';
}
