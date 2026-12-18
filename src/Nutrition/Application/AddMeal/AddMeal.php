<?php

declare(strict_types=1);

namespace App\Nutrition\Application\AddMeal;

use App\Nutrition\Application\Adding\AddingLimitReached;
use App\Nutrition\Application\Adding\AddingPolicy;
use App\Nutrition\Application\Adding\Caller;
use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\FoodRepository;
use App\Nutrition\Domain\Food\Measure;
use App\Nutrition\Domain\Meal\Meal;
use App\Nutrition\Domain\Meal\MealRepository;
use App\Nutrition\Domain\Meal\Preparation;
use App\Nutrition\Domain\RuleViolation;
use App\Platform\Application\IdGenerator;
use App\Platform\Application\Transaction;

/**
 * Adds a Meal a person wrote, made of Foods from the catalog. Checks the caps that keep one request
 * reasonable; the Meal checks its own rules. Only a valid Meal counts towards the AddingPolicy.
 */
final class AddMeal
{
    public const int MAX_NAME_LENGTH = 120;
    public const int MAX_SERVINGS = 100;
    public const int MAX_INGREDIENTS = 40;
    public const int MAX_STEPS = 30;
    public const int MAX_STEP_LENGTH = 1000;
    public const float MAX_AMOUNT = 100000.0;
    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(
        private readonly FoodRepository $foods,
        private readonly MealRepository $meals,
        private readonly AddingPolicy $policy,
        private readonly IdGenerator $ids,
        private readonly Transaction $transaction,
    ) {}

    /**
     * @return string the new Meal's id
     *
     * @throws AddingLimitReached when the Caller may not add another Meal now
     * @throws InvalidMeal
     */
    public function __invoke(NewMeal $new, Caller $caller): string
    {
        self::checkCaps($new);

        return $this->transaction->run(function () use ($new, $caller): string {
            $ingredients = [];
            foreach ($new->ingredients as $i => $ingredient) {
                $food = 1 === preg_match(self::UUID, $ingredient->foodId) ? $this->foods->get($ingredient->foodId) : null;
                if (null === $food) {
                    throw new InvalidMeal(\sprintf('Ingredient %d is not a food in the catalog.', $i + 1));
                }
                if (!($ingredient->amount > 0 && $ingredient->amount <= self::MAX_AMOUNT)) {
                    throw new InvalidMeal(\sprintf('%s needs an amount above 0 and up to %d.', $food->name(), self::MAX_AMOUNT));
                }
                $ingredients[] = [
                    'id' => $this->ids->next(),
                    'food' => $food,
                    'amount' => $ingredient->amount,
                    'measure' => null === $ingredient->measureId ? null : self::measure($food, $ingredient->measureId),
                ];
            }

            try {
                $meal = new Meal($this->ids->next(), $new->name, $new->servings, new Preparation($new->steps), $ingredients);
            } catch (RuleViolation $violation) {
                throw new InvalidMeal($violation->getMessage(), previous: $violation);
            }
            // Only a Meal that would be stored counts towards the limit.
            if (!$this->policy->allowMeal($caller)) {
                throw new AddingLimitReached('Too many Meals from this Caller today.');
            }
            $this->meals->add($meal);

            return $meal->id();
        });
    }

    private static function checkCaps(NewMeal $new): void
    {
        $name = mb_strlen(trim($new->name));
        if ($name < 1 || $name > self::MAX_NAME_LENGTH) {
            throw new InvalidMeal(\sprintf('Give the meal a name of up to %d characters.', self::MAX_NAME_LENGTH));
        }
        if ($new->servings < 1 || $new->servings > self::MAX_SERVINGS) {
            throw new InvalidMeal(\sprintf('Servings must be a whole number from 1 to %d.', self::MAX_SERVINGS));
        }
        $ingredients = \count($new->ingredients);
        if ($ingredients < 1 || $ingredients > self::MAX_INGREDIENTS) {
            throw new InvalidMeal(\sprintf('Add 1 to %d ingredients.', self::MAX_INGREDIENTS));
        }
        $steps = \count($new->steps);
        if ($steps < 1 || $steps > self::MAX_STEPS) {
            throw new InvalidMeal(\sprintf('Add 1 to %d steps.', self::MAX_STEPS));
        }
        foreach ($new->steps as $i => $step) {
            $length = mb_strlen(trim($step));
            if ($length < 1 || $length > self::MAX_STEP_LENGTH) {
                throw new InvalidMeal(\sprintf('Step %d needs 1 to %d characters.', $i + 1, self::MAX_STEP_LENGTH));
            }
        }
    }

    private static function measure(Food $food, string $id): Measure
    {
        foreach ($food->measures() as $measure) {
            if ($measure->id() === $id) {
                return $measure;
            }
        }

        throw new InvalidMeal(\sprintf('%s cannot be measured that way.', $food->name()));
    }
}
