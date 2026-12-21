<?php

declare(strict_types=1);

namespace App\Nutrition\Infrastructure\Persistence;

use App\Nutrition\Domain\Meal\Meal;
use App\Nutrition\Domain\Meal\MealRepository;
use Doctrine\ORM\EntityManagerInterface;

/** Stores on the next flush: run changes through the Transaction. */
final class DoctrineMealRepository implements MealRepository
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {}

    public function add(Meal $meal): void
    {
        $this->entityManager->persist($meal);
    }

    public function isEmpty(): bool
    {
        return null === $this->entityManager->getRepository(Meal::class)->findOneBy([]);
    }

    public function get(string $id): ?Meal
    {
        return $this->entityManager->find(Meal::class, $id);
    }

    public function all(): array
    {
        /* @var list<Meal> */
        return $this->entityManager->createQuery(
            'SELECT m, i, f FROM ' . Meal::class . ' m JOIN m.ingredients i JOIN i.food f ORDER BY LOWER(m.name), m.id',
        )->getResult();
    }
}
