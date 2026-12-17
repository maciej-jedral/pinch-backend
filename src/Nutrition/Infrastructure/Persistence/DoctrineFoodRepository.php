<?php

declare(strict_types=1);

namespace App\Nutrition\Infrastructure\Persistence;

use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\FoodRepository;
use Doctrine\ORM\EntityManagerInterface;

/** Stores on the next flush: run changes through the Transaction. */
final class DoctrineFoodRepository implements FoodRepository
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {}

    public function add(Food $food): void
    {
        $this->entityManager->persist($food);
    }

    public function isEmpty(): bool
    {
        return null === $this->entityManager->getRepository(Food::class)->findOneBy([]);
    }
}
