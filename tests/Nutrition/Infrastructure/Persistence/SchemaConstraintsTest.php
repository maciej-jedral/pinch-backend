<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Infrastructure\Persistence;

use App\Tests\Nutrition\Infrastructure\DatabaseTestCase;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/** R6: the database refuses what the domain refuses, even when the domain is bypassed. */
final class SchemaConstraintsTest extends DatabaseTestCase
{
    private const string EGG = '01930000-0000-7000-8000-00000000000a';
    private const string PASTA = '01930000-0000-7000-8000-00000000000b';
    private const string EGG_MEASURE = '01930000-0000-7000-8000-00000000000c';
    private const string MEAL = '01930000-0000-7000-8000-00000000000d';

    protected function setUp(): void
    {
        parent::setUp();
        $sql = self::connection();
        $sql->executeStatement("INSERT INTO food (id, name, unit, categories) VALUES ('" . self::EGG . "', 'Egg', 'g', '[\"egg\"]'), ('" . self::PASTA . "', 'Pasta', 'g', '[\"plant\"]')");
        $sql->executeStatement("INSERT INTO measure (id, food_id, name, amount) VALUES ('" . self::EGG_MEASURE . "', '" . self::EGG . "', 'egg', 50)");
        $sql->executeStatement("INSERT INTO meal (id, name, yield, preparation) VALUES ('" . self::MEAL . "', 'Omelette', 1, '[\"Whisk.\"]')");
    }

    private function insertIngredient(string $food, ?string $measure, int $position = 1): void
    {
        self::connection()->insert('ingredient', [
            'id' => \sprintf('01930000-0000-7000-8000-1000000000%02d', $position),
            'meal_id' => self::MEAL,
            'position' => $position,
            'food_id' => $food,
            'measure_id' => $measure,
            'amount' => 3,
        ]);
    }

    public function testRefusesTwoFoodsWhoseNamesDifferOnlyInCase(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);

        self::connection()->executeStatement("INSERT INTO food (id, name, unit, categories) VALUES ('01930000-0000-7000-8000-0000000000ff', 'EGG', 'g', '[\"egg\"]')");
    }

    public function testRefusesTwoMeasuresOfAFoodWhoseNamesDifferOnlyInCase(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);

        self::connection()->executeStatement("INSERT INTO measure (id, food_id, name, amount) VALUES ('01930000-0000-7000-8000-0000000000ff', '" . self::EGG . "', 'Egg', 60)");
    }

    public function testAllowsTheSameMeasureNameOnAnotherFood(): void
    {
        self::connection()->executeStatement("INSERT INTO measure (id, food_id, name, amount) VALUES ('01930000-0000-7000-8000-0000000000ff', '" . self::PASTA . "', 'egg', 60)");

        self::assertSame(2, (int) self::connection()->fetchOne('SELECT count(*) FROM measure'));
    }

    public function testRefusesAnIngredientInAnotherFoodsMeasure(): void
    {
        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->insertIngredient(self::PASTA, self::EGG_MEASURE);
    }

    public function testAcceptsAnIngredientInItsOwnFoodsMeasureOrInNone(): void
    {
        $this->insertIngredient(self::EGG, self::EGG_MEASURE, 1);
        $this->insertIngredient(self::PASTA, null, 2);

        self::assertSame(2, (int) self::connection()->fetchOne('SELECT count(*) FROM ingredient'));
    }

    public function testRefusesAnEmptyPreparation(): void
    {
        $this->expectCheckViolation();

        self::connection()->executeStatement("INSERT INTO meal (id, name, yield, preparation) VALUES ('01930000-0000-7000-8000-0000000000ff', 'Nothing', 1, '[]')");
    }

    public function testRefusesAPreparationThatIsNotAList(): void
    {
        $this->expectCheckViolation();

        self::connection()->executeStatement("INSERT INTO meal (id, name, yield, preparation) VALUES ('01930000-0000-7000-8000-0000000000ff', 'Nothing', 1, '\"Whisk.\"')");
    }

    public function testRefusesAYieldBelowOne(): void
    {
        $this->expectCheckViolation();

        self::connection()->executeStatement("INSERT INTO meal (id, name, yield, preparation) VALUES ('01930000-0000-7000-8000-0000000000ff', 'Nothing', 0, '[\"Whisk.\"]')");
    }

    public function testRefusesAMeasureWithoutAPositiveAmount(): void
    {
        $this->expectCheckViolation();

        self::connection()->executeStatement("INSERT INTO measure (id, food_id, name, amount) VALUES ('01930000-0000-7000-8000-0000000000ff', '" . self::EGG . "', 'dozen', 0)");
    }

    public function testRefusesDeletingAFoodInUse(): void
    {
        $this->insertIngredient(self::PASTA, null);

        $this->expectException(ForeignKeyConstraintViolationException::class);

        self::connection()->executeStatement("DELETE FROM food WHERE id = '" . self::PASTA . "'");
    }

    public function testRefusesDeletingAMeasureInUseEvenWithItsFood(): void
    {
        $this->insertIngredient(self::EGG, self::EGG_MEASURE);

        $this->expectException(ForeignKeyConstraintViolationException::class);

        self::connection()->executeStatement("DELETE FROM food WHERE id = '" . self::EGG . "'");
    }

    public function testDeletesAFoodNotInUseWithItsMeasures(): void
    {
        self::connection()->executeStatement("DELETE FROM food WHERE id = '" . self::EGG . "'");

        self::assertSame(0, (int) self::connection()->fetchOne('SELECT count(*) FROM measure'));
    }

    public function testRefusesDeletingANutrientInUse(): void
    {
        self::connection()->executeStatement("INSERT INTO nutrient_amount (food_id, nutrient_code, amount) VALUES ('" . self::EGG . "', 'protein', 13)");

        $this->expectException(ForeignKeyConstraintViolationException::class);

        self::connection()->executeStatement("DELETE FROM nutrient WHERE code = 'protein'");
    }

    private function expectCheckViolation(): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessage('23514'); // check_violation
    }
}
