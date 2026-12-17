<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Food;

use App\Nutrition\Domain\Nutrient\Nutrition;
use App\Nutrition\Domain\Nutrient\StandardNutrients;
use App\Nutrition\Domain\RuleViolation;

/**
 * A catalog item with nutrition per 100 g or 100 ml. The aggregate root of its Measures and Nutrient
 * Amounts.
 */
class Food
{
    /** @var iterable<Measure> */
    private iterable $measures = [];

    /** @var iterable<NutrientAmount> */
    private iterable $nutrientAmounts = [];

    public function __construct(
        private string $id,
        private string $name,
        private Unit $unit,
        Nutrition $per100,
    ) {
        $this->name = trim($name);
        if ('' === $this->name) {
            throw new RuleViolation('A Food needs a name.');
        }
        foreach (StandardNutrients::CODES as $code) {
            if (!$per100->has($code)) {
                throw new RuleViolation(\sprintf('%s does not report the Standard Nutrient "%s".', $this->name, $code));
            }
        }

        $amounts = [];
        foreach ($per100->amounts() as ['nutrient' => $nutrient, 'amount' => $amount]) {
            $amounts[] = new NutrientAmount($this, $nutrient, $amount);
        }
        $this->nutrientAmounts = $amounts;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function unit(): Unit
    {
        return $this->unit;
    }

    public function nutritionPer100(): Nutrition
    {
        $nutrition = Nutrition::none();
        foreach ($this->nutrientAmounts as $nutrientAmount) {
            $nutrition = $nutrition->with($nutrientAmount->nutrient(), $nutrientAmount->amount());
        }

        return $nutrition;
    }

    public function addMeasure(string $id, string $name, float $amount): Measure
    {
        $name = trim($name);
        if ('' === $name) {
            throw new RuleViolation(\sprintf('A Measure of %s needs a name.', $this->name));
        }
        if (null !== Unit::tryFrom(mb_strtolower($name))) {
            throw new RuleViolation(\sprintf('A Measure of %s cannot be named "%s": that is a unit.', $this->name, $name));
        }
        if (null !== $this->measureNamed($name)) {
            throw new RuleViolation(\sprintf('%s already has a Measure named "%s".', $this->name, $name));
        }
        if (!is_finite($amount) || $amount <= 0) {
            throw new RuleViolation(\sprintf('The Measure "%s" of %s needs a positive amount.', $name, $this->name));
        }

        $measure = new Measure($id, $this, $name, $amount);
        $this->measures = [...$this->measures, $measure];

        return $measure;
    }

    /** @return iterable<Measure> */
    public function measures(): iterable
    {
        return $this->measures;
    }

    /** The Measure with this name, ignoring case. */
    public function measureNamed(string $name): ?Measure
    {
        $name = mb_strtolower(trim($name));
        foreach ($this->measures as $measure) {
            if (mb_strtolower($measure->name()) === $name) {
                return $measure;
            }
        }

        return null;
    }
}
