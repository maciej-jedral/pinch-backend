<?php

declare(strict_types=1);

namespace App\Tests\Assistant\UI\Http;

use App\Assistant\Application\ChefBusy;
use App\Assistant\Application\ChefUnavailable;
use App\Assistant\Domain\DraftIngredient;
use App\Assistant\Domain\DraftReply;
use App\Assistant\Domain\MealDraft;
use App\Assistant\Domain\Metric;
use App\Nutrition\Application\ImportMeals\ImportMeals;
use App\Tests\Assistant\Application\FakeChef;
use App\Tests\Assistant\Application\FakeSpeechToText;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** POST /api/chef/meal-draft with the real Foods, policy and use case, and fakes for Groq. */
final class MealDraftControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private FakeChef $chef;
    private FakeSpeechToText $speech;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $connection = static::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('TRUNCATE ingredient, meal, nutrient_amount, measure, food');
        $import = static::getContainer()->get(ImportMeals::class);
        self::assertInstanceOf(ImportMeals::class, $import);
        $import(json_decode((string) file_get_contents('data/meals.json'), true, flags: \JSON_THROW_ON_ERROR));

        $chef = static::getContainer()->get(FakeChef::class);
        self::assertInstanceOf(FakeChef::class, $chef);
        $this->chef = $chef;
        $speech = static::getContainer()->get(FakeSpeechToText::class);
        self::assertInstanceOf(FakeSpeechToText::class, $speech);
        $this->speech = $speech;
    }

    /** @return array{int, mixed} the status and the decoded JSON body */
    private function ask(mixed $body, string $ip = '203.0.113.7'): array
    {
        $this->client->request('POST', '/api/chef/meal-draft', server: ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $ip], content: (string) json_encode($body));
        $response = $this->client->getResponse();
        self::assertSame('application/json', $response->headers->get('Content-Type'));

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR)];
    }

    /** @return array{id: string, unit: string, measureId: ?string, measure: ?string} */
    private function food(string $name): array
    {
        $connection = static::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $food = $connection->fetchAssociative('SELECT f.id, f.unit, m.id AS "measureId", m.name AS measure FROM food f LEFT JOIN measure m ON m.food_id = f.id WHERE f.name = ? LIMIT 1', [$name]);
        self::assertIsArray($food);

        return [
            'id' => (string) $food['id'],
            'unit' => (string) $food['unit'],
            'measureId' => null === $food['measureId'] ? null : (string) $food['measureId'],
            'measure' => null === $food['measure'] ? null : (string) $food['measure'],
        ];
    }

    /** @return array{name: ?string, servings: ?int, ingredients: list<array<string, mixed>>, steps: list<string>} */
    private static function emptyDraft(): array
    {
        return ['name' => null, 'servings' => null, 'ingredients' => [], 'steps' => []];
    }

    public function testFillsTheDraftAndMatchesItsIngredientsToFoods(): void
    {
        $egg = $this->food('Egg');
        self::assertNotNull($egg['measure']);
        $this->chef->drafted = static fn(string $words): DraftReply => new DraftReply($words, 'Filled in pancakes.', new MealDraft('Pancakes', 2, [
            new DraftIngredient('eggs'),
            new DraftIngredient('egg', 2.0, strtoupper($egg['measure'])),
            new DraftIngredient('Dragon fruit', 1.0, 'piece', new Metric(300.0, 'g')),
        ], ['Whisk.']));

        [$status, $body] = $this->ask(['text' => 'pancakes: 2 eggs, a dragon fruit', 'draft' => self::emptyDraft()]);

        self::assertSame(200, $status);
        self::assertEquals([ // JSON writes 2.0 as 2
            'heard' => 'pancakes: 2 eggs, a dragon fruit',
            'message' => 'Filled in pancakes.',
            'draft' => [
                'name' => 'Pancakes',
                'servings' => 2,
                'ingredients' => [
                    ['food' => 'eggs', 'foodId' => null, 'amount' => null, 'unit' => null, 'measureId' => null, 'metric' => null],
                    ['food' => 'Egg', 'foodId' => $egg['id'], 'amount' => 2.0, 'unit' => $egg['measure'], 'measureId' => $egg['measureId'], 'metric' => null],
                    ['food' => 'Dragon fruit', 'foodId' => null, 'amount' => 1.0, 'unit' => 'piece', 'measureId' => null, 'metric' => ['amount' => 300.0, 'unit' => 'g']],
                ],
                'steps' => ['Whisk.'],
            ],
        ], $body);
    }

    public function testTheChefSeesTheDraftAsSent(): void
    {
        $this->ask(['text' => 'add an apple', 'draft' => [
            'name' => 'Pancakes', 'servings' => 2, 'steps' => ['Whisk.'],
            'ingredients' => [['food' => 'Egg', 'amount' => 2, 'unit' => 'egg'], ['food' => 'Salt', 'amount' => null, 'unit' => null]],
        ]]);

        self::assertEquals(
            [['words' => 'add an apple', 'draft' => new MealDraft('Pancakes', 2, [new DraftIngredient('Egg', 2.0, 'egg'), new DraftIngredient('Salt')], ['Whisk.'])]],
            $this->chef->drafts,
        );
    }

    public function testAudioCarriesTheDraftAsAJsonString(): void
    {
        $this->speech->transcript = 'dwa jajka';
        $path = (string) tempnam(sys_get_temp_dir(), 'ask');
        file_put_contents($path, 'RECORDING');

        $this->client->request('POST', '/api/chef/meal-draft', parameters: [
            'draft' => json_encode(['name' => 'Omelette', 'servings' => null, 'ingredients' => [], 'steps' => []]),
        ], files: ['audio' => new UploadedFile($path, 'ask.webm', 'audio/webm', test: true)]);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame('dwa jajka', $this->chef->drafts[0]['words']);
        self::assertSame('Omelette', $this->chef->drafts[0]['draft']->name);
    }

    public function testSilenceGivesTheDraftBack(): void
    {
        $this->speech->transcript = '';
        $path = (string) tempnam(sys_get_temp_dir(), 'ask');
        file_put_contents($path, 'RECORDING');

        $this->client->request('POST', '/api/chef/meal-draft', parameters: ['draft' => json_encode(self::emptyDraft())], files: [
            'audio' => new UploadedFile($path, 'ask.webm', 'audio/webm', test: true),
        ]);

        self::assertSame(['heard' => '', 'message' => null, 'draft' => self::emptyDraft()], json_decode((string) $this->client->getResponse()->getContent(), true));
        self::assertSame([], $this->chef->drafts);
    }

    public function testAnEmptyDraftTakesARecipeOfFourThousandCharacters(): void
    {
        self::assertSame(200, $this->ask(['text' => str_repeat('ż', 4000), 'draft' => self::emptyDraft()])[0]);
        self::assertSame([400, ['error' => 'Send an audio file or a text of 1 to 4000 characters.']], $this->ask(['text' => str_repeat('ż', 4001), 'draft' => self::emptyDraft()]));
    }

    public function testAFilledDraftTakesAChangeOfThreeHundredCharacters(): void
    {
        $draft = ['name' => 'Pancakes'] + self::emptyDraft();

        self::assertSame(200, $this->ask(['text' => str_repeat('ż', 300), 'draft' => $draft])[0]);
        self::assertSame([400, ['error' => 'Send an audio file or a text of 1 to 300 characters.']], $this->ask(['text' => str_repeat('ż', 301), 'draft' => $draft]));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function badDrafts(): iterable
    {
        $shape = 'Send a draft {name, servings, ingredients: [{food, amount, unit}], steps}.';
        yield 'no draft' => [['text' => 'pancakes'], $shape];
        yield 'not JSON' => ['pancakes', $shape];
        yield 'servings not a number' => [['text' => 'x', 'draft' => ['servings' => 'two']], $shape];
        yield 'an ingredient without a food' => [['text' => 'x', 'draft' => ['ingredients' => [['amount' => 2]]]], $shape];
        yield 'an amount as text' => [['text' => 'x', 'draft' => ['ingredients' => [['food' => 'Egg', 'amount' => '2']]]], $shape];
        yield 'a step not a string' => [['text' => 'x', 'draft' => ['steps' => [1]]], $shape];
        yield 'over 100 servings' => [['text' => 'x', 'draft' => ['servings' => 101]], 'Servings are 1 to 100.'];
        yield 'a name over 120' => [['text' => 'x', 'draft' => ['name' => str_repeat('a', 121)]], 'A name has at most 120 characters.'];
        yield 'over 40 ingredients' => [['text' => 'x', 'draft' => ['ingredients' => array_fill(0, 41, ['food' => 'Egg'])]], 'At most 40 Ingredients.'];
        yield 'over 30 steps' => [['text' => 'x', 'draft' => ['steps' => array_fill(0, 31, 'Stir.')]], 'At most 30 steps.'];
        yield 'an amount of nothing' => [['text' => 'x', 'draft' => ['ingredients' => [['food' => 'Egg', 'amount' => 0]]]], 'An amount is more than 0 and at most 100000.'];
    }

    #[DataProvider('badDrafts')]
    public function testRefusesABadDraft(mixed $body, string $error): void
    {
        self::assertSame([400, ['error' => $error]], $this->ask($body));
        self::assertSame([], $this->chef->drafts);
    }

    public function testSharesTheChefsLimitsWithSearch(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            self::assertSame(200, $this->ask(['text' => 'pancakes', 'draft' => self::emptyDraft()])[0]);
            $this->client->request('POST', '/api/chef', server: ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '203.0.113.7'], content: '{"text":"egg"}');
        }

        self::assertSame([429, ['error' => 'Too many requests to the chef. Try again later.']], $this->ask(['text' => 'pancakes', 'draft' => self::emptyDraft()]));
        self::assertCount(5, $this->chef->drafts);
    }

    public function testGroqRateLimitIsTooManyRequests(): void
    {
        $this->chef->drafted = static fn(): never => throw new ChefBusy('Groq is rate limiting.');

        self::assertSame(429, $this->ask(['text' => 'pancakes', 'draft' => self::emptyDraft()])[0]);
    }

    public function testAnUnavailableChefIsServiceUnavailableWithoutDetail(): void
    {
        $this->chef->drafted = static fn(): never => throw new ChefUnavailable('Groq answered 401 with gsk_secret.');

        self::assertSame([503, ['error' => 'The chef is unavailable.']], $this->ask(['text' => 'pancakes', 'draft' => self::emptyDraft()]));
    }
}
