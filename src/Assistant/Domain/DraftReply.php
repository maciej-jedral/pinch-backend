<?php

declare(strict_types=1);

namespace App\Assistant\Domain;

/** The Chef's answer to an Ask about a Meal Draft: what it heard, what it says it changed, and the whole draft. */
final readonly class DraftReply
{
    public function __construct(
        /** The words as understood: the transcript, or the typed text. */
        public string $heard,
        /** One short sentence: what changed, or why nothing did; null for silence. */
        public ?string $message,
        public MealDraft $draft,
    ) {}

    /** Silence: the draft back as it was, the Chef not asked. */
    public static function nothingHeard(MealDraft $draft): self
    {
        return new self('', null, $draft);
    }

    public function withDraft(MealDraft $draft): self
    {
        return new self($this->heard, $this->message, $draft);
    }
}
