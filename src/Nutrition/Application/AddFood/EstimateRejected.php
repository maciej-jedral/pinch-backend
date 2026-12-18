<?php

declare(strict_types=1);

namespace App\Nutrition\Application\AddFood;

/** An estimate broke a physical bound or a Food rule; nothing was stored. The message is for the log only. */
final class EstimateRejected extends \RuntimeException {}
