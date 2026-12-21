<?php

declare(strict_types=1);

namespace App\Nutrition\Application\AddFood;

use App\Nutrition\Application\Adding\AddingLimitReached;
use App\Nutrition\Application\Adding\AddingPolicy;
use App\Nutrition\Application\Adding\Caller;
use App\Nutrition\Application\FoodView;
use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\FoodCategory;
use App\Nutrition\Domain\Food\FoodRepository;
use App\Nutrition\Domain\Nutrient\NutrientRepository;
use App\Nutrition\Domain\Nutrient\Nutrition;
use App\Nutrition\Domain\Nutrient\StandardNutrients;
use App\Nutrition\Domain\RuleViolation;
use App\Platform\Application\IdGenerator;
use App\Platform\Application\Transaction;
use App\Platform\Application\UniqueViolation;

/**
 * Finds a Food by name, or adds it with Nutrient Amounts and Food Categories estimated by the chef: the
 * person adding it gives only the name. An existing name skips the chef; the chef's own name for the Food (singular English) is
 * matched again before storing, so "garlic cloves" or "czosnek" find Garlic.
 */
final class AddFood
{
    public const int MAX_NAME_LENGTH = 80;
    private const int MAX_MEASURES = 3;
    private const float MAX_ENERGY = 900.0;
    private const float MAX_MASS = 100.0;
    private const float ROUNDING = 1e-6;

    public function __construct(
        private readonly FoodRepository $foods,
        private readonly NutrientRepository $nutrients,
        private readonly NutrientEstimator $estimator,
        private readonly AddingPolicy $policy,
        private readonly IdGenerator $ids,
        private readonly Transaction $transaction,
    ) {}

    /**
     * @throws InvalidFoodName      for a blank name or one over MAX_NAME_LENGTH characters
     * @throws AddingLimitReached   when the Caller may not have another Food estimated now
     * @throws NotAFood
     * @throws EstimateRejected     when the estimate breaks a physical bound or a Food rule
     * @throws EstimatorUnavailable
     * @throws EstimatorBusy
     */
    public function __invoke(string $name, Caller $caller): AddedFood
    {
        $name = trim($name);
        if ('' === $name || mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new InvalidFoodName(\sprintf('A Food name has 1 to %d characters.', self::MAX_NAME_LENGTH));
        }

        $existing = $this->foods->byName($name);
        if (null !== $existing) {
            return new AddedFood(FoodView::withNutrition($existing), false);
        }

        if (!$this->policy->allowFoodEstimate($caller)) {
            throw new AddingLimitReached('Too many new Foods from this Caller today.');
        }
        $estimate = $this->estimator->estimate($name) ?? throw new NotAFood(\sprintf('"%s" is not a food.', $name));
        $food = $this->food($estimate);

        try {
            return $this->transaction->run(function () use ($food): AddedFood {
                $existing = $this->foods->byName($food->name());
                if (null !== $existing) {
                    return new AddedFood(FoodView::withNutrition($existing), false);
                }
                $this->foods->add($food);

                return new AddedFood(FoodView::withNutrition($food), true);
            });
        } catch (UniqueViolation $violation) {
            // Another request stored a Food of this name since the check above.
            $existing = $this->foods->byName($food->name()) ?? throw $violation;

            return new AddedFood(FoodView::withNutrition($existing), false);
        }
    }

    /** The estimate as a Food, once it passes the bounds no real food breaks per 100 g, and the Food's own rules. */
    private function food(FoodEstimate $estimate): Food
    {
        $name = trim($estimate->name);
        if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new EstimateRejected(\sprintf('The estimated name "%s…" is too long.', mb_substr($name, 0, 20)));
        }

        $amounts = [];
        foreach (StandardNutrients::CODES as $code) {
            $amount = $estimate->per100[$code] ?? null;
            if (null === $amount || !is_finite($amount) || $amount < 0) {
                throw new EstimateRejected(\sprintf('%s: "%s" is missing or not an amount ≥ 0.', $name, $code));
            }
            $amounts[$code] = $amount;
        }
        if ($amounts['energy'] > self::MAX_ENERGY + self::ROUNDING) {
            throw new EstimateRejected(\sprintf('%s: %s kcal per 100 is more than fat has.', $name, $amounts['energy']));
        }
        if ($amounts['sugar'] > $amounts['carbohydrate'] + self::ROUNDING) {
            throw new EstimateRejected(\sprintf('%s: more sugar than carbohydrate.', $name));
        }
        $mass = $amounts['protein'] + $amounts['carbohydrate'] + $amounts['fat'] + $amounts['fibre'];
        if ($mass > self::MAX_MASS + self::ROUNDING) {
            throw new EstimateRejected(\sprintf('%s: %s g of macronutrients per 100.', $name, $mass));
        }

        $categories = array_map(
            static fn(string $code): FoodCategory => FoodCategory::tryFrom($code)
                ?? throw new EstimateRejected(\sprintf('%s: unknown Food Category "%s".', $name, $code)),
            $estimate->categories,
        );

        $per100 = Nutrition::none();
        foreach ($this->nutrients->all() as $nutrient) {
            if (isset($amounts[$nutrient->code()])) {
                $per100 = $per100->with($nutrient, $amounts[$nutrient->code()]);
            }
        }
        try {
            $food = new Food($this->ids->next(), $name, $estimate->unit, $per100, $categories);
        } catch (RuleViolation $violation) {
            throw new EstimateRejected($violation->getMessage(), previous: $violation);
        }
        // Measures are extras: one the Food refuses (named after a unit, blank, twice, of nothing) is left out.
        $kept = 0;
        foreach ($estimate->measures as $measure) {
            if (self::MAX_MEASURES === $kept) {
                break;
            }
            try {
                $food->addMeasure($this->ids->next(), $measure['name'], $measure['amount']);
                ++$kept;
            } catch (RuleViolation) {
            }
        }

        return $food;
    }
}
