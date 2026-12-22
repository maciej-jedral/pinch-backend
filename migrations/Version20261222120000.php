<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Singular names for the seed Foods that had plural ones, as the domain model asks and as the chef writes
 * them, so an Ingredient finds its Food by name. "Oats" stays: it has no singular. If a Food with the
 * singular name was added meanwhile, the unique index refuses the rename and nothing changes.
 */
final class Version20261222120000 extends AbstractMigration
{
    private const array SINGULAR = [
        'Black beans' => 'Black bean',
        'Blueberries' => 'Blueberry',
        'Canned tomatoes' => 'Canned tomato',
        'Cherry tomatoes' => 'Cherry tomato',
        'Chickpeas' => 'Chickpea',
        'Egg noodles' => 'Egg noodle',
        'Frozen peas' => 'Frozen pea',
        'Kalamata olives' => 'Kalamata olive',
        'Kidney beans' => 'Kidney bean',
        'Mushrooms' => 'Mushroom',
        'Prawns' => 'Prawn',
        'Red lentils' => 'Red lentil',
    ];

    public function getDescription(): string
    {
        return 'Singular names for the seed Foods';
    }

    public function up(Schema $schema): void
    {
        foreach (self::SINGULAR as $plural => $singular) {
            $this->addSql('UPDATE food SET name = ? WHERE LOWER(name) = LOWER(?)', [$singular, $plural]);
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::SINGULAR as $plural => $singular) {
            $this->addSql('UPDATE food SET name = ? WHERE LOWER(name) = LOWER(?)', [$plural, $singular]);
        }
    }
}
