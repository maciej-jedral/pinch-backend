<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\UI\Cli;

use App\Tests\Nutrition\Infrastructure\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportMealsCommandTest extends DatabaseTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = (string) tempnam(sys_get_temp_dir(), 'meals');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function import(string $file): CommandTester
    {
        \assert(null !== self::$kernel);
        $tester = new CommandTester((new Application(self::$kernel))->find('app:import-meals'));
        $tester->execute(['file' => $file]);

        return $tester;
    }

    /** @param array<mixed> $data */
    private function importData(array $data): CommandTester
    {
        file_put_contents($this->file, json_encode($data, \JSON_THROW_ON_ERROR));

        return $this->import($this->file);
    }

    private static function rows(string $table): int
    {
        return (int) self::connection()->fetchOne("SELECT count(*) FROM $table");
    }

    /** @return array{foods: list<array<string, mixed>>, meals: list<array<string, mixed>>} */
    private static function valid(): array
    {
        $per100 = ['energy' => 143, 'protein' => 13, 'carbohydrate' => 0.7, 'sugar' => 0.4, 'fat' => 9.5, 'fibre' => 0];

        return [
            'foods' => [
                ['name' => 'Egg', 'unit' => 'g', 'categories' => ['egg'], 'per100' => $per100, 'measures' => [['name' => 'egg', 'amount' => 50]]],
                ['name' => 'Milk', 'unit' => 'ml', 'categories' => ['dairy'], 'per100' => $per100, 'measures' => []],
            ],
            'meals' => [
                [
                    'name' => 'Omelette',
                    'yield' => 1,
                    'preparation' => ['Whisk.', 'Fry.'],
                    'ingredients' => [
                        ['food' => 'Egg', 'amount' => 3, 'unit' => 'egg'],
                        ['food' => 'Milk', 'amount' => 30, 'unit' => 'ml'],
                    ],
                ],
            ],
        ];
    }

    public function testFillsAnEmptyDatabaseFromTheFixtureFile(): void
    {
        $tester = $this->import('data/meals.json');

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Imported 68 Foods and 29 Meals.', $tester->getDisplay());
        self::assertSame(29, self::rows('meal'));
        self::assertSame(68 * 6, self::rows('nutrient_amount'));
        $protein = self::connection()->fetchOne(<<<'SQL'
            SELECT sum(na.amount * coalesce(ms.amount * i.amount, i.amount) / 100) / m.yield
            FROM meal m
            JOIN ingredient i ON i.meal_id = m.id
            LEFT JOIN measure ms ON ms.id = i.measure_id
            JOIN nutrient_amount na ON na.food_id = i.food_id AND na.nutrient_code = 'protein'
            WHERE m.name = 'Spaghetti carbonara'
            GROUP BY m.yield
            SQL);
        self::assertEqualsWithDelta(33.75, (float) $protein, 1e-9);
        self::assertSame(['plant', 'dairy'], json_decode(
            (string) self::connection()->fetchOne("SELECT categories FROM food WHERE name = 'Pesto'"),
            true,
        ));
    }

    public function testKeepsAnIngredientsQuantityAsGiven(): void
    {
        $this->importData(self::valid());

        $rows = self::connection()->fetchAllAssociative(
            'SELECT i.position, i.amount, ms.name AS measure FROM ingredient i LEFT JOIN measure ms ON ms.id = i.measure_id ORDER BY i.position',
        );

        self::assertSame([
            ['position' => 1, 'amount' => '3.000', 'measure' => 'egg'],
            ['position' => 2, 'amount' => '30.000', 'measure' => null],
        ], $rows);
    }

    public function testRefusesADatabaseThatHasFoodsOrMeals(): void
    {
        $this->importData(self::valid());

        $tester = $this->importData(self::valid());

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('already has Foods or Meals', $tester->getDisplay());
        self::assertSame(1, self::rows('meal'));
    }

    /** @param callable(array<mixed>): array<mixed> $break */
    #[DataProvider('brokenFiles')]
    public function testImportsNothingFromAFileThatBreaksARule(callable $break, string $why): void
    {
        $tester = $this->importData($break(self::valid()));

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Nothing was imported', $tester->getDisplay());
        self::assertStringContainsString($why, preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');
        self::assertSame(0, self::rows('food'));
        self::assertSame(0, self::rows('meal'));
    }

    /** @return iterable<string, array{callable(array<mixed>): array<mixed>, string}> */
    public static function brokenFiles(): iterable
    {
        yield 'a Food missing a Standard Nutrient' => [static function (array $data): array {
            unset($data['foods'][1]['per100']['fibre']);

            return $data;
        }, 'Standard Nutrient "fibre"'];
        yield 'a Food without Categories' => [static function (array $data): array {
            unset($data['foods'][1]['categories']);

            return $data;
        }, 'Food "Milk": categories must be a list'];
        yield 'a Food with no Categories' => [static function (array $data): array {
            $data['foods'][1]['categories'] = [];

            return $data;
        }, 'Milk needs at least one Food Category'];
        yield 'a Food with an unknown Category' => [static function (array $data): array {
            $data['foods'][1]['categories'] = ['dairy', 'cheese'];

            return $data;
        }, 'Food "Milk": unknown Food Category "cheese"'];
        yield 'two Foods with one name' => [static function (array $data): array {
            $data['foods'][1]['name'] = 'EGG';

            return $data;
        }, 'Two Foods are named "EGG"'];
        yield 'two Measures with one name on a Food' => [static function (array $data): array {
            $data['foods'][0]['measures'][] = ['name' => 'Egg', 'amount' => 60];

            return $data;
        }, 'already has a Measure named "Egg"'];
        yield 'a Measure named after a unit' => [static function (array $data): array {
            $data['foods'][0]['measures'][] = ['name' => 'g', 'amount' => 1];

            return $data;
        }, 'that is a unit'];
        yield 'an Ingredient with an unknown Food' => [static function (array $data): array {
            $data['meals'][0]['ingredients'][1]['food'] = 'Cheese';

            return $data;
        }, 'unknown Food "Cheese"'];
        yield 'an Ingredient with an unknown Measure' => [static function (array $data): array {
            $data['meals'][0]['ingredients'][1]['unit'] = 'egg';

            return $data;
        }, 'Milk has no Measure "egg"'];
        yield 'an Ingredient in another unit' => [static function (array $data): array {
            $data['meals'][0]['ingredients'][1]['unit'] = 'g';

            return $data;
        }, 'Milk has no Measure "g"'];
        yield 'a yield below 1' => [static function (array $data): array {
            $data['meals'][0]['yield'] = 0;

            return $data;
        }, 'at least one serving'];
        yield 'a Meal without Ingredients' => [static function (array $data): array {
            $data['meals'][0]['ingredients'] = [];

            return $data;
        }, 'at least one Ingredient'];
        yield 'a Meal without Preparation steps' => [static function (array $data): array {
            $data['meals'][0]['preparation'] = [];

            return $data;
        }, 'at least one step'];
        yield 'a Meal not shaped like one' => [static function (array $data): array {
            $data['meals'][0]['yield'] = 'two';

            return $data;
        }, 'whole number'];
    }

    public function testRefusesAFileThatIsNotJson(): void
    {
        file_put_contents($this->file, '{');

        $tester = $this->import($this->file);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('not valid JSON', $tester->getDisplay());
    }

    public function testRefusesAMissingFile(): void
    {
        $tester = $this->import('data/nothing.json');

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Cannot read', $tester->getDisplay());
    }
}
