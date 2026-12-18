<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Application;

use App\Assistant\Application\Audio;
use App\Assistant\Application\ChefBusy;
use App\Assistant\Application\DraftMeal;
use App\Assistant\Application\FoodMatch;
use App\Assistant\Domain\DraftIngredient;
use App\Assistant\Domain\DraftReply;
use App\Assistant\Domain\MealDraft;
use App\Assistant\Domain\Metric;
use PHPUnit\Framework\TestCase;

final class DraftMealTest extends TestCase
{
    private FakeSpeechToText $speech;
    private FakeChef $chef;
    private FakeFoodCatalog $foods;
    private DraftMeal $draftMeal;

    protected function setUp(): void
    {
        $this->speech = new FakeSpeechToText();
        $this->chef = new FakeChef();
        $this->foods = new FakeFoodCatalog([
            new FoodMatch('f-egg', 'Egg', 'g', ['m-egg' => 'egg']),
            new FoodMatch('f-milk', 'Milk', 'ml', ['m-glass' => 'glass']),
        ]);
        $this->draftMeal = new DraftMeal($this->speech, $this->chef, $this->foods);
    }

    /** @param list<DraftIngredient> $ingredients */
    private function chefDrafts(array $ingredients, string $message = 'Filled in pancakes.'): void
    {
        $this->chef->drafted = static fn(string $words): DraftReply => new DraftReply($words, $message, new MealDraft('Pancakes', 2, $ingredients, ['Whisk.']));
    }

    /** @return list<DraftIngredient> */
    private function draftedIngredients(string $ask = 'pancakes'): array
    {
        return ($this->draftMeal)($ask, MealDraft::empty())->draft->ingredients;
    }

    public function testAsksTheChefWithTheTrimmedWordsAndTheDraft(): void
    {
        $draft = new MealDraft('Pancakes', null, [], []);
        $this->chefDrafts([]);

        $reply = ($this->draftMeal)('  for 4 people ', $draft);

        self::assertSame('for 4 people', $reply->heard);
        self::assertSame('Filled in pancakes.', $reply->message);
        self::assertSame([['words' => 'for 4 people', 'draft' => $draft]], $this->chef->drafts);
    }

    public function testTranscribesAudio(): void
    {
        $this->speech->transcript = ' dwa jajka ';
        $audio = new Audio('…', 'audio/webm');

        $reply = ($this->draftMeal)($audio, MealDraft::empty());

        self::assertSame([$audio], $this->speech->heard);
        self::assertSame('dwa jajka', $reply->heard);
    }

    public function testSilenceGivesTheDraftBackWithoutTheChef(): void
    {
        $this->speech->transcript = ' ';
        $draft = new MealDraft('Pancakes', 2, [new DraftIngredient('Egg', 2.0, 'egg')], []);

        $reply = ($this->draftMeal)(new Audio('…', 'audio/mp4'), $draft);

        self::assertSame('', $reply->heard);
        self::assertNull($reply->message);
        self::assertSame($draft, $reply->draft);
        self::assertSame([], $this->chef->drafts);
    }

    public function testARefusalGivesTheDraftBackWithItsMessage(): void
    {
        $draft = new MealDraft('Pancakes', 2, [], ['Whisk.']);
        $this->chef->drafted = static fn(string $words, MealDraft $sent): DraftReply => new DraftReply($words, 'I can only help with this recipe.', $sent);

        $reply = ($this->draftMeal)("what's the weather?", $draft);

        self::assertSame('I can only help with this recipe.', $reply->message);
        self::assertEquals($draft, $reply->draft);
    }

    public function testMatchesIngredientsToFoodsByNameIgnoringCase(): void
    {
        $this->chefDrafts([new DraftIngredient(' eGG', 120.0, 'g'), new DraftIngredient('milk', 1.0, 'cup', new Metric(240.0, 'ml'))]);

        self::assertEquals([
            new DraftIngredient('Egg', 120.0, 'g', foodId: 'f-egg'),
            new DraftIngredient('Milk', 240.0, 'ml', foodId: 'f-milk'),
        ], $this->draftedIngredients());
        self::assertSame([['eGG', 'milk']], $this->foods->asked);
    }

    public function testAMeasureByNameAndAMetricInTheWrongUnitDropped(): void
    {
        $this->chefDrafts([new DraftIngredient('Egg', 2.0, 'Egg', new Metric(100.0, 'g')), new DraftIngredient('Milk', 1.0, 'cup', new Metric(250.0, 'g'))]);

        self::assertEquals([
            new DraftIngredient('Egg', 2.0, 'egg', foodId: 'f-egg', measureId: 'm-egg'),
            new DraftIngredient('Milk', null, 'ml', foodId: 'f-milk'),
        ], $this->draftedIngredients());
    }

    public function testAnUnmatchedIngredientIsKeptAsTheChefGaveIt(): void
    {
        $apple = new DraftIngredient('Apple', 1.0, 'apple', new Metric(180.0, 'g'));
        $this->chefDrafts([$apple]);

        self::assertEquals([$apple], $this->draftedIngredients());
    }

    public function testLetsBusyThrough(): void
    {
        $this->chef->drafted = static fn(): never => throw new ChefBusy('rate limited');

        $this->expectException(ChefBusy::class);
        ($this->draftMeal)('pancakes', MealDraft::empty());
    }
}
