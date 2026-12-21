<?php

declare(strict_types=1);

namespace App\Nutrition\Application\GetMeal;

use App\Nutrition\Domain\Meal\MealRepository;
use App\Nutrition\Domain\Nutrient\Nutrition;
use App\Nutrition\Domain\Nutrient\StandardNutrients;

/**
 * One Meal with its calculated nutrition per serving and the per-Ingredient breakdown, ready to show.
 *
 * @phpstan-type NutritionView list<array{nutrient: string, unit: string, amount: float}>
 * @phpstan-type MealView array{
 *     id: string,
 *     name: string,
 *     yield: int,
 *     diet: 'vegan'|'vegetarian'|null,
 *     preparation: list<string>,
 *     ingredients: list<array{food: string, amount: float, unit: string}>,
 *     nutritionPerServing: NutritionView,
 *     breakdown: list<array{food: string, amountPerServing: float, unit: string, nutrition: NutritionView}>,
 * }
 */
final class GetMeal
{
    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(
        private readonly MealRepository $meals,
    ) {}

    /**
     * @return MealView
     *
     * @throws MealNotFound for an unknown id, or one that isn't a UUID
     */
    public function __invoke(string $id): array
    {
        $meal = 1 === preg_match(self::UUID, $id) ? $this->meals->get($id) : null;
        if (null === $meal) {
            throw new MealNotFound(\sprintf('No Meal has the id "%s".', $id));
        }

        $ingredients = [];
        foreach ($meal->ingredients() as $ingredient) {
            $ingredients[] = [
                'food' => $ingredient->food()->name(),
                'amount' => $ingredient->amount(),
                'unit' => $ingredient->measure()?->name() ?? $ingredient->food()->unit()->value,
            ];
        }

        $breakdown = [];
        foreach ($meal->breakdownPerServing() as $share) {
            $breakdown[] = [
                'food' => $share['ingredient']->food()->name(),
                'amountPerServing' => $share['amountPerServing'],
                'unit' => $share['ingredient']->food()->unit()->value,
                'nutrition' => self::standard($share['nutrition']),
            ];
        }

        return [
            'id' => $meal->id(),
            'name' => $meal->name(),
            'yield' => $meal->yield(),
            'diet' => $meal->diet()?->value,
            'preparation' => $meal->preparation()->steps(),
            'ingredients' => $ingredients,
            'nutritionPerServing' => self::standard($meal->nutritionPerServing()),
            'breakdown' => $breakdown,
        ];
    }

    /** @return NutritionView the Standard Nutrients only, in their order */
    private static function standard(Nutrition $nutrition): array
    {
        $view = [];
        foreach ($nutrition->amounts() as ['nutrient' => $nutrient, 'amount' => $amount]) {
            if (\in_array($nutrient->code(), StandardNutrients::CODES, true)) {
                $view[] = ['nutrient' => $nutrient->name(), 'unit' => $nutrient->unit()->value, 'amount' => $amount];
            }
        }

        return $view;
    }
}
