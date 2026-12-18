<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Groq;

/** Groq can't answer: no key, a failure, or an answer that isn't JSON. The message is for the log only. */
final class GroqUnavailable extends \RuntimeException {}
