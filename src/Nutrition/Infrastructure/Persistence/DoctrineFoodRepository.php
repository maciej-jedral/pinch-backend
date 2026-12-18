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

    public function get(string $id): ?Food
    {
        return $this->entityManager->find(Food::class, $id);
    }

    public function byName(string $name): ?Food
    {
        /* @var ?Food */
        return $this->entityManager->createQuery(
            'SELECT f FROM ' . Food::class . ' f WHERE LOWER(f.name) = LOWER(:name)',
        )->setParameter('name', trim($name))->getOneOrNullResult();
    }

    public function all(): array
    {
        /* @var list<Food> */
        return $this->entityManager->createQuery(
            'SELECT f, m FROM ' . Food::class . ' f LEFT JOIN f.measures m ORDER BY LOWER(f.name), f.id, m.name',
        )->getResult();
    }
}
