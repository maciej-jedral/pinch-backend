<?php

declare(strict_types=1);

namespace App\Nutrition\Application\AddMeal;

/** The Meal breaks a rule and was not stored; the message says which, for a person to read. */
final class InvalidMeal extends \RuntimeException {}
