<?php

declare(strict_types=1);

namespace App\Assistant\Application;

use App\Assistant\Domain\ChefReply;
use App\Assistant\Domain\Exchange;

interface Chef
{
    /**
     * Answers one Ask, choosing from these Meals only.
     *
     * @param list<MealOutline> $meals
     *
     * @throws ChefUnavailable|ChefBusy
     */
    public function ask(string $words, array $meals): ChefReply;

    /**
     * Answers one Ask about this Meal in words, in the language it was asked in, continuing the Conversation.
     *
     * @param list<Exchange> $conversation the latest Exchanges, oldest first
     *
     * @throws ChefUnavailable|ChefBusy
     */
    public function answer(string $words, MealRecipe $meal, array $conversation): ChefReply;
}
