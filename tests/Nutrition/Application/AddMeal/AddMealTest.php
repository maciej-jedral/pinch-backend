<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Application\AddMeal;

use App\Nutrition\Application\AddMeal\AddMeal;
use App\Nutrition\Application\AddMeal\InvalidMeal;
use App\Nutrition\Application\AddMeal\NewIngredient;
use App\Nutrition\Application\AddMeal\NewMeal;
use App\Nutrition\Application\Adding\AddingLimitReached;
use App\Nutrition\Application\Adding\Caller;
use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\Measure;
use App\Tests\Nutrition\Application\Fakes\FakeAddingPolicy;
use App\Tests\Nutrition\Application\Fakes\FixtureIds;
use App\Tests\Nutrition\Application\Fakes\ImmediateTransaction;
use App\Tests\Nutrition\Application\Fakes\InMemoryFoodRepository;
use App\Tests\Nutrition\Application\Fakes\InMemoryMealRepository;
use App\Tests\Nutrition\Domain\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AddMealTest extends TestCase
{
    private InMemoryFoodRepository $foods;
    private InMemoryMealRepository $meals;
    private FakeAddingPolicy $policy;
    private AddMeal $addMeal;
    private Food $spaghetti;
    private Food $egg;
    private Measure $eggs;

    protected function setUp(): void
    {
        $this->foods = new InMemoryFoodRepository();
        $this->meals = new InMemoryMealRepository();
        $this->policy = new FakeAddingPolicy();
        $this->addMeal = new AddMeal($this->foods, $this->meals, $this->policy, new FixtureIds(), new ImmediateTransaction());

        $this->spaghetti = Fixtures::food('Spaghetti', [359, 13, 71, 3.5, 1.5, 3]);
        $this->egg = Fixtures::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0]);
        $this->eggs = $this->egg->addMeasure(Fixtures::id(), 'egg', 50.0);
        $this->foods->add($this->spaghetti);
        $this->foods->add($this->egg);
    }

    /**
     * @param ?list<NewIngredient> $ingredients
     * @param ?list<string>        $steps
     */
    private function meal(string $name = 'Carbonara', int $servings = 2, ?array $ingredients = null, ?array $steps = null): NewMeal
    {
        return new NewMeal(
            $name,
            $servings,
            $ingredients ?? [
                new NewIngredient($this->spaghetti->id(), 200.0, null),
                new NewIngredient($this->egg->id(), 3.0, $this->eggs->id()),
            ],
            $steps ?? ['Boil the spaghetti.', 'Stir in the eggs.'],
        );
    }

    private function add(NewMeal $meal): string
    {
        return ($this->addMeal)($meal, new Caller('203.0.113.7'));
    }

    public function testStoresTheMealWithItsIngredientsInOrder(): void
    {
        $id = $this->add($this->meal(name: '  Carbonara ', steps: [' Boil the spaghetti. ', 'Stir in the eggs.']));

        $meal = $this->meals->get($id);
        self::assertNotNull($meal);
        self::assertSame('Carbonara', $meal->name());
        self::assertSame(2, $meal->yield());
        self::assertSame(['Boil the spaghetti.', 'Stir in the eggs.'], $meal->preparation()->steps());
        $ingredients = $meal->ingredients();
        self::assertSame([$this->spaghetti, $this->egg], [$ingredients[0]->food(), $ingredients[1]->food()]);
        self::assertSame($this->eggs, $ingredients[1]->measure());
        self::assertNull($ingredients[0]->measure());
        self::assertEqualsWithDelta((359 * 2 + 143 * 1.5) / 2, $meal->nutritionPerServing()->amountOf('energy'), 1e-9);
        self::assertSame(['meal'], $this->policy->asked);
    }

    public function testNothingIsStoredOverTheLimit(): void
    {
        $this->policy->allowMeals = false;

        try {
            $this->add($this->meal());
            self::fail('Expected AddingLimitReached.');
        } catch (AddingLimitReached) {
            self::assertSame([], $this->meals->meals);
        }
    }

    /** @param \Closure(self): NewMeal $meal */
    #[DataProvider('brokenRules')]
    public function testABrokenRuleStoresNothingAndSaysWhy(\Closure $meal, string $message): void
    {
        try {
            $this->add($meal($this));
            self::fail('Expected InvalidMeal.');
        } catch (InvalidMeal $e) {
            self::assertSame($message, $e->getMessage());
            self::assertSame([], $this->meals->meals);
            self::assertSame([], $this->policy->asked, 'A Meal that breaks a rule does not count towards the limit.');
        }
    }

    /** @return iterable<string, array{\Closure(self): NewMeal, string}> */
    public static function brokenRules(): iterable
    {
        $tooLong = str_repeat('a', 121);
        yield 'no name' => [static fn(self $t): NewMeal => $t->meal(name: '  '), 'Give the meal a name of up to 120 characters.'];
        yield 'a long name' => [static fn(self $t): NewMeal => $t->meal(name: $tooLong), 'Give the meal a name of up to 120 characters.'];
        yield 'no servings' => [static fn(self $t): NewMeal => $t->meal(servings: 0), 'Servings must be a whole number from 1 to 100.'];
        yield 'too many servings' => [static fn(self $t): NewMeal => $t->meal(servings: 101), 'Servings must be a whole number from 1 to 100.'];
        yield 'no ingredients' => [static fn(self $t): NewMeal => $t->meal(ingredients: []), 'Add 1 to 40 ingredients.'];
        yield '41 ingredients' => [
            static fn(self $t): NewMeal => $t->meal(ingredients: array_fill(0, 41, new NewIngredient($t->spaghetti->id(), 1.0, null))),
            'Add 1 to 40 ingredients.',
        ];
        yield 'no steps' => [static fn(self $t): NewMeal => $t->meal(steps: []), 'Add 1 to 30 steps.'];
        yield '31 steps' => [static fn(self $t): NewMeal => $t->meal(steps: array_fill(0, 31, 'Stir.')), 'Add 1 to 30 steps.'];
        yield 'a blank step' => [static fn(self $t): NewMeal => $t->meal(steps: ['Boil.', ' ']), 'Step 2 needs 1 to 1000 characters.'];
        yield 'a long step' => [static fn(self $t): NewMeal => $t->meal(steps: [str_repeat('a', 1001)]), 'Step 1 needs 1 to 1000 characters.'];
        yield 'no amount' => [
            static fn(self $t): NewMeal => $t->meal(ingredients: [new NewIngredient($t->spaghetti->id(), 0.0, null)]),
            'Spaghetti needs an amount above 0 and up to 100000.',
        ];
        yield 'a huge amount' => [
            static fn(self $t): NewMeal => $t->meal(ingredients: [new NewIngredient($t->spaghetti->id(), 100001.0, null)]),
            'Spaghetti needs an amount above 0 and up to 100000.',
        ];
        yield 'an unknown Food' => [
            static fn(self $t): NewMeal => $t->meal(ingredients: [new NewIngredient('01930000-0000-7000-8000-ffffffffffff', 1.0, null)]),
            'Ingredient 1 is not a food in the catalog.',
        ];
        yield 'a Food id that is no id' => [
            static fn(self $t): NewMeal => $t->meal(ingredients: [new NewIngredient($t->spaghetti->id(), 1.0, null), new NewIngredient('egg', 1.0, null)]),
            'Ingredient 2 is not a food in the catalog.',
        ];
        yield "another Food's Measure" => [
            static fn(self $t): NewMeal => $t->meal(ingredients: [new NewIngredient($t->spaghetti->id(), 1.0, $t->eggs->id())]),
            'Spaghetti cannot be measured that way.',
        ];
    }
}
