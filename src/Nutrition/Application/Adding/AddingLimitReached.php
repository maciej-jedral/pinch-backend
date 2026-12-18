<?php

declare(strict_types=1);

namespace App\Nutrition\Application\Adding;

/** The Caller has added as much as the AddingPolicy allows for now. */
final class AddingLimitReached extends \RuntimeException {}
