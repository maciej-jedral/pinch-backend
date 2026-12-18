<?php

declare(strict_types=1);

namespace App\Assistant\Domain;

/** An Ingredient's quantity in grams or millilitres, as the Chef converted it from another unit ("1 cup" → 240 ml). */
final readonly class Metric
{
    public string $unit;

    public function __construct(
        public float $amount,
        string $unit,
    ) {
        $unit = strtolower(trim($unit));
        if (!\in_array($unit, ['g', 'ml'], true)) {
            throw new InvalidMealDraft('A metric amount is in g or ml.');
        }
        if (!is_finite($amount) || $amount <= 0 || $amount > DraftIngredient::MAX_AMOUNT) {
            throw new InvalidMealDraft(\sprintf('A metric amount is more than 0 and at most %d.', DraftIngredient::MAX_AMOUNT));
        }
        $this->unit = $unit;
    }
}
