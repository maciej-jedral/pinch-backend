<?php

declare(strict_types=1);

namespace App\Assistant\Application;

/** The Chef can't answer: no provider key, or the provider failed. */
final class ChefUnavailable extends \RuntimeException {}
