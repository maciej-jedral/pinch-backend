<?php

declare(strict_types=1);

namespace App\Nutrition\Infrastructure\Persistence;

use App\Nutrition\Domain\Nutrient\Nutrient;
use App\Nutrition\Domain\Nutrient\NutrientRepository;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineNutrientRepository implements NutrientRepository
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {}

    public function all(): array
    {
        return $this->entityManager->getRepository(Nutrient::class)->findBy([], ['position' => 'ASC']);
    }
}
