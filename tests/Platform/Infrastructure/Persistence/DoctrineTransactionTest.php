<?php

declare(strict_types=1);

namespace App\Tests\Platform\Infrastructure\Persistence;

use App\Nutrition\Infrastructure\Persistence\DoctrineFoodRepository;
use App\Platform\Application\UniqueViolation;
use App\Platform\Infrastructure\Persistence\DoctrineTransaction;
use App\Tests\Nutrition\Infrastructure\DatabaseTestCase;

final class DoctrineTransactionTest extends DatabaseTestCase
{
    public function testABrokenUniqueIndexIsAUniqueViolationAndStoresNothing(): void
    {
        $foods = new DoctrineFoodRepository(self::entityManager());

        try {
            (new DoctrineTransaction(self::entityManager()))->run(static function () use ($foods): void {
                $foods->add(self::food('Garlic', [149, 6.4, 33, 1, 0.5, 2.1]));
                $foods->add(self::food('garlic', [149, 6.4, 33, 1, 0.5, 2.1]));
            });
            self::fail('Expected UniqueViolation.');
        } catch (UniqueViolation) {
            self::assertSame(0, self::connection()->fetchOne('SELECT count(*) FROM food'));
        }
    }

    /** AddFood's race recovery: after a UniqueViolation the Food stored meanwhile can still be read. */
    public function testTheFoodThatBrokeTheIndexCanBeReadAfterwards(): void
    {
        $foods = new DoctrineFoodRepository(self::entityManager());
        $stored = self::food('Garlic', [149, 6.4, 33, 1, 0.5, 2.1]);
        $foods->add($stored);
        self::entityManager()->flush();
        self::entityManager()->clear();

        try {
            (new DoctrineTransaction(self::entityManager()))->run(static function () use ($foods): void {
                $foods->add(self::food('garlic', [149, 6.4, 33, 1, 0.5, 2.1]));
            });
            self::fail('Expected UniqueViolation.');
        } catch (UniqueViolation $violation) {
            self::assertStringContainsString('food_name_unique', $violation->getMessage());
        }

        self::assertSame($stored->id(), $foods->byName('garlic')?->id());
    }
}
