<?php

declare(strict_types=1);

namespace App\Assistant\Application;

use App\Assistant\Domain\ChefReply;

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
}
