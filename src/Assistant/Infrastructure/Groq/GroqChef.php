<?php

declare(strict_types=1);

namespace App\Assistant\Infrastructure\Groq;

use App\Assistant\Application\Chef;
use App\Assistant\Application\ChefUnavailable;
use App\Assistant\Domain\ChefReply;
use App\Assistant\Domain\SearchMeals;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The Chef as a Groq chat model that must answer with a tool call. Each tool is one kind of Action;
 * an ability the Chef learns later is one more tool here and one more Action class.
 *
 * Meals are shown to the model as short keys (M1, M2, …) rather than UUIDs, which models copy badly.
 */
final readonly class GroqChef implements Chef
{
    private const string PROMPT = <<<'PROMPT'
        You are the chef of Pinch, a cookbook. A person tells you, in Polish or English, what they would like to eat.

        Choose the Meals below that match the request and call search_meals with their keys, best match first.
        Judge by each Meal's name and its Foods. Understand translations, synonyms and vague wishes
        ("something light", "coś z jajkiem" = something with egg, "makaron" = pasta). Include every Meal that
        fits and leave out those that don't (no breakfasts for a dinner, nothing with meat for a vegetarian).
        If the request is about food but nothing fits, call search_meals with an empty list.
        If the request is not about food or eating at all, call not_about_food.

        Meals (key | name | Foods):
        PROMPT;

    public function __construct(
        private GroqApi $groq,
        #[Autowire('%env(GROQ_CHAT_MODEL)%')]
        private string $model,
    ) {}

    public function ask(string $words, array $meals): ChefReply
    {
        $ids = [];
        $lines = [];
        foreach ($meals as $i => $meal) {
            $key = 'M' . ($i + 1);
            $ids[$key] = $meal->id;
            $lines[] = \sprintf('%s | %s | %s', $key, $meal->name, implode(', ', $meal->foods));
        }

        $answer = $this->groq->post('chat/completions', ['json' => [
            'model' => $this->model,
            'temperature' => 0,
            'tool_choice' => 'required',
            'tools' => self::tools(),
            'messages' => [
                ['role' => 'system', 'content' => self::PROMPT . "\n" . implode("\n", $lines)],
                ['role' => 'user', 'content' => $words],
            ],
        ]]);

        $call = $answer['choices'][0]['message']['tool_calls'][0]['function'] ?? null;
        if (!\is_array($call) || !\is_string($call['name'] ?? null) || !\is_string($call['arguments'] ?? null)) {
            throw new ChefUnavailable('Groq answered without a tool call.');
        }
        $arguments = json_decode($call['arguments'], true);

        return match ($call['name']) {
            'search_meals' => new ChefReply($words, [new SearchMeals(array_map(
                static fn(string $key): string => $ids[$key] ?? $key,
                self::mealKeys($arguments),
            ))]),
            'not_about_food' => new ChefReply($words, []),
            default => throw new ChefUnavailable(\sprintf('Groq called an unknown tool "%s".', $call['name'])),
        };
    }

    /** @return list<string> */
    private static function mealKeys(mixed $arguments): array
    {
        $keys = \is_array($arguments) ? ($arguments['meal_ids'] ?? null) : null;
        if (!\is_array($keys) || !array_is_list($keys) || array_filter($keys, 'is_string') !== $keys) {
            throw new ChefUnavailable('Groq called search_meals without a list of keys.');
        }

        /* @var list<string> $keys */
        return $keys;
    }

    /** @return list<array<string, mixed>> */
    private static function tools(): array
    {
        return [
            ['type' => 'function', 'function' => [
                'name' => 'search_meals',
                'description' => 'Show the person these Meals, best match first. An empty list when nothing fits.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => ['meal_ids' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'Meal keys from the list, such as M3.',
                    ]],
                    'required' => ['meal_ids'],
                ],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'not_about_food',
                'description' => 'The request is not about food or eating.',
                'parameters' => ['type' => 'object', 'properties' => new \stdClass()],
            ]],
        ];
    }
}
