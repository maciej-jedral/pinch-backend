<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Meal;

use App\Nutrition\Domain\RuleViolation;
use Doctrine\ORM\Mapping as ORM;

/** The how-to on a Meal: one or more steps, in order. Steps are numbered by their order, never stored. */
#[ORM\Embeddable]
final class Preparation
{
    /** @var list<string> */
    #[ORM\Column(name: 'preparation', type: 'json', options: ['jsonb' => true])]
    private array $steps;

    /** @param list<string> $steps */
    public function __construct(array $steps)
    {
        if ([] === $steps) {
            throw new RuleViolation('A Preparation needs at least one step.');
        }
        $this->steps = array_map(static function (string $step): string {
            $step = trim($step);
            if ('' === $step) {
                throw new RuleViolation('A Preparation step cannot be blank.');
            }

            return $step;
        }, $steps);
    }

    /** @return list<string> */
    public function steps(): array
    {
        return $this->steps;
    }
}
