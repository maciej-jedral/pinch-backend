<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Application;

use App\Assistant\Application\FoodCatalog;
use App\Assistant\Application\FoodMatch;

final class FakeFoodCatalog implements FoodCatalog
{
    /** @var list<list<string>> */
    public array $asked = [];

    /** @param list<FoodMatch> $foods */
    public function __construct(
        private readonly array $foods,
    ) {}

    public function find(array $names): array
    {
        $this->asked[] = $names;
        $wanted = array_map(static fn(string $name): string => mb_strtolower(trim($name)), $names);
        $found = [];
        foreach ($this->foods as $food) {
            if (\in_array(mb_strtolower($food->name), $wanted, true)) {
                $found[mb_strtolower($food->name)] = $food;
            }
        }

        return $found;
    }
}
