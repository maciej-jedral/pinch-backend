<?php

declare(strict_types=1);

namespace App\Assistant\Domain;

/**
 * A Meal being written: it may have blanks and Ingredients whose Food is only a name. Held by the client and
 * never stored; the Chef fills or changes it on request. The caps are those of adding a Meal.
 */
final readonly class MealDraft
{
    public const int MAX_NAME_LENGTH = 120;
    public const int MAX_SERVINGS = 100;
    public const int MAX_INGREDIENTS = 40;
    public const int MAX_STEPS = 30;
    public const int MAX_STEP_LENGTH = 1000;

    public ?string $name;
    /** @var list<string> */
    public array $steps;

    /**
     * @param list<DraftIngredient> $ingredients in order
     * @param list<string>          $steps       in order; blank ones are left out
     */
    public function __construct(
        ?string $name,
        public ?int $servings,
        public array $ingredients,
        array $steps,
    ) {
        $name = null === $name ? null : trim($name);
        if (null !== $name && mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new InvalidMealDraft(\sprintf('A name has at most %d characters.', self::MAX_NAME_LENGTH));
        }
        if (null !== $servings && ($servings < 1 || $servings > self::MAX_SERVINGS)) {
            throw new InvalidMealDraft(\sprintf('Servings are 1 to %d.', self::MAX_SERVINGS));
        }
        if (\count($ingredients) > self::MAX_INGREDIENTS) {
            throw new InvalidMealDraft(\sprintf('At most %d Ingredients.', self::MAX_INGREDIENTS));
        }
        $kept = [];
        foreach ($steps as $step) {
            $step = trim($step);
            if (mb_strlen($step) > self::MAX_STEP_LENGTH) {
                throw new InvalidMealDraft(\sprintf('A step has at most %d characters.', self::MAX_STEP_LENGTH));
            }
            if ('' !== $step) {
                $kept[] = $step;
            }
        }
        if (\count($kept) > self::MAX_STEPS) {
            throw new InvalidMealDraft(\sprintf('At most %d steps.', self::MAX_STEPS));
        }
        $this->name = '' === $name ? null : $name;
        $this->steps = $kept;
    }

    public static function empty(): self
    {
        return new self(null, null, [], []);
    }

    public function isEmpty(): bool
    {
        return null === $this->name && null === $this->servings && [] === $this->ingredients && [] === $this->steps;
    }

    /** @param list<DraftIngredient> $ingredients */
    public function withIngredients(array $ingredients): self
    {
        return new self($this->name, $this->servings, $ingredients, $this->steps);
    }
}
