<?php

declare(strict_types=1);

namespace App\Assistant\Domain;

/** A Meal Draft, or a part of one, that breaks a cap. */
final class InvalidMealDraft extends \DomainException {}
