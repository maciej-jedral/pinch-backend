<?php

declare(strict_types=1);

namespace App\Assistant\Domain;

/**
 * One Ingredient of a Meal Draft. Until matched it is a Food's name with a quantity in any unit the recipe
 * used ("g", "ml", "clove", "cup"); matched, it names a Food of the catalog and a quantity the Meal can store:
 * in the Food's unit or in one of its Measures, or no amount at all.
 */
final readonly class DraftIngredient
{
    public const int MAX_FOOD_LENGTH = 80;
    public const int MAX_UNIT_LENGTH = 40;
    public const int MAX_AMOUNT = 100_000;

    public string $food;
    public ?string $unit;

    public function __construct(
        string $food,
        public ?float $amount = null,
        ?string $unit = null,
        /** The quantity in g or ml, when the unit is neither. */
        public ?Metric $metric = null,
        public ?string $foodId = null,
        public ?string $measureId = null,
    ) {
        $food = trim($food);
        if ('' === $food || mb_strlen($food) > self::MAX_FOOD_LENGTH) {
            throw new InvalidMealDraft(\sprintf('An Ingredient names a Food in 1 to %d characters.', self::MAX_FOOD_LENGTH));
        }
        if (null !== $amount && (!is_finite($amount) || $amount <= 0 || $amount > self::MAX_AMOUNT)) {
            throw new InvalidMealDraft(\sprintf('An amount is more than 0 and at most %d.', self::MAX_AMOUNT));
        }
        $unit = null === $unit ? null : trim($unit);
        if (null !== $unit && mb_strlen($unit) > self::MAX_UNIT_LENGTH) {
            throw new InvalidMealDraft(\sprintf('A unit has at most %d characters.', self::MAX_UNIT_LENGTH));
        }
        $this->food = $food;
        $this->unit = '' === $unit ? null : $unit;
    }

    /**
     * This Ingredient as the Food of the catalog it names: the Food's unit keeps the amount, a Measure's name
     * (ignoring case) gives that Measure, any other unit takes the metric amount when it is in the Food's
     * unit, else the amount is left blank.
     *
     * @param array<string, string> $measures the Food's Measures, name by id
     */
    public function matchedTo(string $foodId, string $foodName, string $foodUnit, array $measures): self
    {
        $unit = null === $this->unit ? null : mb_strtolower($this->unit);
        if (null !== $unit) {
            foreach ($measures as $measureId => $measureName) {
                if (mb_strtolower($measureName) === $unit) {
                    return new self($foodName, $this->amount, $measureName, null, $foodId, (string) $measureId);
                }
            }
        }

        $amount = match (true) {
            null === $this->amount => null,
            $unit === $foodUnit => $this->amount,
            $this->metric?->unit === $foodUnit => $this->metric->amount,
            default => null,
        };

        return new self($foodName, $amount, $foodUnit, null, $foodId);
    }
}
