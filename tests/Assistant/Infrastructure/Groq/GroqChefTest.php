<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Infrastructure\Groq;

use App\Assistant\Application\ChefBusy;
use App\Assistant\Application\ChefUnavailable;
use App\Assistant\Application\MealOutline;
use App\Assistant\Application\MealRecipe;
use App\Assistant\Domain\DraftIngredient;
use App\Assistant\Domain\Exchange;
use App\Assistant\Domain\MealDraft;
use App\Assistant\Domain\Metric;
use App\Assistant\Domain\SearchMeals;
use App\Platform\Infrastructure\Groq\GroqApi;
use App\Assistant\Infrastructure\Groq\GroqChef;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GroqChefTest extends TestCase
{
    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $requests = [];

    private function chef(MockResponse $response, string $key = 'gsk_test'): GroqChef
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($response): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return $response;
        });

        return new GroqChef(new GroqApi($client, $key), 'chat-model');
    }

    /** @param array<string, mixed> $arguments */
    private static function toolCall(string $name, array $arguments = []): MockResponse
    {
        return new MockResponse((string) json_encode(['choices' => [['message' => ['role' => 'assistant', 'tool_calls' => [
            ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode((object) $arguments)]],
        ]]]]]));
    }

    /** @return list<MealOutline> */
    private static function meals(): array
    {
        return [
            new MealOutline('id-carbonara', 'Spaghetti carbonara', ['Spaghetti', 'Egg'], null),
            new MealOutline('id-oats', 'Overnight oats', ['Oats', 'Milk'], 'vegetarian'),
            new MealOutline('id-pasta', 'Tomato & garlic pasta', ['Spaghetti', 'Garlic'], 'vegan'),
        ];
    }

    public function testAsksForAToolCallWithTheMealsInTheSystemPrompt(): void
    {
        $this->chef(self::toolCall('not_about_food'))->ask('chcę spaghetti', self::meals());

        self::assertCount(1, $this->requests);
        ['method' => $method, 'url' => $url, 'options' => $options] = $this->requests[0];
        self::assertSame('POST', $method);
        self::assertSame('https://api.groq.com/openai/v1/chat/completions', $url);
        self::assertContains('Authorization: Bearer gsk_test', $options['headers']);
        self::assertIsString($options['body']);
        $body = json_decode($options['body'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('chat-model', $body['model']);
        self::assertSame('required', $body['tool_choice']);
        self::assertSame(['search_meals', 'not_about_food'], array_map(static fn(array $tool): string => $tool['function']['name'], $body['tools']));
        self::assertSame('system', $body['messages'][0]['role']);
        self::assertStringContainsString('(key | name | Diet | Foods)', $body['messages'][0]['content']);
        self::assertStringContainsString('M1 | Spaghetti carbonara | - | Spaghetti, Egg', $body['messages'][0]['content']);
        self::assertStringContainsString('M2 | Overnight oats | vegetarian | Oats, Milk', $body['messages'][0]['content']);
        self::assertStringContainsString('M3 | Tomato & garlic pasta | vegan | Spaghetti, Garlic', $body['messages'][0]['content']);
        self::assertSame(['role' => 'user', 'content' => 'chcę spaghetti'], $body['messages'][1]);
    }

    public function testSearchMealsBecomesASearchMealsActionWithTheMealIds(): void
    {
        $reply = $this->chef(self::toolCall('search_meals', ['meal_ids' => ['M2', 'M1']]))->ask('breakfast', self::meals());

        self::assertSame('breakfast', $reply->heard());
        self::assertEquals([new SearchMeals(['id-oats', 'id-carbonara'])], $reply->actions());
    }

    public function testAnEmptySearchIsASearchForNothing(): void
    {
        $reply = $this->chef(self::toolCall('search_meals', ['meal_ids' => []]))->ask('sushi', self::meals());

        self::assertEquals([new SearchMeals([])], $reply->actions());
    }

    public function testAnUnknownMealKeyIsPassedOnForTheUseCaseToDrop(): void
    {
        $reply = $this->chef(self::toolCall('search_meals', ['meal_ids' => ['M7', 'M1']]))->ask('x', self::meals());

        self::assertEquals([new SearchMeals(['M7', 'id-carbonara'])], $reply->actions());
    }

    public function testNotAboutFoodHasNoActions(): void
    {
        $reply = $this->chef(self::toolCall('not_about_food'))->ask("what's the weather?", self::meals());

        self::assertSame("what's the weather?", $reply->heard());
        self::assertSame([], $reply->actions());
    }

    public function testRateLimitIsBusy(): void
    {
        $this->expectException(ChefBusy::class);
        $this->chef(new MockResponse('{"error":{"message":"Rate limit reached"}}', ['http_code' => 429]))->ask('egg', self::meals());
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function failures(): iterable
    {
        yield 'server error' => [new MockResponse('oops', ['http_code' => 500])];
        yield 'bad key' => [new MockResponse('{"error":{}}', ['http_code' => 401])];
        yield 'network' => [new MockResponse('', ['error' => 'Could not resolve host'])];
        yield 'not JSON' => [new MockResponse('<html>')];
        yield 'no tool call' => [new MockResponse('{"choices":[{"message":{"content":"Hi!"}}]}')];
        yield 'unknown tool' => [self::toolCall('order_pizza')];
        yield 'bad arguments' => [self::toolCall('search_meals', ['meal_ids' => 'M1'])];
    }

    #[DataProvider('failures')]
    public function testAnyOtherFailureIsUnavailable(MockResponse $response): void
    {
        $this->expectException(ChefUnavailable::class);
        $this->chef($response)->ask('egg', self::meals());
    }

    public function testWithoutAKeyItIsUnavailableAndCallsNothing(): void
    {
        try {
            $this->chef(self::toolCall('not_about_food'), key: '')->ask('egg', self::meals());
            self::fail('Expected ChefUnavailable');
        } catch (ChefUnavailable) {
            self::assertSame([], $this->requests);
        }
    }

    /** @param 'vegan'|'vegetarian'|null $diet */
    private static function carbonara(?string $diet = null): MealRecipe
    {
        return new MealRecipe('Spaghetti carbonara', 2, ['200 g Spaghetti', '2 Egg'], ['Boil the pasta.', 'Stir in the eggs off the heat.'], ['Energy: 520 kcal'], $diet);
    }

    /** @param 'vegan'|'vegetarian'|null $diet */
    #[DataProvider('dietLines')]
    public function testAnAnswerSendsTheMealsDiet(?string $diet, string $line): void
    {
        $this->chef(self::toolCall('answer', ['message' => 'No.', 'language' => 'en']))
            ->answer('is this vegan?', self::carbonara($diet), []);

        $body = json_decode((string) $this->requests[0]['options']['body'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertStringContainsString("Serves: 2\n$line\n", $body['messages'][0]['content']);
    }

    /** @return iterable<string, array{'vegan'|'vegetarian'|null, string}> */
    public static function dietLines(): iterable
    {
        yield 'vegan' => ['vegan', 'Diet: vegan'];
        yield 'vegetarian' => ['vegetarian', 'Diet: vegetarian (not vegan)'];
        yield 'none' => [null, 'Diet: neither vegetarian nor vegan'];
    }

    public function testAnAnswerSendsTheRecipeTheConversationAndTheQuestion(): void
    {
        $this->chef(self::toolCall('answer', ['message' => 'Ten minutes.', 'language' => 'en']))
            ->answer('and the pasta?', self::carbonara(), [new Exchange('how many eggs?', 'Two, like the recipe says.')]);

        $body = json_decode((string) $this->requests[0]['options']['body'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('required', $body['tool_choice']);
        self::assertSame(['answer'], array_map(static fn(array $tool): string => $tool['function']['name'], $body['tools']));
        self::assertSame('system', $body['messages'][0]['role']);
        foreach (['Meal: Spaghetti carbonara', 'Serves: 2', '- 200 g Spaghetti', '2. Stir in the eggs off the heat.', '- Energy: 520 kcal'] as $line) {
            self::assertStringContainsString($line, $body['messages'][0]['content']);
        }
        self::assertSame([
            ['role' => 'user', 'content' => 'how many eggs?'],
            ['role' => 'assistant', 'content' => 'Two, like the recipe says.'],
            ['role' => 'user', 'content' => 'and the pasta?'],
        ], \array_slice($body['messages'], 1));
    }

    public function testTheAnswerCallBecomesAMessageInItsLanguage(): void
    {
        $reply = $this->chef(self::toolCall('answer', ['message' => ' Jogurt grecki, byle nie wrzący. ', 'language' => 'pl']))
            ->answer('co zamiast śmietany?', self::carbonara(), []);

        self::assertSame('co zamiast śmietany?', $reply->heard());
        self::assertSame('Jogurt grecki, byle nie wrzący.', $reply->message());
        self::assertSame('pl', $reply->language());
        self::assertSame([], $reply->actions());
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function badAnswers(): iterable
    {
        yield 'no tool call' => [new MockResponse('{"choices":[{"message":{"content":"Hi!"}}]}')];
        yield 'another tool' => [self::toolCall('search_meals', ['meal_ids' => []])];
        yield 'empty message' => [self::toolCall('answer', ['message' => ' ', 'language' => 'en'])];
        yield 'unknown language' => [self::toolCall('answer', ['message' => 'Hallo', 'language' => 'de'])];
        yield 'no language' => [self::toolCall('answer', ['message' => 'Hi'])];
        yield 'server error' => [new MockResponse('oops', ['http_code' => 500])];
    }

    #[DataProvider('badAnswers')]
    public function testAnAnswerWithoutAUsableCallIsUnavailable(MockResponse $response): void
    {
        $this->expectException(ChefUnavailable::class);
        $this->chef($response)->answer('egg?', self::carbonara(), []);
    }

    public function testAnAnswerRateLimitIsBusy(): void
    {
        $this->expectException(ChefBusy::class);
        $this->chef(new MockResponse('{}', ['http_code' => 429]))->answer('egg?', self::carbonara(), []);
    }

    private static function pancakes(): MealDraft
    {
        return new MealDraft('Pancakes', 2, [
            new DraftIngredient('Egg', 2.0, 'egg', foodId: 'f-egg', measureId: 'm-egg'),
            new DraftIngredient('Wheat flour', 200.0, 'g', foodId: 'f-flour'),
            new DraftIngredient('Salt'),
        ], ['Whisk everything.', 'Fry thin.']);
    }

    /** @param array<string, mixed> $arguments */
    private static function drafted(array $arguments): MockResponse
    {
        return self::toolCall('draft', $arguments + ['message' => 'Added an apple.', 'changed' => true]);
    }

    public function testADraftSendsTheFormAsTextAndTheWordsAndRequiresTheDraftTool(): void
    {
        $this->chef(self::drafted(['changed' => false]))->draft('you forgot the apple', self::pancakes());

        $body = json_decode((string) $this->requests[0]['options']['body'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('chat-model', $body['model']);
        self::assertSame(0, $body['temperature']);
        self::assertSame('required', $body['tool_choice']);
        self::assertSame(['draft'], array_map(static fn(array $tool): string => $tool['function']['name'], $body['tools']));
        self::assertSame('system', $body['messages'][0]['role']);
        self::assertStringContainsString(
            '{"name":"Pancakes","servings":2,"ingredients":[{"name":"Egg","quantity":2,"unit":"egg"},{"name":"Wheat flour","quantity":200,"unit":"g"},{"name":"Salt","quantity":null,"unit":null}],"steps":["Whisk everything.","Fry thin."]}',
            $body['messages'][0]['content'],
        );
        self::assertSame(['role' => 'user', 'content' => 'you forgot the apple'], $body['messages'][1]);
    }

    public function testAnEmptyFormIsSaidToBeEmpty(): void
    {
        $this->chef(self::drafted(['changed' => false]))->draft('pancakes: 2 eggs', MealDraft::empty());

        $body = json_decode((string) $this->requests[0]['options']['body'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertStringContainsString('The form is empty.', $body['messages'][0]['content']);
    }

    public function testTheDraftCallBecomesTheDraftWithItsMessage(): void
    {
        $reply = $this->chef(self::drafted([
            'message' => ' Added an apple. ',
            'name' => 'Pancakes',
            'servings' => 2,
            'ingredients' => [
                ['name' => 'Egg', 'quantity' => 2, 'unit' => 'egg', 'metricAmount' => 100, 'metricUnit' => 'g'],
                ['name' => 'Apple', 'quantity' => 1, 'unit' => 'cup', 'metricAmount' => 125.5, 'metricUnit' => 'g'],
                ['name' => 'Salt', 'quantity' => null, 'unit' => null, 'metricAmount' => null, 'metricUnit' => null],
            ],
            'steps' => ['Whisk everything.', 'Fry thin.'],
        ]))->draft('you forgot the apple', self::pancakes());

        self::assertSame('you forgot the apple', $reply->heard);
        self::assertSame('Added an apple.', $reply->message);
        self::assertEquals(new MealDraft('Pancakes', 2, [
            new DraftIngredient('Egg', 2.0, 'egg', new Metric(100.0, 'g')),
            new DraftIngredient('Apple', 1.0, 'cup', new Metric(125.5, 'g')),
            new DraftIngredient('Salt'),
        ], ['Whisk everything.', 'Fry thin.']), $reply->draft);
    }

    public function testUnchangedGivesTheSentDraftBackWithTheMessage(): void
    {
        $reply = $this->chef(self::drafted([
            'changed' => false,
            'message' => 'I can only help with this recipe.',
            'name' => 'Weather',
            'ingredients' => [],
            'steps' => [],
        ]))->draft("what's the weather?", self::pancakes());

        self::assertSame('I can only help with this recipe.', $reply->message);
        self::assertEquals(self::pancakes(), $reply->draft);
    }

    public function testWhatBreaksTheCapsIsLeftBlankOrOut(): void
    {
        $reply = $this->chef(self::drafted([
            'name' => str_repeat('a', 130),
            'servings' => 0,
            'ingredients' => [
                ['name' => '', 'quantity' => 1, 'unit' => 'g'],
                ['name' => 'Egg', 'quantity' => -1, 'unit' => 'egg', 'metricAmount' => 50, 'metricUnit' => 'cup'],
                ...array_fill(0, 45, ['name' => 'Salt', 'quantity' => 1, 'unit' => 'pinch']),
            ],
            'steps' => array_fill(0, 35, 'Stir.'),
        ]))->draft('a long recipe', MealDraft::empty());

        self::assertSame(str_repeat('a', 120), $reply->draft->name);
        self::assertNull($reply->draft->servings);
        self::assertCount(40, $reply->draft->ingredients);
        self::assertEquals(new DraftIngredient('Egg', null, 'egg'), $reply->draft->ingredients[0]);
        self::assertCount(30, $reply->draft->steps);
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function badDrafts(): iterable
    {
        yield 'another tool' => [self::toolCall('answer', ['message' => 'Hi', 'language' => 'en'])];
        yield 'no message' => [self::toolCall('draft', ['changed' => true, 'ingredients' => [], 'steps' => []])];
        yield 'ingredients not a list' => [self::drafted(['ingredients' => 'egg', 'steps' => []])];
    }

    #[DataProvider('badDrafts')]
    public function testADraftWithoutAUsableCallIsUnavailable(MockResponse $response): void
    {
        $this->expectException(ChefUnavailable::class);
        $this->chef($response)->draft('pancakes', MealDraft::empty());
    }

    public function testADraftRateLimitIsBusy(): void
    {
        $this->expectException(ChefBusy::class);
        $this->chef(new MockResponse('{}', ['http_code' => 429]))->draft('pancakes', MealDraft::empty());
    }
}
