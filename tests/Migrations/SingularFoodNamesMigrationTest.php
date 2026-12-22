<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use App\Tests\Nutrition\Infrastructure\DatabaseTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Version\Version;

/** The migration that gives the plural seed Foods singular names, run inside a transaction that is rolled back. */
final class SingularFoodNamesMigrationTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::connection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        self::connection()->rollBack();
        parent::tearDown();
    }

    private static function insertFood(string $name): void
    {
        self::connection()->executeStatement(
            "INSERT INTO food (id, name, unit, categories) VALUES (gen_random_uuid(), ?, 'g', '[\"plant\"]')",
            [$name],
        );
    }

    private static function migrate(): void
    {
        $factory = self::getContainer()->get('doctrine.migrations.dependency_factory');
        self::assertInstanceOf(DependencyFactory::class, $factory);
        $migration = $factory->getMigrationRepository()
            ->getMigration(new Version('DoctrineMigrations\Version20261222120000'))
            ->getMigration();
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            self::connection()->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }

    public function testRenamesOnlyThePluralSeedFoods(): void
    {
        foreach (['Mushrooms', 'cherry tomatoes', 'Oats', 'Apple'] as $name) {
            self::insertFood($name);
        }

        self::migrate();

        self::assertEqualsCanonicalizing(
            ['Mushroom', 'Cherry tomato', 'Oats', 'Apple'],
            self::connection()->fetchFirstColumn('SELECT name FROM food'),
        );
    }

    public function testStopsWhenTheSingularFoodExistsAlready(): void
    {
        self::insertFood('Mushrooms');
        self::insertFood('mushroom');

        $this->expectException(UniqueConstraintViolationException::class);

        self::migrate();
    }
}
