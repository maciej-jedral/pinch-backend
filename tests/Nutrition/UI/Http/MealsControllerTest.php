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
        $this->client->disableReboot(); // keep the rate-limit counters across requests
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
        self::assertSame(['id', 'name', 'diet'], array_keys($list[0]));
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

    public function testGivesEachMealItsDiet(): void
    {
        $list = $this->get('/api/meals');
        self::assertIsArray($list);
        $diets = array_column($list, 'diet', 'name');

        $counts = array_count_values(array_filter($diets));
        ksort($counts);
        self::assertSame(['vegan' => 2, 'vegetarian' => 15], $counts);
        self::assertCount(12, array_filter($diets, static fn(mixed $diet): bool => null === $diet));
        self::assertSame('vegan', $diets['Tomato & garlic pasta']);
        self::assertSame('vegetarian', $diets['Shakshuka']);
        self::assertNull($diets['Red lentil & coconut soup']);
    }

    public function testAMealsDetailGivesItsDiet(): void
    {
        $meal = $this->get('/api/meals/' . $this->carbonaraId());

        self::assertIsArray($meal);
        self::assertArrayHasKey('diet', $meal);
        self::assertNull($meal['diet']);
        self::assertSame(['food', 'amount', 'unit'], array_keys($meal['ingredients'][0]));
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

    /** @return array{int, mixed} the status and the decoded JSON body */
    private function post(mixed $body, string $ip = '203.0.113.7'): array
    {
        $this->client->request('POST', '/api/meals', server: ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $ip], content: (string) json_encode($body));
        $response = $this->client->getResponse();
        self::assertSame('application/json', $response->headers->get('Content-Type'));

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR)];
    }

    /** @return array{string, ?string} the Food's id and its first Measure's id */
    private function food(string $name): array
    {
        $foods = $this->get('/api/foods');
        self::assertIsArray($foods);
        foreach ($foods as $food) {
            self::assertIsArray($food);
            if ($name === $food['name']) {
                self::assertIsString($food['id']);
                self::assertIsArray($food['measures']);
                $measure = $food['measures'][0]['id'] ?? null;
                self::assertTrue(null === $measure || \is_string($measure));

                return [$food['id'], $measure];
            }
        }
        self::fail("No $name in the catalog.");
    }

    /** @return array<string, mixed> */
    private function scrambledEggs(): array
    {
        [$egg, $eggs] = $this->food('Egg');

        return [
            'name' => 'Scrambled eggs',
            'servings' => 1,
            'ingredients' => [
                ['foodId' => $egg, 'amount' => 2, 'measureId' => $eggs],
                ['foodId' => $this->food('Butter')[0], 'amount' => 10.5, 'measureId' => null],
            ],
            'steps' => ['Melt the butter.', 'Stir the eggs in it until just set.'],
        ];
    }

    public function testAnAddedMealIsListedAndShownWithItsNutrition(): void
    {
        [$status, $body] = $this->post($this->scrambledEggs());

        self::assertSame(201, $status);
        self::assertIsArray($body);
        self::assertSame(['id'], array_keys($body));
        $list = $this->get('/api/meals');
        self::assertIsArray($list);
        self::assertContains(['id' => $body['id'], 'name' => 'Scrambled eggs', 'diet' => 'vegetarian'], $list);

        $meal = $this->get('/api/meals/' . $body['id']);
        self::assertResponseIsSuccessful();
        self::assertIsArray($meal);
        self::assertSame(['Melt the butter.', 'Stir the eggs in it until just set.'], $meal['preparation']);
        self::assertEquals([
            ['food' => 'Egg', 'amount' => 2, 'unit' => 'egg'],
            ['food' => 'Butter', 'amount' => 10.5, 'unit' => 'g'],
        ], $meal['ingredients']);
        self::assertEqualsWithDelta(143 + 717 * 0.105, $meal['nutritionPerServing'][0]['amount'], 0.5);
    }

    #[DataProvider('brokenMeals')]
    public function testABrokenMealIsRefusedWithAMessage(\Closure $break, string $message): void
    {
        $list = $this->get('/api/meals');

        [$status, $body] = $this->post($break($this->scrambledEggs()));

        self::assertSame(422, $status);
        self::assertSame(['error' => $message], $body);
        self::assertSame($list, $this->get('/api/meals'));
    }

    /** @return iterable<string, array{\Closure(array<string, mixed>): mixed, string}> */
    public static function brokenMeals(): iterable
    {
        $shape = 'Send a meal as { name, servings, ingredients: [{ foodId, amount, measureId }], steps }.';
        yield 'not an object' => [static fn(): string => 'eggs', $shape];
        yield 'servings as text' => [static fn(array $m): array => ['servings' => '2'] + $m, $shape];
        yield 'a step as a number' => [static fn(array $m): array => ['steps' => [1]] + $m, $shape];
        yield 'an amount as text' => [static fn(array $m): array => ['ingredients' => [['foodId' => 'x', 'amount' => '2', 'measureId' => null]]] + $m, $shape];
        yield 'no name' => [static fn(array $m): array => ['name' => ''] + $m, 'Give the meal a name of up to 120 characters.'];
        yield 'an unknown food' => [
            static fn(array $m): array => ['ingredients' => [['foodId' => '01930000-0000-7000-8000-ffffffffffff', 'amount' => 1, 'measureId' => null]]] + $m,
            'Ingredient 1 is not a food in the catalog.',
        ];
    }

    public function testAMeasureIdMayBeLeftOut(): void
    {
        $meal = $this->scrambledEggs();
        $meal['ingredients'] = [['foodId' => $this->food('Butter')[0], 'amount' => 10]];

        self::assertSame(201, $this->post($meal)[0]);
    }

    public function testTenMealsADayPerIp(): void
    {
        $meal = $this->scrambledEggs();
        foreach (range(1, 10) as $_) {
            self::assertSame(201, $this->post($meal)[0]);
        }

        [$status, $body] = $this->post($meal);

        self::assertSame(429, $status);
        self::assertIsArray($body);
        self::assertIsString($body['error']);
        self::assertSame(201, $this->post($meal, '198.51.100.2')[0]);
    }
}
