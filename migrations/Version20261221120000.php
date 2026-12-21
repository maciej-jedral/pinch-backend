<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Food Categories (spec 0009): adds `food.categories`, sets them for the 68 seed Foods by name (ignoring
 * case), refuses any other Food by name, then makes the column NOT NULL. One transaction: a refusal changes
 * nothing.
 */
final class Version20261221120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Food Categories, backfilled for the seed Foods';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE food ADD categories JSON DEFAULT NULL');
        $this->addSql(<<<'SQL'
            UPDATE food SET categories = seed.categories::json
            FROM (VALUES
                ('apple', '["plant"]'),
                ('avocado', '["plant"]'),
                ('bacon', '["meat"]'),
                ('banana', '["plant"]'),
                ('basil', '["plant"]'),
                ('beef mince', '["meat"]'),
                ('bell pepper', '["plant"]'),
                ('black beans', '["plant"]'),
                ('blueberries', '["plant"]'),
                ('bread', '["plant"]'),
                ('broccoli', '["plant"]'),
                ('butter', '["dairy"]'),
                ('canned tomatoes', '["plant"]'),
                ('carrot', '["plant"]'),
                ('celery', '["plant"]'),
                ('cheddar', '["dairy"]'),
                ('cherry tomatoes', '["plant"]'),
                ('chicken breast', '["meat"]'),
                ('chickpeas', '["plant"]'),
                ('chorizo', '["meat"]'),
                ('cinnamon', '["plant"]'),
                ('coconut milk', '["plant"]'),
                ('cream', '["dairy"]'),
                ('cucumber', '["plant"]'),
                ('curry paste', '["plant","fish"]'),
                ('egg', '["egg"]'),
                ('egg noodles', '["plant","egg"]'),
                ('feta', '["dairy"]'),
                ('flour', '["plant"]'),
                ('frozen peas', '["plant"]'),
                ('garlic', '["plant"]'),
                ('ginger', '["plant"]'),
                ('greek yogurt', '["dairy"]'),
                ('guanciale', '["meat"]'),
                ('honey', '["honey"]'),
                ('kalamata olives', '["plant"]'),
                ('kidney beans', '["plant"]'),
                ('lemon', '["plant"]'),
                ('lime', '["plant"]'),
                ('mayonnaise', '["plant","egg"]'),
                ('milk', '["dairy"]'),
                ('mozzarella', '["dairy"]'),
                ('mushrooms', '["plant"]'),
                ('oats', '["plant"]'),
                ('olive oil', '["plant"]'),
                ('onion', '["plant"]'),
                ('parmesan', '["dairy"]'),
                ('peanut butter', '["plant"]'),
                ('pecorino', '["dairy"]'),
                ('penne', '["plant"]'),
                ('pesto', '["plant","dairy"]'),
                ('potato', '["plant"]'),
                ('prawns', '["fish"]'),
                ('quinoa', '["plant"]'),
                ('red lentils', '["plant"]'),
                ('rice', '["plant"]'),
                ('romaine lettuce', '["plant"]'),
                ('salmon', '["fish"]'),
                ('soy sauce', '["plant"]'),
                ('spaghetti', '["plant"]'),
                ('spinach', '["plant"]'),
                ('sugar', '["plant"]'),
                ('sweet potato', '["plant"]'),
                ('tofu', '["plant"]'),
                ('tortilla', '["plant"]'),
                ('tuna', '["fish"]'),
                ('vegetable stock', '["plant"]'),
                ('white wine', '["plant"]')
            ) AS seed (name, categories)
            WHERE lower(food.name) = seed.name
            SQL);
        $this->addSql(<<<'SQL'
            DO $$
            DECLARE unknown TEXT;
            BEGIN
                SELECT string_agg(name, ', ' ORDER BY name) INTO unknown FROM food WHERE categories IS NULL;
                IF unknown IS NOT NULL THEN
                    RAISE EXCEPTION 'Foods without Food Categories: %. Set them by hand in this migration.', unknown;
                END IF;
            END
            $$
            SQL);
        $this->addSql('ALTER TABLE food ALTER categories SET NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE food DROP categories');
    }
}
