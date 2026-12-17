<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Application;

use App\Assistant\Application\Chef;
use App\Assistant\Application\MealOutline;
use App\Assistant\Domain\ChefReply;
use App\Assistant\Domain\SearchMeals;

/** Answers with $reply (words, meals) → ChefReply; by default the first Meal for anything. */
final class FakeChef implements Chef
{
    /** @var \Closure(string, list<MealOutline>): ChefReply */
    public \Closure $reply;
    /** @var list<string> */
    public array $asked = [];
    /** @var list<MealOutline> */
    public array $meals = [];

    public function __construct()
    {
        $this->reply = static fn(string $words, array $meals): ChefReply => new ChefReply(
            $words,
            [new SearchMeals(array_values(\array_slice(array_map(static fn(MealOutline $m): string => $m->id, $meals), 0, 1)))],
        );
    }

    public function ask(string $words, array $meals): ChefReply
    {
        $this->asked[] = $words;
        $this->meals = $meals;

        return ($this->reply)($words, $meals);
    }
}
