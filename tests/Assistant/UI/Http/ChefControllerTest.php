<?php

declare(strict_types=1);

namespace App\Tests\Assistant\UI\Http;

use App\Assistant\Application\ChefBusy;
use App\Assistant\Application\ChefUnavailable;
use App\Assistant\Application\MealOutline;
use App\Assistant\Domain\ChefReply;
use App\Assistant\Domain\SearchMeals;
use App\Nutrition\Application\ImportMeals\ImportMeals;
use App\Tests\Assistant\Application\FakeChef;
use App\Tests\Assistant\Application\FakeSpeechToText;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** The chef's endpoint with the real Meals, policy and use case, and fakes for Groq. */
final class ChefControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private FakeChef $chef;
    private FakeSpeechToText $speech;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot(); // keep the fakes and the rate-limit counters across requests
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
    private function askText(mixed $body, string $ip = '203.0.113.7'): array
    {
        $this->client->request('POST', '/api/chef', server: ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $ip], content: (string) json_encode($body));

        return $this->answer();
    }

    /** @return array{int, mixed} */
    private function askAudio(string $bytes, string $mimeType = 'audio/webm'): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'ask');
        file_put_contents($path, $bytes);
        $this->client->request('POST', '/api/chef', files: ['audio' => new UploadedFile($path, 'ask.webm', $mimeType, test: true)]);

        return $this->answer();
    }

    /** @return array{int, mixed} */
    private function answer(): array
    {
        $response = $this->client->getResponse();
        self::assertSame('application/json', $response->headers->get('Content-Type'));

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR)];
    }

    public function testTextIsAnsweredWithAChefReply(): void
    {
        $this->chef->reply = static function (string $words, array $meals): ChefReply {
            $carbonara = array_values(array_filter($meals, static fn(MealOutline $m): bool => 'Spaghetti carbonara' === $m->name))[0];
            self::assertContains('Egg', $carbonara->foods);

            return new ChefReply($words, [new SearchMeals([$carbonara->id, 'invented'])]);
        };

        [$status, $body] = $this->askText(['text' => '  chcę spaghetti  ']);

        self::assertSame(200, $status);
        self::assertIsArray($body);
        self::assertSame('chcę spaghetti', $body['heard']);
        self::assertNull($body['message']);
        self::assertCount(1, $body['actions']);
        self::assertSame('searchMeals', $body['actions'][0]['type']);
        self::assertCount(1, $body['actions'][0]['mealIds']);
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $body['actions'][0]['mealIds'][0]);
    }

    public function testANonFoodRequestHasNoActions(): void
    {
        $this->chef->reply = static fn(string $words): ChefReply => new ChefReply($words, []);

        self::assertSame([200, ['heard' => "what's the weather?", 'actions' => [], 'message' => null]], $this->askText(['text' => "what's the weather?"]));
    }

    public function testAudioIsTranscribedFirst(): void
    {
        $this->speech->transcript = 'coś z jajkiem';

        [$status, $body] = $this->askAudio('RECORDING', 'audio/mp4');

        self::assertSame(200, $status);
        self::assertIsArray($body);
        self::assertSame('coś z jajkiem', $body['heard']);
        self::assertSame('RECORDING', $this->speech->heard[0]->bytes);
        self::assertSame('audio/mp4', $this->speech->heard[0]->mimeType);
    }

    public function testSilenceIsHeardAsNothing(): void
    {
        $this->speech->transcript = '';

        self::assertSame([200, ['heard' => '', 'actions' => [], 'message' => null]], $this->askAudio('…'));
        self::assertSame([], $this->chef->asked);
    }

    /** @return iterable<string, array{mixed}> */
    public static function badText(): iterable
    {
        yield 'empty' => [['text' => '']];
        yield 'only spaces' => [['text' => '   ']];
        yield 'too long' => [['text' => str_repeat('ż', 201)]];
        yield 'not a string' => [['text' => 42]];
        yield 'no text' => [['words' => 'egg']];
        yield 'a list' => [['egg']];
    }

    #[DataProvider('badText')]
    public function testRefusesBadText(mixed $body): void
    {
        self::assertSame([400, ['error' => 'Send an audio file or a text of 1 to 200 characters.']], $this->askText($body));
        self::assertSame([], $this->chef->asked);
    }

    public function testAcceptsTwoHundredCharacters(): void
    {
        self::assertSame(200, $this->askText(['text' => str_repeat('ż', 200)])[0]);
    }

    public function testRefusesAnythingElse(): void
    {
        $this->client->request('POST', '/api/chef', server: ['CONTENT_TYPE' => 'text/plain'], content: 'egg');
        self::assertSame([400, ['error' => 'Send an audio file or a text of 1 to 200 characters.']], $this->answer());

        $this->client->request('POST', '/api/chef', server: ['CONTENT_TYPE' => 'application/json'], content: '{not json');
        self::assertSame(400, $this->answer()[0]);
    }

    public function testRefusesAudioThatIsNotWebmOrMp4(): void
    {
        self::assertSame([400, ['error' => 'Send an audio file or a text of 1 to 200 characters.']], $this->askAudio('x', 'audio/wav'));
    }

    public function testRefusesAudioOverOneMegabyte(): void
    {
        self::assertSame([413, ['error' => 'The recording is too long.']], $this->askAudio(str_repeat('x', 1024 * 1024 + 1)));
        self::assertSame([], $this->speech->heard);
    }

    public function testRateLimitsEachCaller(): void
    {
        for ($i = 0; $i < 10; ++$i) {
            self::assertSame(200, $this->askText(['text' => 'egg'])[0]);
        }

        self::assertSame([429, ['error' => 'Too many requests to the chef. Try again later.']], $this->askText(['text' => 'egg']));
        self::assertCount(10, $this->chef->asked);
        self::assertSame(200, $this->askText(['text' => 'egg'], ip: '198.51.100.2')[0]);
    }

    public function testGroqRateLimitIsTooManyRequests(): void
    {
        $this->chef->reply = static fn(): never => throw new ChefBusy('Groq is rate limiting.');

        self::assertSame([429, ['error' => 'Too many requests to the chef. Try again later.']], $this->askText(['text' => 'egg']));
    }

    public function testAnUnavailableChefIsServiceUnavailableWithoutDetail(): void
    {
        $this->chef->reply = static fn(): never => throw new ChefUnavailable('Groq answered 401 to chat/completions with gsk_secret.');

        [$status, $body] = $this->askText(['text' => 'egg']);

        self::assertSame([503, ['error' => 'The chef is unavailable.']], [$status, $body]);
        self::assertStringNotContainsString('gsk_', (string) $this->client->getResponse()->getContent());
    }
}
