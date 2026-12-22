<?php

declare(strict_types=1);

namespace App\Nutrition\Infrastructure\Groq;

use App\Nutrition\Application\AddFood\EstimatorBusy;
use App\Nutrition\Application\AddFood\EstimatorUnavailable;
use App\Nutrition\Application\AddFood\FoodEstimate;
use App\Nutrition\Application\AddFood\NutrientEstimator;
use App\Nutrition\Domain\Food\FoodCategory;
use App\Nutrition\Domain\Food\Unit;
use App\Nutrition\Domain\Nutrient\StandardNutrients;
use App\Platform\Infrastructure\Groq\GroqApi;
use App\Platform\Infrastructure\Groq\GroqBusy;
use App\Platform\Infrastructure\Groq\GroqUnavailable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The chef's chat model estimating a Food's nutrition and Food Categories from its name, answering with one tool call. This
 * only checks the answer's shape; AddFood checks whether the numbers are possible.
 */
final readonly class GroqNutrientEstimator implements NutrientEstimator
{
    private const string PROMPT = <<<'PROMPT'
        You keep the Food catalog of Pinch, a cookbook. A person names a Food to add, in any language.
        Always answer by calling the estimate tool.

        If the name is not something people eat or drink (an object, a person, a place, nonsense), call estimate
        with isFood false and empty values. A dish bought or eaten as one thing (pierogi, hummus) is a food.

        Otherwise call estimate with isFood true and:
        - name: the Food's common name in English, singular, capitalised like a sentence ("Garlic", "Olive oil",
          "Egg", "Chickpea"), without amounts, brands or pieces ("garlic cloves" is Garlic). Oats are
          always "Oats", never "Oat".
        - unit: "ml" for liquids people pour (milk, oil, juice, stock), otherwise "g".
        - per100: typical values per 100 g or 100 ml of the raw or as-sold Food, as on a nutrition label:
          energy in kcal; protein, carbohydrate, sugar, fat and fibre in grams, as on a European label:
          carbohydrate does not include fibre, and sugar is part of carbohydrate.
        - measures: up to three household ways people count this Food, each with how many grams or millilitres
          one of them is ("clove" = 5, "tbsp" = 15, "cup" = 240). Never "g" or "ml". An empty list when none fit.
        - categories: what the Food is made of, as usually sold, each at most once:
          "plant" (vegetables, fruit, grains, pulses, nuts, seeds, oils, herbs, spices, mushrooms, sugar, salt),
          "dairy" (milk and anything made from it: butter, cream, cheese, yogurt), "egg", "honey",
          "fish" (fish and seafood: prawns, mussels, squid, fish sauce, anchovy) or "meat" (any animal's
          flesh or fat, poultry, ham, sausage, gelatine, stock made from meat).
          A mixture has every one in it: pesto is plant and dairy, mayonnaise is plant and egg, Thai curry paste
          with shrimp paste is plant and fish, pierogi with cheese are plant, dairy and egg. Name what the usual
          version has, not what it might have.
        PROMPT;

    public function __construct(
        private GroqApi $groq,
        #[Autowire('%env(GROQ_CHAT_MODEL)%')]
        private string $model,
    ) {}

    public function estimate(string $name): ?FoodEstimate
    {
        try {
            $answer = $this->groq->post('chat/completions', ['json' => [
                'model' => $this->model,
                'temperature' => 0,
                'tool_choice' => 'required',
                'tools' => [self::tool()],
                'messages' => [
                    ['role' => 'system', 'content' => self::PROMPT],
                    ['role' => 'user', 'content' => $name],
                ],
            ]]);
        } catch (GroqBusy $e) {
            throw new EstimatorBusy($e->getMessage(), previous: $e);
        } catch (GroqUnavailable $e) {
            throw new EstimatorUnavailable($e->getMessage(), previous: $e);
        }

        $call = $answer['choices'][0]['message']['tool_calls'][0]['function'] ?? null;
        if (!\is_array($call) || 'estimate' !== ($call['name'] ?? null) || !\is_string($call['arguments'] ?? null)) {
            throw new EstimatorUnavailable('Groq answered without an estimate call.');
        }
        $arguments = json_decode($call['arguments'], true);
        if (!\is_array($arguments) || !\is_bool($arguments['isFood'] ?? null)) {
            throw new EstimatorUnavailable('Groq called estimate without isFood.');
        }
        if (!$arguments['isFood']) {
            return null;
        }

        return new FoodEstimate(
            \is_string($arguments['name'] ?? null) ? $arguments['name'] : throw new EstimatorUnavailable('Groq estimated without a name.'),
            Unit::tryFrom(\is_string($arguments['unit'] ?? null) ? $arguments['unit'] : '') ?? throw new EstimatorUnavailable('Groq estimated without a unit of g or ml.'),
            self::per100($arguments['per100'] ?? null),
            self::measures($arguments['measures'] ?? null),
            self::categories($arguments['categories'] ?? null),
        );
    }

    /** @return list<string> as given; AddFood checks the codes */
    private static function categories(mixed $categories): array
    {
        if (!\is_array($categories) || !array_is_list($categories)) {
            throw new EstimatorUnavailable('Groq estimated without a list of categories.');
        }

        return array_map(
            static fn(mixed $code): string => \is_string($code) ? $code : throw new EstimatorUnavailable('Groq estimated a category that is not text.'),
            $categories,
        );
    }

    /** @return array<string, float> */
    private static function per100(mixed $per100): array
    {
        if (!\is_array($per100)) {
            throw new EstimatorUnavailable('Groq estimated without per100.');
        }
        $amounts = [];
        foreach (StandardNutrients::CODES as $code) {
            $amount = $per100[$code] ?? null;
            if (!\is_int($amount) && !\is_float($amount)) {
                throw new EstimatorUnavailable(\sprintf('Groq estimated "%s" without a number.', $code));
            }
            $amounts[$code] = (float) $amount;
        }

        return $amounts;
    }

    /** @return list<array{name: string, amount: float}> */
    private static function measures(mixed $measures): array
    {
        if (!\is_array($measures) || !array_is_list($measures)) {
            throw new EstimatorUnavailable('Groq estimated without a list of measures.');
        }

        return array_map(static function (mixed $measure): array {
            $name = \is_array($measure) ? ($measure['name'] ?? null) : null;
            $amount = \is_array($measure) ? ($measure['amount'] ?? null) : null;
            if (!\is_string($name) || (!\is_int($amount) && !\is_float($amount))) {
                throw new EstimatorUnavailable('Groq estimated a measure without a name and an amount.');
            }

            return ['name' => $name, 'amount' => (float) $amount];
        }, $measures);
    }

    /** @return array<string, mixed> */
    private static function tool(): array
    {
        $number = ['type' => 'number', 'minimum' => 0];

        return ['type' => 'function', 'function' => [
            'name' => 'estimate',
            'description' => 'The Food named, with typical nutrition per 100 g or 100 ml; isFood false when it is not a food.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'isFood' => ['type' => 'boolean'],
                    'name' => ['type' => 'string', 'description' => 'Common English name, singular; but Oats, never Oat.'],
                    'unit' => ['type' => 'string', 'enum' => ['g', 'ml']],
                    'per100' => [
                        'type' => 'object',
                        'properties' => array_fill_keys(StandardNutrients::CODES, $number),
                        'required' => StandardNutrients::CODES,
                    ],
                    'measures' => [
                        'type' => 'array',
                        'maxItems' => 3,
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'name' => ['type' => 'string', 'description' => 'Such as clove, tbsp, cup; never g or ml.'],
                                'amount' => ['type' => 'number', 'description' => 'Grams or millilitres in one.'],
                            ],
                            'required' => ['name', 'amount'],
                        ],
                    ],
                    'categories' => [
                        'type' => 'array',
                        'description' => 'What the Food is made of; a mixture has several.',
                        'items' => ['type' => 'string', 'enum' => array_map(static fn(FoodCategory $category): string => $category->value, FoodCategory::cases())],
                    ],
                ],
                'required' => ['isFood', 'name', 'unit', 'per100', 'measures', 'categories'],
            ],
        ]];
    }
}
