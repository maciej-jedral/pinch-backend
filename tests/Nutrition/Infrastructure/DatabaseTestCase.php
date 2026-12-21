<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Infrastructure;

use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\FoodCategory;
use App\Nutrition\Domain\Food\Unit;
use App\Nutrition\Domain\Nutrient\Nutrient;
use App\Nutrition\Domain\Nutrient\Nutrition;
use App\Tests\Nutrition\Domain\Fixtures;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Runs against the migrated test database, emptied of Foods and Meals before each test. */
abstract class DatabaseTestCase extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        self::connection()->executeStatement('TRUNCATE ingredient, meal, nutrient_amount, measure, food');
    }

    protected static function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    protected static function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    /**
     * @param array{float, float, float, float, float, float} $per100     energy, protein, carbohydrate, sugar, fat, fibre
     * @param list<FoodCategory>                               $categories
     */
    protected static function food(string $name, array $per100, Unit $unit = Unit::Gram, array $categories = [FoodCategory::Plant]): Food
    {
        $nutrition = Nutrition::none();
        foreach (['energy', 'protein', 'carbohydrate', 'sugar', 'fat', 'fibre'] as $i => $code) {
            $nutrient = self::entityManager()->find(Nutrient::class, $code);
            self::assertNotNull($nutrient);
            $nutrition = $nutrition->with($nutrient, $per100[$i]);
        }

        return new Food(Fixtures::id(), $name, $unit, $nutrition, $categories);
    }
}
