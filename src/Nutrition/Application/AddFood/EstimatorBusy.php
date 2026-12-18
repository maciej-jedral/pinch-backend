<?php

declare(strict_types=1);

namespace App\Nutrition\Application\AddFood;

/** The estimator's provider refused for its own rate limit; try again later. */
final class EstimatorBusy extends \RuntimeException {}
