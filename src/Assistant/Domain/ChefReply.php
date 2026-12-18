<?php

declare(strict_types=1);

namespace App\Assistant\Domain;

/** The Chef's answer to one Ask: what it heard, what to do, and for an Ask about a Meal, an answer in words. */
final readonly class ChefReply
{
    /** @param list<Action> $actions in order */
    public function __construct(
        private string $heard,
        private array $actions,
        private ?string $message = null,
        private ?string $language = null,
    ) {}

    /** The answer to an Ask about a Meal: words only, no Actions. */
    public static function answer(string $heard, string $message, string $language): self
    {
        return new self($heard, [], $message, $language);
    }

    /** Silence: nothing to answer. */
    public static function nothingHeard(): self
    {
        return new self('', []);
    }

    /** The words as understood: the transcript, or the typed text. */
    public function heard(): string
    {
        return $this->heard;
    }

    /** @return list<Action> */
    public function actions(): array
    {
        return $this->actions;
    }

    /** The answer in words, for an Ask about a Meal; null for a search. */
    public function message(): ?string
    {
        return $this->message;
    }

    /** The language of the message ("pl" or "en"); null without one. */
    public function language(): ?string
    {
        return $this->language;
    }

    /**
     * The same reply naming only Meals that exist.
     *
     * @param list<string> $existing ids of every Meal
     */
    public function keepingMeals(array $existing): self
    {
        return new self($this->heard, array_map(
            static fn(Action $action): Action => $action instanceof SearchMeals ? $action->keeping($existing) : $action,
            $this->actions,
        ), $this->message, $this->language);
    }
}
