<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use App\Tests\Nutrition\Infrastructure\DatabaseTestCase;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Version\Version;

/**
 * The Food Categories migration (spec 0009 R7), run inside a transaction that is rolled back, on a `food`
 * table as it was before it: without `categories`.
 */
final class FoodCategoriesMigrationTest extends DatabaseTestCase
{
    /** The seed Foods renamed since (Version20261222120000), with their names when this migration ran. */
    private const array NAMES_THEN = [
        'Black bean' => 'Black beans',
        'Blueberry' => 'Blueberries',
        'Canned tomato' => 'Canned tomatoes',
        'Cherry tomato' => 'Cherry tomatoes',
        'Chickpea' => 'Chickpeas',
        'Egg noodle' => 'Egg noodles',
        'Frozen pea' => 'Frozen peas',
        'Kalamata olive' => 'Kalamata olives',
        'Kidney bean' => 'Kidney beans',
        'Mushroom' => 'Mushrooms',
        'Prawn' => 'Prawns',
        'Red lentil' => 'Red lentils',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        self::connection()->beginTransaction();
        self::connection()->executeStatement('ALTER TABLE food DROP categories');
    }

    protected function tearDown(): void
    {
        self::connection()->rollBack();
        parent::tearDown();
    }

    /** @return array<string, list<string>> the seed Foods' Categories by the name they had then */
    private static function seed(): array
    {
        /** @var array{foods: list<array{name: string, categories: list<string>}>} $data */
        $data = json_decode((string) file_get_contents('data/meals.json'), true, flags: \JSON_THROW_ON_ERROR);

        $seed = [];
        foreach ($data['foods'] as $food) {
            $seed[self::NAMES_THEN[$food['name']] ?? $food['name']] = $food['categories'];
        }

        return $seed;
    }

    private static function insertFood(string $name): void
    {
        self::connection()->executeStatement(
            "INSERT INTO food (id, name, unit) VALUES (gen_random_uuid(), ?, 'g')",
            [$name],
        );
    }

    private static function migrate(): void
    {
        $factory = self::getContainer()->get('doctrine.migrations.dependency_factory');
        self::assertInstanceOf(DependencyFactory::class, $factory);
        $migration = $factory->getMigrationRepository()
            ->getMigration(new Version('DoctrineMigrations\Version20261221120000'))
            ->getMigration();
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            self::connection()->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }

    public function testGivesTheSeedFoodsTheirCategoriesIgnoringCase(): void
    {
        foreach (array_keys(self::seed()) as $name) {
            self::insertFood(mb_strtoupper($name));
        }

        self::migrate();

        $stored = [];
        foreach (self::connection()->fetchAllKeyValue('SELECT name, categories FROM food') as $name => $categories) {
            $stored[mb_strtoupper((string) $name)] = json_decode((string) $categories, true);
        }
        $expected = [];
        foreach (self::seed() as $name => $categories) {
            $expected[mb_strtoupper($name)] = $categories;
        }
        ksort($stored);
        ksort($expected);
        self::assertCount(68, $expected);
        self::assertSame($expected, $stored);
        self::assertSame(['plant', 'fish'], $expected['CURRY PASTE']);
        self::assertSame('NO', self::connection()->fetchOne(
            "SELECT is_nullable FROM information_schema.columns WHERE table_name = 'food' AND column_name = 'categories'",
        ));
    }

    public function testStopsOnAFoodOutsideTheSeedNamingIt(): void
    {
        self::insertFood('Egg');
        self::insertFood('Tiramisu');

        try {
            self::migrate();
            self::fail('The migration should stop.');
        } catch (DbalException $exception) {
            self::assertStringContainsString('Foods without Food Categories: Tiramisu.', $exception->getMessage());
        }
    }
}
