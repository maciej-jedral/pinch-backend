<?php

declare(strict_types=1);

namespace App\Nutrition\Application\ImportMeals;

use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\FoodCategory;
use App\Nutrition\Domain\Food\FoodRepository;
use App\Nutrition\Domain\Food\Unit;
use App\Nutrition\Domain\Meal\Meal;
use App\Nutrition\Domain\Meal\MealRepository;
use App\Nutrition\Domain\Meal\Preparation;
use App\Nutrition\Domain\Nutrient\NutrientRepository;
use App\Nutrition\Domain\Nutrient\Nutrition;
use App\Nutrition\Domain\RuleViolation;
use App\Platform\Application\IdGenerator;
use App\Platform\Application\Transaction;

/**
 * Fills a database with no Foods or Meals from fixture data, in one transaction: everything or nothing.
 *
 * The data: `{ foods: [{ name, unit, categories: [<Food Category code>], per100: { <nutrient code>: amount }, measures: [{ name, amount }] }],
 * meals: [{ name, yield, preparation: [steps], ingredients: [{ food, amount, unit }] }] }`, where an
 * Ingredient's unit is the Food's unit or the name of one of its Measures.
 *
 * The aggregates check their own rules; this checks what no single aggregate can see: Food names unique
 * (ignoring case) and every Ingredient's Food and Measure known.
 */
final class ImportMeals
{
    public function __construct(
        private readonly FoodRepository $foods,
        private readonly MealRepository $meals,
        private readonly NutrientRepository $nutrients,
        private readonly IdGenerator $ids,
        private readonly Transaction $transaction,
    ) {}

    /**
     * @return array{foods: int, meals: int} how many were stored
     *
     * @throws ImportRefused
     */
    public function __invoke(mixed $data): array
    {
        return $this->transaction->run(function () use ($data): array {
            if (!$this->foods->isEmpty() || !$this->meals->isEmpty()) {
                throw new ImportRefused('The database already has Foods or Meals: the import only fills an empty one.');
            }
            $data = self::map($data, 'The file');

            $foods = [];
            foreach (self::list($data['foods'] ?? null, 'foods') as $i => $food) {
                $food = $this->food(self::map($food, "foods[$i]"), "foods[$i]");
                $key = mb_strtolower($food->name());
                if (isset($foods[$key])) {
                    throw new ImportRefused(\sprintf('Two Foods are named "%s".', $food->name()));
                }
                $foods[$key] = $food;
                $this->foods->add($food);
            }

            $meals = 0;
            foreach (self::list($data['meals'] ?? null, 'meals') as $i => $meal) {
                $this->meals->add($this->meal(self::map($meal, "meals[$i]"), $foods, "meals[$i]"));
                ++$meals;
            }

            return ['foods' => \count($foods), 'meals' => $meals];
        });
    }

    /** @param array<mixed> $data */
    private function food(array $data, string $at): Food
    {
        $name = self::string($data['name'] ?? null, "$at.name");
        $at = \sprintf('Food "%s"', $name);
        $unit = Unit::tryFrom(self::string($data['unit'] ?? null, "$at: unit"))
            ?? throw new ImportRefused(\sprintf('%s: the unit must be g or ml.', $at));

        $categories = array_map(
            static fn(mixed $code): FoodCategory => FoodCategory::tryFrom(self::string($code, "$at: categories"))
                ?? throw new ImportRefused(\sprintf('%s: unknown Food Category "%s".', $at, $code)),
            self::list($data['categories'] ?? null, "$at: categories"),
        );

        $nutrients = [];
        foreach ($this->nutrients->all() as $nutrient) {
            $nutrients[$nutrient->code()] = $nutrient;
        }
        $per100 = Nutrition::none();
        foreach (self::map($data['per100'] ?? null, "$at: per100") as $code => $amount) {
            $nutrient = $nutrients[$code] ?? throw new ImportRefused(\sprintf('%s: unknown Nutrient "%s".', $at, $code));
            $per100 = $this->rule(fn(): Nutrition => $per100->with($nutrient, self::number($amount, "$at: $code")), $at);
        }

        $food = $this->rule(fn(): Food => new Food($this->ids->next(), $name, $unit, $per100, $categories), $at);
        foreach (self::list($data['measures'] ?? [], "$at: measures") as $i => $measure) {
            $measure = self::map($measure, "$at: measures[$i]");
            $this->rule(fn() => $food->addMeasure(
                $this->ids->next(),
                self::string($measure['name'] ?? null, "$at: measures[$i].name"),
                self::number($measure['amount'] ?? null, "$at: measures[$i].amount"),
            ), $at);
        }

        return $food;
    }

    /**
     * @param array<mixed>        $data
     * @param array<string, Food> $foods by lower-case name
     */
    private function meal(array $data, array $foods, string $at): Meal
    {
        $name = self::string($data['name'] ?? null, "$at.name");
        $at = \sprintf('Meal "%s"', $name);
        $yield = $data['yield'] ?? null;
        if (!\is_int($yield)) {
            throw new ImportRefused(\sprintf('%s: the yield must be a whole number.', $at));
        }
        $steps = array_map(
            static fn(mixed $step): string => self::string($step, "$at: preparation"),
            self::list($data['preparation'] ?? null, "$at: preparation"),
        );

        $ingredients = [];
        foreach (self::list($data['ingredients'] ?? null, "$at: ingredients") as $i => $ingredient) {
            $ingredient = self::map($ingredient, "$at: ingredients[$i]");
            $foodName = self::string($ingredient['food'] ?? null, "$at: ingredients[$i].food");
            $food = $foods[mb_strtolower($foodName)]
                ?? throw new ImportRefused(\sprintf('%s: unknown Food "%s".', $at, $foodName));
            $unit = self::string($ingredient['unit'] ?? null, "$at: ingredients[$i].unit");
            $measure = null;
            if ($unit !== $food->unit()->value) {
                $measure = $food->measureNamed($unit)
                    ?? throw new ImportRefused(\sprintf('%s: %s has no Measure "%s".', $at, $food->name(), $unit));
            }
            $ingredients[] = [
                'id' => $this->ids->next(),
                'food' => $food,
                'amount' => self::number($ingredient['amount'] ?? null, "$at: ingredients[$i].amount"),
                'measure' => $measure,
            ];
        }

        return $this->rule(fn(): Meal => new Meal($this->ids->next(), $name, $yield, $this->rule(
            static fn(): Preparation => new Preparation($steps),
            $at,
        ), $ingredients), $at);
    }

    /**
     * Runs domain code, turning a broken rule into a refusal that says where.
     *
     * @template T
     *
     * @param callable(): T $build
     *
     * @return T
     */
    private function rule(callable $build, string $at): mixed
    {
        try {
            return $build();
        } catch (RuleViolation $violation) {
            throw new ImportRefused(\sprintf('%s: %s', $at, $violation->getMessage()), previous: $violation);
        }
    }

    /** @return array<mixed> */
    private static function map(mixed $value, string $at): array
    {
        return \is_array($value) ? $value : throw new ImportRefused(\sprintf('%s must be an object.', $at));
    }

    /** @return list<mixed> */
    private static function list(mixed $value, string $at): array
    {
        return \is_array($value) && array_is_list($value)
            ? $value
            : throw new ImportRefused(\sprintf('%s must be a list.', $at));
    }

    private static function string(mixed $value, string $at): string
    {
        return \is_string($value) ? $value : throw new ImportRefused(\sprintf('%s must be text.', $at));
    }

    private static function number(mixed $value, string $at): float
    {
        return \is_int($value) || \is_float($value)
            ? (float) $value
            : throw new ImportRefused(\sprintf('%s must be a number.', $at));
    }
}
