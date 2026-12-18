<?php

declare(strict_types=1);

namespace App\Nutrition\Application\AddFood;

/** The name to add is blank or longer than AddFood::MAX_NAME_LENGTH. */
final class InvalidFoodName extends \RuntimeException {}
