<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Persistence;

use App\Platform\Application\Transaction;
use App\Platform\Application\UniqueViolation;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineTransaction implements Transaction
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {}

    public function run(callable $work): mixed
    {
        try {
            return $this->entityManager->wrapInTransaction(static fn(): mixed => $work());
        } catch (UniqueConstraintViolationException $e) {
            throw new UniqueViolation($e->getMessage(), previous: $e);
        }
    }
}
