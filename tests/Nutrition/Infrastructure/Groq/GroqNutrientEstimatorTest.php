<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Infrastructure\Groq;

use App\Nutrition\Application\AddFood\EstimatorBusy;
use App\Nutrition\Application\AddFood\EstimatorUnavailable;
use App\Nutrition\Application\AddFood\FoodEstimate;
use App\Nutrition\Domain\Food\Unit;
use App\Nutrition\Infrastructure\Groq\GroqNutrientEstimator;
use App\Platform\Infrastructure\Groq\GroqApi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GroqNutrientEstimatorTest extends TestCase
{
    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $requests = [];

    private function estimator(MockResponse $response, string $key = 'gsk_test'): GroqNutrientEstimator
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($response): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return $response;
        });

        return new GroqNutrientEstimator(new GroqApi($client, $key), 'chat-model');
    }

    /** @param array<string, mixed> $arguments */
    private static function toolCall(array $arguments, string $name = 'estimate'): MockResponse
    {
        return new MockResponse((string) json_encode(['choices' => [['message' => ['role' => 'assistant', 'tool_calls' => [
            ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode((object) $arguments)]],
        ]]]]]));
    }

    /** @return array<string, mixed> */
    private static function garlic(): array
    {
        return [
            'isFood' => true,
            'name' => 'Garlic',
            'unit' => 'g',
            'per100' => ['energy' => 149, 'protein' => 6.4, 'carbohydrate' => 33, 'sugar' => 1, 'fat' => 0.5, 'fibre' => 2.1],
            'measures' => [['name' => 'clove', 'amount' => 5], ['name' => 'head', 'amount' => 50]],
            'categories' => ['plant'],
        ];
    }

    public function testAsksForOneEstimateToolCallWithTheName(): void
    {
        $this->estimator(self::toolCall(self::garlic()))->estimate('czosnek');

        self::assertCount(1, $this->requests);
        ['method' => $method, 'url' => $url, 'options' => $options] = $this->requests[0];
        self::assertSame('POST', $method);
        self::assertSame('https://api.groq.com/openai/v1/chat/completions', $url);
        self::assertContains('Authorization: Bearer gsk_test', $options['headers']);
        self::assertIsString($options['body']);
        $body = json_decode($options['body'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('chat-model', $body['model']);
        self::assertSame(0, $body['temperature']);
        self::assertSame('required', $body['tool_choice']);
        self::assertSame(['estimate'], array_map(static fn(array $tool): string => $tool['function']['name'], $body['tools']));
        $parameters = $body['tools'][0]['function']['parameters'];
        self::assertSame(['isFood', 'name', 'unit', 'per100', 'measures', 'categories'], $parameters['required']);
        self::assertSame(
            ['plant', 'dairy', 'egg', 'honey', 'fish', 'meat'],
            $parameters['properties']['categories']['items']['enum'],
        );
        self::assertStringContainsString('pesto', $body['messages'][0]['content']);
        self::assertSame(['energy', 'protein', 'carbohydrate', 'sugar', 'fat', 'fibre'], $parameters['properties']['per100']['required']);
        self::assertSame('system', $body['messages'][0]['role']);
        self::assertStringContainsString('per 100', $body['messages'][0]['content']);
        self::assertSame(['role' => 'user', 'content' => 'czosnek'], $body['messages'][1]);
    }

    public function testAToolCallBecomesAnEstimate(): void
    {
        $estimate = $this->estimator(self::toolCall(self::garlic()))->estimate('czosnek');

        self::assertEquals(new FoodEstimate(
            'Garlic',
            Unit::Gram,
            ['energy' => 149.0, 'protein' => 6.4, 'carbohydrate' => 33.0, 'sugar' => 1.0, 'fat' => 0.5, 'fibre' => 2.1],
            [['name' => 'clove', 'amount' => 5.0], ['name' => 'head', 'amount' => 50.0]],
            ['plant'],
        ), $estimate);
    }

    /** The estimator only checks the shape; AddFood checks the codes. */
    public function testCategoriesPassAsGiven(): void
    {
        $estimate = $this->estimator(self::toolCall(['categories' => ['dairy', 'plant', 'mineral']] + self::garlic()))->estimate('pesto');

        self::assertSame(['dairy', 'plant', 'mineral'], $estimate?->categories);
    }

    public function testMillilitresAndNoMeasures(): void
    {
        $estimate = $this->estimator(self::toolCall(['unit' => 'ml', 'measures' => []] + self::garlic()))->estimate('milk');

        self::assertSame(Unit::Millilitre, $estimate?->unit);
        self::assertSame([], $estimate->measures);
    }

    public function testNotAFoodIsNull(): void
    {
        self::assertNull($this->estimator(self::toolCall(['isFood' => false, 'name' => '', 'unit' => 'g', 'per100' => [], 'measures' => []]))->estimate('my keyboard'));
    }

    public function testWithoutAKeyGroqIsNotCalled(): void
    {
        try {
            $this->estimator(self::toolCall(self::garlic()), '')->estimate('garlic');
            self::fail('Expected EstimatorUnavailable.');
        } catch (EstimatorUnavailable) {
            self::assertSame([], $this->requests);
        }
    }

    public function testRateLimitIsBusy(): void
    {
        $this->expectException(EstimatorBusy::class);
        $this->estimator(new MockResponse('{"error":{"message":"Rate limit reached"}}', ['http_code' => 429]))->estimate('garlic');
    }

    #[DataProvider('failures')]
    public function testFailuresMakeItUnavailable(MockResponse $response): void
    {
        $this->expectException(EstimatorUnavailable::class);
        $this->estimator($response)->estimate('garlic');
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function failures(): iterable
    {
        yield 'server error' => [new MockResponse('oops', ['http_code' => 500])];
        yield 'network' => [new MockResponse('', ['error' => 'Could not resolve host'])];
        yield 'not JSON' => [new MockResponse('<html>')];
        yield 'no tool call' => [new MockResponse('{"choices":[{"message":{"content":"Garlic is a food."}}]}')];
        yield 'unknown tool' => [self::toolCall(self::garlic(), 'search_meals')];
        yield 'unknown unit' => [self::toolCall(['unit' => 'kg'] + self::garlic())];
        yield 'an amount as text' => [self::toolCall(['per100' => ['energy' => '149 kcal'] + self::garlic()['per100']] + self::garlic())];
        yield 'no name' => [self::toolCall(['name' => null] + self::garlic())];
        yield 'measures not a list' => [self::toolCall(['measures' => ['clove' => 5]] + self::garlic())];
        yield 'no categories' => [self::toolCall(array_diff_key(self::garlic(), ['categories' => 0]))];
        yield 'categories not a list' => [self::toolCall(['categories' => ['plant' => true]] + self::garlic())];
        yield 'a category not text' => [self::toolCall(['categories' => [1]] + self::garlic())];
        yield 'a measure without an amount' => [self::toolCall(['measures' => [['name' => 'clove']]] + self::garlic())];
    }
}
