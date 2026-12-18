<?php

declare(strict_types=1);

namespace App\Assistant\Application;

use App\Assistant\Domain\DraftIngredient;
use App\Assistant\Domain\DraftReply;
use App\Assistant\Domain\MealDraft;

/**
 * One Ask about a Meal Draft, spoken or typed: the Chef fills or changes the draft, then its Ingredients are
 * matched to Foods by name here, so the Chef never sees the catalog.
 */
final class DraftMeal
{
    public function __construct(
        private readonly SpeechToText $speechToText,
        private readonly Chef $chef,
        private readonly FoodCatalog $foods,
    ) {}

    /** @throws ChefUnavailable|ChefBusy */
    public function __invoke(Audio|string $ask, MealDraft $draft): DraftReply
    {
        $words = trim($ask instanceof Audio ? $this->speechToText->transcribe($ask) : $ask);
        if ('' === $words) {
            return DraftReply::nothingHeard($draft);
        }

        $reply = $this->chef->draft($words, $draft);
        $ingredients = $reply->draft->ingredients;
        if ([] === $ingredients) {
            return $reply;
        }

        $foods = $this->foods->find(array_map(static fn(DraftIngredient $i): string => $i->food, $ingredients));

        return $reply->withDraft($reply->draft->withIngredients(array_map(static function (DraftIngredient $ingredient) use ($foods): DraftIngredient {
            $food = $foods[mb_strtolower($ingredient->food)] ?? null;

            return null === $food ? $ingredient : $ingredient->matchedTo($food->id, $food->name, $food->unit, $food->measures);
        }, $ingredients)));
    }
}
