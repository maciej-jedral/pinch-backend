<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Food;

use App\Nutrition\Domain\Nutrient\Nutrient;
use Doctrine\ORM\Mapping as ORM;

/** How much of one Nutrient a Food has per 100 of its unit. Part of the Food aggregate. */
#[ORM\Entity]
#[ORM\Table(name: 'nutrient_amount')]
class NutrientAmount
{
    /** Decimal string, as stored. */
    #[ORM\Column(type: 'decimal', precision: 10, scale: 3)]
    private string $amount;

    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(inversedBy: 'nutrientAmounts')]
        #[ORM\JoinColumn(nullable: false)]
        private Food $food,
        #[ORM\Id]
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'nutrient_code', referencedColumnName: 'code', nullable: false)]
        private Nutrient $nutrient,
        float $amount,
    ) {
        $this->amount = (string) $amount;
    }

    public function food(): Food
    {
        return $this->food;
    }

    public function nutrient(): Nutrient
    {
        return $this->nutrient;
    }

    public function amount(): float
    {
        return (float) $this->amount;
    }
}
