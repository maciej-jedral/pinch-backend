<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Domain;

use App\Assistant\Domain\DraftIngredient;
use App\Assistant\Domain\InvalidMealDraft;
use App\Assistant\Domain\MealDraft;
use App\Assistant\Domain\Metric;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MealDraftTest extends TestCase
{
    public function testAnEmptyDraftHasNothingFilled(): void
    {
        $draft = MealDraft::empty();

        self::assertTrue($draft->isEmpty());
        self::assertNull($draft->name);
        self::assertNull($draft->servings);
        self::assertSame([], $draft->ingredients);
        self::assertSame([], $draft->steps);
    }

    public function testADraftWithAnythingFilledIsNotEmpty(): void
    {
        self::assertFalse((new MealDraft(null, 2, [], []))->isEmpty());
        self::assertFalse((new MealDraft(null, null, [], ['Boil water.']))->isEmpty());
        self::assertFalse((new MealDraft(null, null, [new DraftIngredient('Egg')], []))->isEmpty());
    }

    public function testTrimsTheNameAndABlankNameIsNone(): void
    {
        self::assertSame('Pancakes', (new MealDraft('  Pancakes ', null, [], []))->name);
        self::assertNull((new MealDraft('   ', null, [], []))->name);
    }

    /** @return iterable<string, array{\Closure(): mixed}> */
    public static function brokenCaps(): iterable
    {
        yield 'name over 120' => [static fn(): MealDraft => new MealDraft(str_repeat('a', 121), null, [], [])];
        yield 'no servings' => [static fn(): MealDraft => new MealDraft(null, 0, [], [])];
        yield 'over 100 servings' => [static fn(): MealDraft => new MealDraft(null, 101, [], [])];
        yield 'over 40 ingredients' => [static fn(): MealDraft => new MealDraft(null, null, array_fill(0, 41, new DraftIngredient('Egg')), [])];
        yield 'over 30 steps' => [static fn(): MealDraft => new MealDraft(null, null, [], array_fill(0, 31, 'Stir.'))];
        yield 'a step over 1000' => [static fn(): MealDraft => new MealDraft(null, null, [], [str_repeat('a', 1001)])];
        yield 'a blank food' => [static fn(): DraftIngredient => new DraftIngredient('  ')];
        yield 'a food over 80' => [static fn(): DraftIngredient => new DraftIngredient(str_repeat('a', 81))];
        yield 'no amount' => [static fn(): DraftIngredient => new DraftIngredient('Egg', 0.0)];
        yield 'over 100 000' => [static fn(): DraftIngredient => new DraftIngredient('Egg', 100_000.5)];
        yield 'a unit over 40' => [static fn(): DraftIngredient => new DraftIngredient('Egg', 1.0, str_repeat('a', 41))];
        yield 'a metric of nothing' => [static fn(): Metric => new Metric(0.0, 'g')];
        yield 'a metric not in g or ml' => [static fn(): Metric => new Metric(5.0, 'cup')];
    }

    /** @param \Closure(): mixed $build */
    #[DataProvider('brokenCaps')]
    public function testRefusesWhatBreaksTheCaps(\Closure $build): void
    {
        $this->expectException(InvalidMealDraft::class);
        $build();
    }

    public function testKeepsStepsAsGivenWithoutBlanks(): void
    {
        self::assertSame(['Boil water.', 'Add pasta.'], (new MealDraft(null, null, [], [' Boil water. ', '', 'Add pasta.']))->steps);
    }

    public function testABlankUnitIsNone(): void
    {
        self::assertNull((new DraftIngredient('Egg', 2.0, ' '))->unit);
    }
}
