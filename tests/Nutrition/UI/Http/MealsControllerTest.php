<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\UI\Http;

use App\Nutrition\Application\ImportMeals\ImportMeals;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MealsControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $connection = static::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('TRUNCATE ingredient, meal, nutrient_amount, measure, food');
        $import = static::getContainer()->get(ImportMeals::class);
        self::assertInstanceOf(ImportMeals::class, $import);
        $import(json_decode((string) file_get_contents('data/meals.json'), true, flags: \JSON_THROW_ON_ERROR));
    }

    /** @return mixed the decoded JSON body */
    private function get(string $path): mixed
    {
        $this->client->request('GET', $path);

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function carbonaraId(): string
    {
        $list = $this->get('/api/meals');
        self::assertIsArray($list);
        foreach ($list as $meal) {
            self::assertIsArray($meal);
            if ('Spaghetti carbonara' === $meal['name']) {
                self::assertIsString($meal['id']);

                return $meal['id'];
            }
        }
        self::fail('No carbonara in the list.');
    }

    public function testListsEveryMealByName(): void
    {
        $list = $this->get('/api/meals');

        self::assertResponseIsSuccessful();
        self::assertIsArray($list);
        self::assertCount(29, $list);
        self::assertSame(['id', 'name'], array_keys($list[0]));
        $names = array_column($list, 'name');
        $sorted = $names;
        usort($sorted, static fn(string $a, string $b): int => strcasecmp($a, $b));
        self::assertSame($sorted, $names);
    }

    public function testGetsOneMealWithItsNutritionAndBreakdown(): void
    {
        $id = $this->carbonaraId();

        $meal = $this->get('/api/meals/' . $id);

        self::assertResponseIsSuccessful();
        self::assertIsArray($meal);
        self::assertSame($id, $meal['id']);
        self::assertSame('Spaghetti carbonara', $meal['name']);
        self::assertSame(2, $meal['yield']);
        self::assertSame('Crisp the guanciale in a dry pan.', $meal['preparation'][0]);
        self::assertEquals(['food' => 'Egg', 'amount' => 3, 'unit' => 'egg'], $meal['ingredients'][2]);
        self::assertEquals(['food' => 'Spaghetti', 'amount' => 200, 'unit' => 'g'], $meal['ingredients'][0]);

        self::assertSame(
            ['Energy', 'Protein', 'Carbohydrate', 'Sugar', 'Fat', 'Fibre'],
            array_column($meal['nutritionPerServing'], 'nutrient'),
        );
        self::assertSame('kcal', $meal['nutritionPerServing'][0]['unit']);
        self::assertEqualsWithDelta(890.5, $meal['nutritionPerServing'][0]['amount'], 1e-9);
        self::assertEqualsWithDelta(33.75, $meal['nutritionPerServing'][1]['amount'], 1e-9);

        $egg = $meal['breakdown'][2];
        self::assertSame('Egg', $egg['food']);
        self::assertSame('g', $egg['unit']);
        self::assertEqualsWithDelta(75, $egg['amountPerServing'], 1e-9);
        self::assertEqualsWithDelta(107.25, $egg['nutrition'][0]['amount'], 1e-9);
        self::assertEqualsWithDelta(9.75, $egg['nutrition'][1]['amount'], 1e-9);
    }

    #[DataProvider('unknownIds')]
    public function testAnUnknownOrMalformedIdIsNotFound(string $id): void
    {
        $body = $this->get('/api/meals/' . $id);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['error' => 'Meal not found'], $body);
    }

    /** @return iterable<string, array{string}> */
    public static function unknownIds(): iterable
    {
        yield 'unknown' => ['01930000-0000-7000-8000-ffffffffffff'];
        yield 'malformed' => ['carbonara'];
        yield 'almost a uuid' => ['01930000-0000-7000-8000-fffffffffffg'];
    }
}
