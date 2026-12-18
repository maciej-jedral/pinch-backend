<?php

declare(strict_types=1);

namespace App\Assistant\Application;

use App\Assistant\Domain\ChefReply;
use App\Assistant\Domain\Exchange;

/** One Ask about a Meal, spoken or typed, answered in words with the latest Exchanges of the Conversation. */
final class AskChefAboutMeal
{
    public function __construct(
        private readonly SpeechToText $speechToText,
        private readonly Chef $chef,
        private readonly MealCatalog $meals,
        /** How many of the latest Exchanges the Chef sees (chef.history_exchanges). */
        private readonly int $historyExchanges,
    ) {}

    /**
     * @param list<Exchange> $conversation every Exchange so far, oldest first
     *
     * @throws MealNotFound|ChefUnavailable|ChefBusy
     */
    public function __invoke(string $mealId, Audio|string $ask, array $conversation): ChefReply
    {
        $meal = $this->meals->recipe($mealId)
            ?? throw new MealNotFound(\sprintf('No Meal has the id "%s".', $mealId));

        $words = trim($ask instanceof Audio ? $this->speechToText->transcribe($ask) : $ask);
        if ('' === $words) {
            return ChefReply::nothingHeard();
        }

        $latest = $this->historyExchanges > 0 ? \array_slice($conversation, -$this->historyExchanges) : [];

        return $this->chef->answer($words, $meal, $latest);
    }
}
