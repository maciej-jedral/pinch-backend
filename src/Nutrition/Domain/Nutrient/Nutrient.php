<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Nutrient;

use Doctrine\ORM\Mapping as ORM;

/** A kind of value reported about a Food, with a unit: Protein (g). */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'nutrient')]
class Nutrient
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 32)]
        private string $code,
        #[ORM\Column(length: 100)]
        private string $name,
        #[ORM\Column(length: 4, enumType: NutrientUnit::class)]
        private NutrientUnit $unit,
        #[ORM\Column(type: 'smallint')]
        private int $position,
    ) {}

    /** Stable identifier: `protein`. */
    public function code(): string
    {
        return $this->code;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function unit(): NutrientUnit
    {
        return $this->unit;
    }

    /** Display order, lowest first. */
    public function position(): int
    {
        return $this->position;
    }
}
