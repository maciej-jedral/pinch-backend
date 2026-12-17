<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Domain\Meal;

use App\Nutrition\Domain\Meal\Preparation;
use App\Nutrition\Domain\RuleViolation;
use PHPUnit\Framework\TestCase;

final class PreparationTest extends TestCase
{
    public function testKeepsTheStepsInOrder(): void
    {
        $preparation = new Preparation(['Boil the pasta.', ' Toss with the sauce. ']);

        self::assertSame(['Boil the pasta.', 'Toss with the sauce.'], $preparation->steps());
    }

    public function testRefusesNoSteps(): void
    {
        $this->expectException(RuleViolation::class);

        new Preparation([]);
    }

    public function testRefusesABlankStep(): void
    {
        $this->expectException(RuleViolation::class);

        new Preparation(['Boil the pasta.', '  ']);
    }
}
