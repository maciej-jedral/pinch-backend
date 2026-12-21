<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Application\AddFood;

use App\Nutrition\Application\AddFood\AddedFood;
use App\Nutrition\Application\AddFood\AddFood;
use App\Nutrition\Application\AddFood\EstimateRejected;
use App\Nutrition\Application\AddFood\EstimatorBusy;
use App\Nutrition\Application\AddFood\EstimatorUnavailable;
use App\Nutrition\Application\AddFood\FoodEstimate;
use App\Nutrition\Application\AddFood\InvalidFoodName;
use App\Nutrition\Application\AddFood\NotAFood;
use App\Nutrition\Application\Adding\AddingLimitReached;
use App\Nutrition\Application\Adding\Caller;
use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\Unit;
use App\Platform\Application\Transaction;
use App\Platform\Application\UniqueViolation;
use App\Tests\Nutrition\Application\Fakes\FakeAddingPolicy;
use App\Tests\Nutrition\Application\Fakes\FakeNutrientEstimator;
use App\Tests\Nutrition\Application\Fakes\FixtureIds;
use App\Tests\Nutrition\Application\Fakes\FixtureNutrients;
use App\Tests\Nutrition\Application\Fakes\ImmediateTransaction;
use App\Tests\Nutrition\Application\Fakes\InMemoryFoodRepository;
use App\Tests\Nutrition\Domain\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AddFoodTest extends TestCase
{
    private InMemoryFoodRepository $foods;
    private FakeNutrientEstimator $estimator;
    private FakeAddingPolicy $policy;
    private AddFood $addFood;

    protected function setUp(): void
    {
        $this->foods = new InMemoryFoodRepository();
        $this->estimator = new FakeNutrientEstimator();
        $this->policy = new FakeAddingPolicy();
        $this->addFood = new AddFood($this->foods, new FixtureNutrients(), $this->estimator, $this->policy, new FixtureIds(), new ImmediateTransaction());
    }

    private function add(string $name): AddedFood
    {
        return ($this->addFood)($name, new Caller('203.0.113.7'));
    }

    public function testAFoodWithTheSameNameIsReturnedWithoutAskingTheChef(): void
    {
        $garlic = Fixtures::food('Garlic', [149, 6.4, 33, 1, 0.5, 2.1]);
        $this->foods->add($garlic);

        $added = $this->add('  gARLIC ');

        self::assertFalse($added->created);
        self::assertSame($garlic->id(), $added->food['id']);
        self::assertSame([], $this->estimator->asked);
        self::assertSame([], $this->policy->asked);
    }

    public function testStoresANewFoodAsTheChefEstimatedIt(): void
    {
        $this->estimator->estimate = static fn(): FoodEstimate => FakeNutrientEstimator::estimateNamed('Garlic');

        $added = $this->add('garlic cloves');

        self::assertTrue($added->created);
        self::assertSame(['garlic cloves'], $this->estimator->asked);
        self::assertSame(['estimate'], $this->policy->asked);
        self::assertCount(1, $this->foods->foods);
        self::assertSame('Garlic', $added->food['name']);
        self::assertSame('g', $added->food['unit']);
        self::assertSame(['plant'], $added->food['categories']);
        self::assertSame(['clove', 'head'], array_column($added->food['measures'], 'name'));
        self::assertEqualsWithDelta(
            ['energy' => 149.0, 'protein' => 6.4, 'carbohydrate' => 33.0, 'sugar' => 1.0, 'fat' => 0.5, 'fibre' => 2.1],
            $added->food['per100'],
            1e-9,
        );
        self::assertSame($added->food['id'], $this->foods->byName('Garlic')?->id());
    }

    public function testAFoodWithTheEstimatedNameIsReturnedAndTheEstimateDiscarded(): void
    {
        $garlic = Fixtures::food('Garlic', [149, 6.4, 33, 1, 0.5, 2.1]);
        $this->foods->add($garlic);
        $this->estimator->estimate = static fn(): FoodEstimate => FakeNutrientEstimator::estimateNamed('garlic');

        $added = $this->add('czosnek');

        self::assertFalse($added->created);
        self::assertSame($garlic->id(), $added->food['id']);
        self::assertCount(1, $this->foods->foods);
    }

    public function testKeepsAtMostThreeMeasures(): void
    {
        $this->estimator->estimate = static fn(): FoodEstimate => new FoodEstimate('Egg', Unit::Gram, self::per100(), [
            ['name' => 'small egg', 'amount' => 40.0],
            ['name' => 'egg', 'amount' => 50.0],
            ['name' => 'large egg', 'amount' => 60.0],
            ['name' => 'yolk', 'amount' => 17.0],
        ], ['egg']);

        self::assertCount(3, $this->add('egg')->food['measures']);
    }

    /** Measures are extras: one the Food refuses is left out, and the Food is stored with the rest. */
    public function testAMeasureTheFoodRefusesIsLeftOut(): void
    {
        $this->estimator->estimate = static fn(): FoodEstimate => new FoodEstimate('Maple syrup', Unit::Millilitre, self::per100(), [
            ['name' => 'ml', 'amount' => 1.0],
            ['name' => 'tbsp', 'amount' => 15.0],
            ['name' => ' ', 'amount' => 5.0],
            ['name' => 'cup', 'amount' => 0.0],
            ['name' => 'Tbsp', 'amount' => 20.0],
            ['name' => 'tsp', 'amount' => 5.0],
            ['name' => 'cup', 'amount' => 240.0],
            ['name' => 'bottle', 'amount' => 250.0],
        ], ['plant']);

        $added = $this->add('maple syrup');

        self::assertTrue($added->created);
        self::assertSame(['tbsp', 'tsp', 'cup'], array_column($added->food['measures'], 'name'));
    }

    public function testSomethingThatIsNotAFoodIsRefused(): void
    {
        $this->estimator->estimate = static fn(): ?FoodEstimate => null;

        try {
            $this->add('my keyboard');
            self::fail('Expected NotAFood.');
        } catch (NotAFood) {
            self::assertSame([], $this->foods->foods);
        }
    }

    public function testTheChefIsNotAskedOverTheLimit(): void
    {
        $this->policy->allowEstimates = false;

        try {
            $this->add('Garlic');
            self::fail('Expected AddingLimitReached.');
        } catch (AddingLimitReached) {
            self::assertSame([], $this->estimator->asked);
        }
    }

    #[DataProvider('badNames')]
    public function testANameMustHaveOneToEightyCharacters(string $name): void
    {
        $this->expectException(InvalidFoodName::class);

        $this->add($name);
    }

    /** @return iterable<string, array{string}> */
    public static function badNames(): iterable
    {
        yield 'blank' => ['   '];
        yield '81 characters' => [str_repeat('a', 81)];
    }

    public function testEstimatorFailuresPassThrough(): void
    {
        $this->estimator->estimate = static fn(): never => throw new EstimatorBusy('slow down');
        $this->expectException(EstimatorBusy::class);
        $this->add('Garlic');
    }

    public function testAnUnavailableEstimatorPassesThrough(): void
    {
        $this->estimator->estimate = static fn(): never => throw new EstimatorUnavailable('no key');
        $this->expectException(EstimatorUnavailable::class);
        $this->add('Garlic');
    }

    /**
     * @param array<string, float> $override
     *
     * @return array<string, float>
     */
    private static function per100(array $override = []): array
    {
        return $override + ['energy' => 149.0, 'protein' => 6.4, 'carbohydrate' => 33.0, 'sugar' => 1.0, 'fat' => 0.5, 'fibre' => 2.1];
    }

    /**
     * @param array<string, float>                     $per100
     * @param list<array{name: string, amount: float}> $measures
     * @param list<string>                             $categories
     */
    #[DataProvider('impossibleEstimates')]
    public function testAnImpossibleEstimateIsNotStored(array $per100, array $measures = [], string $name = 'Garlic', array $categories = ['plant']): void
    {
        $this->estimator->estimate = static fn(): FoodEstimate => new FoodEstimate($name, Unit::Gram, $per100, $measures, $categories);

        try {
            $this->add('garlic');
            self::fail('Expected EstimateRejected.');
        } catch (EstimateRejected) {
            self::assertSame([], $this->foods->foods);
        }
    }

    /** @return iterable<string, array{0: array<string, float>, 1?: list<array{name: string, amount: float}>, 2?: string, 3?: list<string>}> */
    public static function impossibleEstimates(): iterable
    {
        yield 'a negative amount' => [self::per100(['fat' => -0.1])];
        yield 'not a number' => [self::per100(['fibre' => \NAN])];
        yield 'a Standard Nutrient missing' => [array_diff_key(self::per100(), ['sugar' => 0])];
        yield 'over 900 kcal' => [self::per100(['energy' => 901.0])];
        yield 'more sugar than carbohydrate' => [self::per100(['sugar' => 34.0])];
        yield 'over 100 g of macronutrients' => [self::per100(['protein' => 30.0, 'carbohydrate' => 50.0, 'fat' => 20.0, 'fibre' => 0.5])];
        yield 'a blank name' => [self::per100(), [], ' '];
        yield 'a name over 80 characters' => [self::per100(), [], str_repeat('a', 81)];
        yield 'no Food Categories' => [self::per100(), [], 'Garlic', []];
        yield 'an unknown Food Category' => [self::per100(), [], 'Garlic', ['plant', 'mineral']];
        yield 'a Food Category twice' => [self::per100(), [], 'Garlic', ['plant', 'plant']];
    }

    public function testStoresTheEstimatedCategoriesInCategoryOrder(): void
    {
        $this->estimator->estimate = static fn(): FoodEstimate => new FoodEstimate('Pesto', Unit::Gram, self::per100(), [], ['dairy', 'plant']);

        $added = $this->add('pesto');

        self::assertSame(['plant', 'dairy'], $added->food['categories']);
    }

    public function testOneHundredGramsOfFatIsPossible(): void
    {
        $this->estimator->estimate = static fn(): FoodEstimate => new FoodEstimate('Olive oil', Unit::Millilitre, [
            'energy' => 884.0, 'protein' => 0.0, 'carbohydrate' => 0.0, 'sugar' => 0.0, 'fat' => 100.0, 'fibre' => 0.0,
        ], [['name' => 'tbsp', 'amount' => 15.0]], ['plant']);

        $added = $this->add('olive oil');

        self::assertTrue($added->created);
        self::assertSame('ml', $added->food['unit']);
    }

    public function testAFoodStoredMeanwhileUnderTheSameNameIsReturned(): void
    {
        $meanwhile = Fixtures::food('Garlic', [149, 6.4, 33, 1, 0.5, 2.1]);
        $transaction = new class ($this->foods, $meanwhile) implements Transaction {
            public function __construct(private InMemoryFoodRepository $foods, private Food $meanwhile) {}

            public function run(callable $work): mixed
            {
                $work();
                $this->foods->foods = [$this->meanwhile->id() => $this->meanwhile]; // another request won

                throw new UniqueViolation('food_name_unique');
            }
        };
        $addFood = new AddFood($this->foods, new FixtureNutrients(), $this->estimator, $this->policy, new FixtureIds(), $transaction);

        $added = $addFood('czosnek', new Caller('203.0.113.7'));

        self::assertFalse($added->created);
        self::assertSame($meanwhile->id(), $added->food['id']);
    }
}
