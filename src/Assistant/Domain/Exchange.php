<?php

declare(strict_types=1);

namespace App\Assistant\Domain;

/** One Ask about a Meal and the Chef's answer: one step of a Conversation, which the client keeps. */
final readonly class Exchange
{
    public function __construct(
        public string $heard,
        public string $message,
    ) {}
}
