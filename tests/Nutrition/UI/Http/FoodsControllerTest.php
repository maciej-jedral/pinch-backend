<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\UI\Http;

use App\Nutrition\Application\ImportMeals\ImportMeals;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class FoodsControllerTest extends WebTestCase
{
    private KernelBrowser $client;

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
        self::assertSame(['id', 'name', 'unit', 'measures'], array_keys($egg));
        self::assertSame('g', $egg['unit']);
        self::assertSame(['id', 'name', 'amount'], array_keys($egg['measures'][0]));
        self::assertEquals(['egg', 50], [$egg['measures'][0]['name'], $egg['measures'][0]['amount']]);
    }
}
