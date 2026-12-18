<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Application;

use App\Assistant\Application\Chef;
use App\Assistant\Application\MealOutline;
use App\Assistant\Application\MealRecipe;
use App\Assistant\Domain\ChefReply;
use App\Assistant\Domain\DraftReply;
use App\Assistant\Domain\Exchange;
use App\Assistant\Domain\MealDraft;
use App\Assistant\Domain\SearchMeals;

/**
 * Answers a search with $reply (words, meals) → ChefReply, by default the first Meal for anything;
 * an Ask about a Meal with $answer (words, recipe, conversation) → ChefReply, by default a fixed English line;
 * an Ask about a Meal Draft with $drafted (words, draft) → DraftReply, by default the draft unchanged.
 */
final class FakeChef implements Chef
{
    /** @var \Closure(string, list<MealOutline>): ChefReply */
    public \Closure $reply;
    /** @var list<string> */
    public array $asked = [];
    /** @var list<MealOutline> */
    public array $meals = [];
    /** @var \Closure(string, MealRecipe, list<Exchange>): ChefReply */
    public \Closure $answer;
    /** @var list<array{words: string, meal: MealRecipe, conversation: list<Exchange>}> */
    public array $answered = [];
    /** @var \Closure(string, MealDraft): DraftReply */
    public \Closure $drafted;
    /** @var list<array{words: string, draft: MealDraft}> */
    public array $drafts = [];

    public function __construct()
    {
        $this->reply = static fn(string $words, array $meals): ChefReply => new ChefReply(
            $words,
            [new SearchMeals(array_values(\array_slice(array_map(static fn(MealOutline $m): string => $m->id, $meals), 0, 1)))],
        );
        $this->answer = static fn(string $words): ChefReply => ChefReply::answer($words, 'Keep stirring.', 'en');
        $this->drafted = static fn(string $words, MealDraft $draft): DraftReply => new DraftReply($words, 'Nothing to change.', $draft);
    }

    public function ask(string $words, array $meals): ChefReply
    {
        $this->asked[] = $words;
        $this->meals = $meals;

        return ($this->reply)($words, $meals);
    }

    public function answer(string $words, MealRecipe $meal, array $conversation): ChefReply
    {
        $this->answered[] = ['words' => $words, 'meal' => $meal, 'conversation' => $conversation];

        return ($this->answer)($words, $meal, $conversation);
    }

    public function draft(string $words, MealDraft $draft): DraftReply
    {
        $this->drafts[] = ['words' => $words, 'draft' => $draft];

        return ($this->drafted)($words, $draft);
    }
}
