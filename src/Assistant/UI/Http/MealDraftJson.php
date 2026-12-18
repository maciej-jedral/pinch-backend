<?php

declare(strict_types=1);

namespace App\Assistant\UI\Http;

use App\Assistant\Domain\DraftIngredient;
use App\Assistant\Domain\DraftReply;
use App\Assistant\Domain\InvalidMealDraft;
use App\Assistant\Domain\MealDraft;

/** A Meal Draft as JSON, both ways: read from a request with its caps, and a Draft Reply written for the client. */
final class MealDraftJson
{
    public const string SHAPE = 'Send a draft {name, servings, ingredients: [{food, amount, unit}], steps}.';

    /** @throws InvalidMealDraft with a message for people, for a wrong shape or a broken cap */
    public static function read(mixed $draft): MealDraft
    {
        if (!\is_array($draft)) {
            throw new InvalidMealDraft(self::SHAPE);
        }
        $name = $draft['name'] ?? null;
        $servings = $draft['servings'] ?? null;
        $ingredients = $draft['ingredients'] ?? [];
        $steps = $draft['steps'] ?? [];
        if ((null !== $name && !\is_string($name)) || (null !== $servings && !\is_int($servings))
            || !\is_array($ingredients) || !array_is_list($ingredients)
            || !\is_array($steps) || !array_is_list($steps) || array_filter($steps, 'is_string') !== $steps) {
            throw new InvalidMealDraft(self::SHAPE);
        }

        $read = [];
        foreach ($ingredients as $ingredient) {
            $food = \is_array($ingredient) ? ($ingredient['food'] ?? null) : null;
            $amount = \is_array($ingredient) ? ($ingredient['amount'] ?? null) : null;
            $unit = \is_array($ingredient) ? ($ingredient['unit'] ?? null) : null;
            if (!\is_string($food) || (null !== $amount && !\is_int($amount) && !\is_float($amount)) || (null !== $unit && !\is_string($unit))) {
                throw new InvalidMealDraft(self::SHAPE);
            }
            $read[] = new DraftIngredient($food, null === $amount ? null : (float) $amount, $unit);
        }

        /* @var list<string> $steps */
        return new MealDraft($name, $servings, $read, $steps);
    }

    /**
     * @return array{heard: string, message: ?string, draft: array{name: ?string, servings: ?int, ingredients: list<array<string, mixed>>, steps: list<string>}}
     */
    public static function reply(DraftReply $reply): array
    {
        return [
            'heard' => $reply->heard,
            'message' => $reply->message,
            'draft' => [
                'name' => $reply->draft->name,
                'servings' => $reply->draft->servings,
                'ingredients' => array_map(static fn(DraftIngredient $i): array => [
                    'food' => $i->food,
                    'foodId' => $i->foodId,
                    'amount' => $i->amount,
                    'unit' => $i->unit,
                    'measureId' => $i->measureId,
                    'metric' => null === $i->metric ? null : ['amount' => $i->metric->amount, 'unit' => $i->metric->unit],
                ], $reply->draft->ingredients),
                'steps' => $reply->draft->steps,
            ],
        ];
    }
}
