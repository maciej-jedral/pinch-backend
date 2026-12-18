<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Groq;

/** Groq refused for its own rate limit; try again later. */
final class GroqBusy extends \RuntimeException {}
