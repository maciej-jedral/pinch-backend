<?php

declare(strict_types=1);

namespace App\Assistant\Application;

/** The provider refused for its own rate limit; try again later. */
final class ChefBusy extends \RuntimeException {}
