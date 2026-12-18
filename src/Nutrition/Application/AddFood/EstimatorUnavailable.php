<?php

declare(strict_types=1);

namespace App\Nutrition\Application\AddFood;

/** The estimator can't answer: no key, or its provider failed. The message is for the log only. */
final class EstimatorUnavailable extends \RuntimeException {}
