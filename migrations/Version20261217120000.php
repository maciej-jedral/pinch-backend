<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The Nutrition schema: Nutrients, Foods with Measures and Nutrient Amounts, Meals with Ingredients.
 * Hand-written: migrations are the only source of the schema (spec 0004), because the functional unique
 * indexes, the checks and the composite foreign key can't be expressed in Doctrine mapping.
 */
final class Version20261217120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Nutrition schema and the six Standard Nutrients';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE nutrient (
                code VARCHAR(32) PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                unit VARCHAR(4) NOT NULL CONSTRAINT nutrient_unit_check CHECK (unit IN ('kcal', 'g', 'mg', 'µg')),
                position SMALLINT NOT NULL
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE food (
                id UUID PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                unit VARCHAR(2) NOT NULL CONSTRAINT food_unit_check CHECK (unit IN ('g', 'ml'))
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX food_name_unique ON food (lower(name))');

        $this->addSql(<<<'SQL'
            CREATE TABLE measure (
                id UUID PRIMARY KEY,
                food_id UUID NOT NULL REFERENCES food (id) ON DELETE CASCADE,
                name VARCHAR(100) NOT NULL,
                amount NUMERIC(10, 3) NOT NULL CONSTRAINT measure_amount_check CHECK (amount > 0),
                CONSTRAINT measure_id_food_unique UNIQUE (id, food_id)
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX measure_food_name_unique ON measure (food_id, lower(name))');

        $this->addSql(<<<'SQL'
            CREATE TABLE nutrient_amount (
                food_id UUID NOT NULL REFERENCES food (id) ON DELETE CASCADE,
                nutrient_code VARCHAR(32) NOT NULL REFERENCES nutrient (code),
                amount NUMERIC(10, 3) NOT NULL CONSTRAINT nutrient_amount_amount_check CHECK (amount >= 0),
                PRIMARY KEY (food_id, nutrient_code)
            )
            SQL);
        $this->addSql('CREATE INDEX nutrient_amount_nutrient_code_idx ON nutrient_amount (nutrient_code)');

        $this->addSql(<<<'SQL'
            CREATE TABLE meal (
                id UUID PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                yield INTEGER NOT NULL CONSTRAINT meal_yield_check CHECK (yield >= 1),
                preparation JSONB NOT NULL CONSTRAINT meal_preparation_check CHECK (
                    CASE WHEN jsonb_typeof(preparation) = 'array' THEN jsonb_array_length(preparation) >= 1 ELSE false END
                )
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE ingredient (
                id UUID PRIMARY KEY,
                meal_id UUID NOT NULL REFERENCES meal (id) ON DELETE CASCADE,
                position INTEGER NOT NULL,
                food_id UUID NOT NULL REFERENCES food (id),
                measure_id UUID NULL,
                amount NUMERIC(10, 3) NOT NULL CONSTRAINT ingredient_amount_check CHECK (amount > 0),
                CONSTRAINT ingredient_meal_position_unique UNIQUE (meal_id, position) DEFERRABLE INITIALLY DEFERRED,
                CONSTRAINT ingredient_measure_of_food_fk FOREIGN KEY (measure_id, food_id)
                    REFERENCES measure (id, food_id)
            )
            SQL);
        $this->addSql('CREATE INDEX ingredient_food_idx ON ingredient (food_id)');
        $this->addSql('CREATE INDEX ingredient_measure_idx ON ingredient (measure_id, food_id)');

        $this->addSql(<<<'SQL'
            INSERT INTO nutrient (code, name, unit, position) VALUES
                ('energy', 'Energy', 'kcal', 1),
                ('protein', 'Protein', 'g', 2),
                ('carbohydrate', 'Carbohydrate', 'g', 3),
                ('sugar', 'Sugar', 'g', 4),
                ('fat', 'Fat', 'g', 5),
                ('fibre', 'Fibre', 'g', 6)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ingredient');
        $this->addSql('DROP TABLE meal');
        $this->addSql('DROP TABLE nutrient_amount');
        $this->addSql('DROP TABLE measure');
        $this->addSql('DROP TABLE food');
        $this->addSql('DROP TABLE nutrient');
    }
}
