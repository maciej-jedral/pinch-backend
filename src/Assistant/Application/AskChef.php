<?php

declare(strict_types=1);

namespace App\Assistant\Application;

use App\Assistant\Domain\ChefReply;

/** One Ask, spoken or typed, answered by the Chef from the Meals that exist. */
final class AskChef
{
    public function __construct(
        private readonly SpeechToText $speechToText,
        private readonly Chef $chef,
        private readonly MealCatalog $meals,
    ) {}

    /** @throws ChefUnavailable|ChefBusy */
    public function __invoke(Audio|string $ask): ChefReply
    {
        $words = trim($ask instanceof Audio ? $this->speechToText->transcribe($ask) : $ask);
        if ('' === $words) {
            return ChefReply::nothingHeard();
        }

        $outlines = $this->meals->outlines();

        return $this->chef->ask($words, $outlines)
            ->keepingMeals(array_map(static fn(MealOutline $meal): string => $meal->id, $outlines));
    }
}
