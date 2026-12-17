<?php

declare(strict_types=1);

namespace App\Assistant\Domain;

/** Show these Meals, best match first; possibly none. */
final readonly class SearchMeals implements Action
{
    /** @var list<string> */
    private array $mealIds;

    /** @param list<string> $mealIds best first; a repeated id keeps its first place */
    public function __construct(array $mealIds)
    {
        $this->mealIds = array_values(array_unique($mealIds));
    }

    /** @return list<string> */
    public function mealIds(): array
    {
        return $this->mealIds;
    }

    /** @param list<string> $existing */
    public function keeping(array $existing): self
    {
        return new self(array_values(array_intersect($this->mealIds, $existing)));
    }
}
