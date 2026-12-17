<?php

declare(strict_types=1);

namespace App\Assistant\Domain;

/** The Chef's answer to one Ask: what it heard and what to do. */
final readonly class ChefReply
{
    /** @param list<Action> $actions in order */
    public function __construct(
        private string $heard,
        private array $actions,
    ) {}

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

    /** A written or spoken answer; there is none yet, so it is always null (the field is kept for later). */
    public function message(): null
    {
        return null;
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
        ));
    }
}
