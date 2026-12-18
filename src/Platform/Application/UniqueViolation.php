<?php

declare(strict_types=1);

namespace App\Platform\Application;

/**
 * A Transaction's work broke a uniqueness rule of the database, usually because another request stored
 * the same thing meanwhile. Nothing of the work was stored.
 */
final class UniqueViolation extends \RuntimeException {}
