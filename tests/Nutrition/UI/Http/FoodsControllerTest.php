<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\UI\Http;

use App\Nutrition\Application\AddFood\EstimatorBusy;
use App\Nutrition\Application\AddFood\EstimatorUnavailable;
use App\Nutrition\Application\AddFood\FoodEstimate;
use App\Nutrition\Application\ImportMeals\ImportMeals;
use App\Nutrition\Domain\Food\Unit;
use App\Tests\Nutrition\Application\Fakes\FakeNutrientEstimator;
use PHPUnit\Framework\Attributes\DataProvider;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class FoodsControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private FakeNutrientEstimator $estimator;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot(); // keep the fake estimator and the rate-limit counters across requests
        $connection = static::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('TRUNCATE ingredient, meal, nutrient_amount, measure, food');
        $import = static::getContainer()->get(ImportMeals::class);
        self::assertInstanceOf(ImportMeals::class, $import);
        $import(json_decode((string) file_get_contents('data/meals.json'), true, flags: \JSON_THROW_ON_ERROR));

        $estimator = static::getContainer()->get(FakeNutrientEstimator::class);
        self::assertInstanceOf(FakeNutrientEstimator::class, $estimator);
        $this->estimator = $estimator;
        $this->estimator->estimate = static fn(): FoodEstimate => FakeNutrientEstimator::estimateNamed('Fennel'); // not in the fixture
    }

    /** @return array{int, mixed} the status and the decoded JSON body */
    private function request(string $method, string $path, mixed $body = null, string $ip = '203.0.113.7'): array
    {
        $this->client->request($method, $path, server: ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $ip], content: null === $body ? null : (string) json_encode($body));
        $response = $this->client->getResponse();
        self::assertSame('application/json', $response->headers->get('Content-Type'));

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR)];
    }

    public function testListsTheCatalogByName(): void
    {
        [$status, $list] = $this->request('GET', '/api/foods');

        self::assertSame(200, $status);
        self::assertIsArray($list);
        self::assertCount(68, $list);
        $names = array_column($list, 'name');
        $sorted = $names;
        usort($sorted, static fn(string $a, string $b): int => strcasecmp($a, $b));
        self::assertSame($sorted, $names);
        $egg = $list[array_search('Egg', $names, true)];
        self::assertSame(['id', 'name', 'unit', 'categories', 'measures'], array_keys($egg));
        self::assertSame('g', $egg['unit']);
        self::assertSame(['egg'], $egg['categories']);
        self::assertSame(['plant', 'dairy'], $list[array_search('Pesto', $names, true)]['categories']);
        self::assertSame(['id', 'name', 'amount'], array_keys($egg['measures'][0]));
        self::assertEquals(['egg', 50], [$egg['measures'][0]['name'], $egg['measures'][0]['amount']]);
    }

    public function testAFoodInTheCatalogIsReturnedWithItsNutrition(): void
    {
        [$status, $food] = $this->request('POST', '/api/foods', ['name' => ' egg ']);

        self::assertSame(200, $status);
        self::assertIsArray($food);
        self::assertSame(['id', 'name', 'unit', 'categories', 'measures', 'per100'], array_keys($food));
        self::assertSame('Egg', $food['name']);
        self::assertSame(['egg'], $food['categories']);
        self::assertEquals(['energy' => 143, 'protein' => 13, 'carbohydrate' => 0.7, 'sugar' => 0.4, 'fat' => 9.5, 'fibre' => 0], $food['per100']);
        self::assertSame([], $this->estimator->asked);
    }

    public function testANewFoodIsEstimatedStoredAndListed(): void
    {
        [$status, $food] = $this->request('POST', '/api/foods', ['name' => 'fenkuł', 'per100' => ['energy' => 1]]);

        self::assertSame(201, $status);
        self::assertIsArray($food);
        self::assertSame(['fenkuł'], $this->estimator->asked);
        self::assertSame('Fennel', $food['name']);
        self::assertEquals(149, $food['per100']['energy']); // what the chef estimated, not what was sent
        self::assertSame(['clove', 'head'], array_column($food['measures'], 'name'));

        [, $list] = $this->request('GET', '/api/foods');
        self::assertIsArray($list);
        self::assertContains($food['id'], array_column($list, 'id'));
    }

    public function testTheChefsNameFindsAFoodInTheCatalog(): void
    {
        $this->estimator->estimate = static fn(): FoodEstimate => FakeNutrientEstimator::estimateNamed('egg');

        [$status, $food] = $this->request('POST', '/api/foods', ['name' => 'jajko']);

        self::assertSame(200, $status);
        self::assertIsArray($food);
        self::assertSame('Egg', $food['name']);
        [, $list] = $this->request('GET', '/api/foods');
        self::assertIsArray($list);
        self::assertCount(68, $list);
    }

    public function testSomethingThatIsNotAFoodIsRefused(): void
    {
        $this->estimator->estimate = static fn(): ?FoodEstimate => null;

        self::assertSame([422, ['error' => 'notFood']], $this->request('POST', '/api/foods', ['name' => 'my keyboard']));
    }

    #[DataProvider('badRequests')]
    public function testANameOfOneToEightyCharactersIsRequired(mixed $body): void
    {
        [$status, $answer] = $this->request('POST', '/api/foods', $body);

        self::assertSame(422, $status);
        self::assertIsArray($answer);
        self::assertSame('A food name has 1 to 80 characters.', $answer['error']);
        self::assertSame([], $this->estimator->asked);
    }

    /** @return iterable<string, array{mixed}> */
    public static function badRequests(): iterable
    {
        yield 'no name' => [['food' => 'egg']];
        yield 'blank' => [['name' => '  ']];
        yield 'too long' => [['name' => str_repeat('a', 81)]];
        yield 'not text' => [['name' => 7]];
        yield 'not an object' => ['egg'];
    }

    public function testAnImpossibleEstimateIsNotStored(): void
    {
        $this->estimator->estimate = static fn(): FoodEstimate => new FoodEstimate('Fennel', Unit::Gram, [
            'energy' => 2000.0, 'protein' => 6.4, 'carbohydrate' => 33.0, 'sugar' => 1.0, 'fat' => 0.5, 'fibre' => 2.1,
        ], [], ['plant']);

        [$status, $answer] = $this->request('POST', '/api/foods', ['name' => 'fennel']);

        self::assertSame(503, $status);
        self::assertSame(['error' => 'The chef could not estimate this food.'], $answer);
    }

    public function testAnUnavailableChefIs503WithoutItsReason(): void
    {
        $this->estimator->estimate = static fn(): never => throw new EstimatorUnavailable('Groq answered 500: secret');

        self::assertSame([503, ['error' => 'The chef is unavailable.']], $this->request('POST', '/api/foods', ['name' => 'fennel']));
    }

    public function testABusyChefIs429(): void
    {
        $this->estimator->estimate = static fn(): never => throw new EstimatorBusy('Groq is rate limiting.');

        [$status] = $this->request('POST', '/api/foods', ['name' => 'fennel']);

        self::assertSame(429, $status);
    }

    public function testTenEstimatesADayPerIp(): void
    {
        foreach (range(1, 10) as $i) {
            [$status] = $this->request('POST', '/api/foods', ['name' => "food $i"]);
            self::assertSame(201, $status);
            $this->estimator->estimate = static fn(string $name): FoodEstimate => FakeNutrientEstimator::estimateNamed('Fennel ' . $name);
        }

        [$status, $answer] = $this->request('POST', '/api/foods', ['name' => 'food 11']);
        self::assertSame(429, $status);
        self::assertIsArray($answer);
        self::assertIsString($answer['error']);

        self::assertSame(200, $this->request('POST', '/api/foods', ['name' => 'egg'])[0]); // no estimate, not counted
        self::assertSame(201, $this->request('POST', '/api/foods', ['name' => 'food 11'], '198.51.100.2')[0]);
    }
}
