<?php

declare(strict_types=1);

namespace App\Nutrition\Domain;

/** Thrown when data would break a rule of the domain model. */
final class RuleViolation extends \DomainException {}
