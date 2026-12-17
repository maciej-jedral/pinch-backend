<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Meal;

use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\Measure;
use App\Nutrition\Domain\Nutrient\Nutrition;
use Doctrine\ORM\Mapping as ORM;

/** A Food in a quantity, as part of a Meal. The quantity is in the Food's unit, or in one of its Measures. */
#[ORM\Entity]
#[ORM\Table(name: 'ingredient')]
class Ingredient
{
    /** Decimal string, as stored. */
    #[ORM\Column(type: 'decimal', precision: 10, scale: 3)]
    private string $amount;

    /** Use the Meal's constructor. */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'guid')]
        private string $id,
        #[ORM\ManyToOne(inversedBy: 'ingredients')]
        #[ORM\JoinColumn(nullable: false)]
        private Meal $meal,
        #[ORM\Column]
        private int $position,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Food $food,
        float $amount,
        #[ORM\ManyToOne]
        private ?Measure $measure,
    ) {
        $this->amount = (string) $amount;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function meal(): Meal
    {
        return $this->meal;
    }

    /** 1 for the first Ingredient. */
    public function position(): int
    {
        return $this->position;
    }

    public function food(): Food
    {
        return $this->food;
    }

    /** The quantity as given: 3 (egg), or 200 (g) when there is no Measure. */
    public function amount(): float
    {
        return (float) $this->amount;
    }

    public function measure(): ?Measure
    {
        return $this->measure;
    }

    public function amountInFoodUnit(): float
    {
        return null === $this->measure ? $this->amount() : $this->measure->toFoodUnit($this->amount());
    }

    public function nutrition(): Nutrition
    {
        return $this->food->nutritionPer100()->scale($this->amountInFoodUnit() / 100);
    }
}
