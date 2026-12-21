<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Meal;

use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\FoodCategory;
use App\Nutrition\Domain\Food\Measure;
use App\Nutrition\Domain\Nutrient\Nutrition;
use App\Nutrition\Domain\RuleViolation;
use Doctrine\ORM\Mapping as ORM;

/**
 * A named, reusable thing you eat, made of Ingredients in order, yielding N servings. The aggregate root of
 * its Ingredients.
 */
#[ORM\Entity]
#[ORM\Table(name: 'meal')]
class Meal
{
    /** @var iterable<Ingredient> */
    #[ORM\OneToMany(targetEntity: Ingredient::class, mappedBy: 'meal', cascade: ['persist'])]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private iterable $ingredients;

    /**
     * @param list<array{id: string, food: Food, amount: float, measure?: ?Measure}> $ingredients in order
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'guid')]
        private string $id,
        #[ORM\Column]
        private string $name,
        #[ORM\Column]
        private int $yield,
        #[ORM\Embedded(class: Preparation::class, columnPrefix: false)]
        private Preparation $preparation,
        array $ingredients,
    ) {
        $this->name = trim($name);
        if ('' === $this->name) {
            throw new RuleViolation('A Meal needs a name.');
        }
        if ($yield < 1) {
            throw new RuleViolation(\sprintf('%s must yield at least one serving.', $this->name));
        }
        if ([] === $ingredients) {
            throw new RuleViolation(\sprintf('%s needs at least one Ingredient.', $this->name));
        }

        $list = [];
        foreach ($ingredients as $i => $ingredient) {
            $food = $ingredient['food'];
            $measure = $ingredient['measure'] ?? null;
            if (null !== $measure && $measure->food() !== $food) {
                throw new RuleViolation(\sprintf('%s: "%s" is not a Measure of %s.', $this->name, $measure->name(), $food->name()));
            }
            if (!is_finite($ingredient['amount']) || $ingredient['amount'] <= 0) {
                throw new RuleViolation(\sprintf('%s: %s needs a positive amount.', $this->name, $food->name()));
            }
            $list[] = new Ingredient($ingredient['id'], $this, $i + 1, $food, $ingredient['amount'], $measure);
        }
        $this->ingredients = $list;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    /** How many servings the Meal makes. */
    public function yield(): int
    {
        return $this->yield;
    }

    public function preparation(): Preparation
    {
        return $this->preparation;
    }

    /** @return list<Ingredient> in order */
    public function ingredients(): array
    {
        $ingredients = [...$this->ingredients];
        usort($ingredients, static fn(Ingredient $a, Ingredient $b): int => $a->position() <=> $b->position());

        return $ingredients;
    }

    /** Vegan when every Food is only Plant; otherwise vegetarian when no Food is Meat or Fish; otherwise none. */
    public function diet(): ?Diet
    {
        $categories = [];
        foreach ($this->ingredients as $ingredient) {
            foreach ($ingredient->food()->categories() as $category) {
                $categories[$category->value] = $category;
            }
        }

        if ([FoodCategory::Plant->value] === array_keys($categories)) {
            return Diet::Vegan;
        }
        if (isset($categories[FoodCategory::Meat->value]) || isset($categories[FoodCategory::Fish->value])) {
            return null;
        }

        return Diet::Vegetarian;
    }

    public function nutritionPerServing(): Nutrition
    {
        $total = Nutrition::none();
        foreach ($this->ingredients() as $ingredient) {
            $total = $total->add($ingredient->nutrition());
        }

        return $total->scale(1 / $this->yield);
    }

    /**
     * Each Ingredient's share of one serving: its quantity in the Food's unit and its nutrition. The shares
     * sum to the nutrition per serving.
     *
     * @return list<array{ingredient: Ingredient, amountPerServing: float, nutrition: Nutrition}>
     */
    public function breakdownPerServing(): array
    {
        return array_map(fn(Ingredient $ingredient): array => [
            'ingredient' => $ingredient,
            'amountPerServing' => $ingredient->amountInFoodUnit() / $this->yield,
            'nutrition' => $ingredient->nutrition()->scale(1 / $this->yield),
        ], $this->ingredients());
    }
}
