<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Food;

use Doctrine\ORM\Mapping as ORM;

/** A household way of counting a Food, in its unit: 1 egg = 50 g. Part of the Food aggregate. */
#[ORM\Entity]
#[ORM\Table(name: 'measure')]
class Measure
{
    /** Decimal string, as stored. */
    #[ORM\Column(type: 'decimal', precision: 10, scale: 3)]
    private string $amount;

    /** Use Food::addMeasure(). */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'guid')]
        private string $id,
        #[ORM\ManyToOne(inversedBy: 'measures')]
        #[ORM\JoinColumn(nullable: false)]
        private Food $food,
        #[ORM\Column(length: 100)]
        private string $name,
        float $amount,
    ) {
        $this->amount = (string) $amount;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function food(): Food
    {
        return $this->food;
    }

    public function name(): string
    {
        return $this->name;
    }

    /** How much of the Food's unit one of this Measure is. */
    public function amount(): float
    {
        return (float) $this->amount;
    }

    /** 3 egg → 150 g. */
    public function toFoodUnit(float $quantity): float
    {
        return $quantity * $this->amount();
    }
}
