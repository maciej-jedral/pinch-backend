<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Food;

use App\Nutrition\Domain\Nutrient\Nutrition;
use App\Nutrition\Domain\Nutrient\StandardNutrients;
use App\Nutrition\Domain\RuleViolation;
use Doctrine\ORM\Mapping as ORM;

/**
 * A catalog item with nutrition per 100 g or 100 ml and its Food Categories. The aggregate root of its
 * Measures and Nutrient Amounts.
 */
#[ORM\Entity]
#[ORM\Table(name: 'food')]
class Food
{
    /** @var iterable<Measure> */
    #[ORM\OneToMany(targetEntity: Measure::class, mappedBy: 'food', cascade: ['persist'])]
    #[ORM\OrderBy(['name' => 'ASC'])]
    private iterable $measures = [];

    /** @var iterable<NutrientAmount> */
    #[ORM\OneToMany(targetEntity: NutrientAmount::class, mappedBy: 'food', cascade: ['persist'])]
    private iterable $nutrientAmounts = [];

    /** @var list<string> FoodCategory codes, in category order */
    #[ORM\Column(type: 'json')]
    private array $categories;

    /**
     * @param list<FoodCategory>                                    $categories at least one, each at most once
     * @param list<array{id: string, name: string, amount: float}> $measures
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'guid')]
        private string $id,
        #[ORM\Column]
        private string $name,
        #[ORM\Column(length: 2, enumType: Unit::class)]
        private Unit $unit,
        Nutrition $per100,
        array $categories,
        array $measures = [],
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

        if ([] === $categories) {
            throw new RuleViolation(\sprintf('%s needs at least one Food Category.', $this->name));
        }
        $codes = array_map(static fn(FoodCategory $category): string => $category->value, $categories);
        if (\count(array_unique($codes)) !== \count($codes)) {
            throw new RuleViolation(\sprintf('%s has a Food Category more than once.', $this->name));
        }
        $this->categories = array_values(array_filter(
            array_map(static fn(FoodCategory $category): string => $category->value, FoodCategory::cases()),
            static fn(string $code): bool => \in_array($code, $codes, true),
        ));

        $amounts = [];
        foreach ($per100->amounts() as ['nutrient' => $nutrient, 'amount' => $amount]) {
            $amounts[] = new NutrientAmount($this, $nutrient, $amount);
        }
        $this->nutrientAmounts = $amounts;

        foreach ($measures as $measure) {
            $this->addMeasure($measure['id'], $measure['name'], $measure['amount']);
        }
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

    /** @return list<FoodCategory> in category order */
    public function categories(): array
    {
        return array_map(static fn(string $code): FoodCategory => FoodCategory::from($code), $this->categories);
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
