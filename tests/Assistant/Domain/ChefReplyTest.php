<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Domain;

use App\Assistant\Domain\Action;
use App\Assistant\Domain\ChefReply;
use App\Assistant\Domain\Exchange;
use App\Assistant\Domain\SearchMeals;
use PHPUnit\Framework\TestCase;

final class ChefReplyTest extends TestCase
{
    public function testHoldsWhatWasHeardAndItsActions(): void
    {
        $search = new SearchMeals(['m1', 'm2']);
        $reply = new ChefReply('chcę spaghetti', [$search]);

        self::assertSame('chcę spaghetti', $reply->heard());
        self::assertSame([$search], $reply->actions());
    }

    public function testSearchMealsKeepsItsOrderAndNamesEachMealOnce(): void
    {
        self::assertSame(['m2', 'm1'], (new SearchMeals(['m2', 'm1', 'm2']))->mealIds());
    }

    public function testKeepingMealsDropsMealsThatDoNotExistAndKeepsTheOrder(): void
    {
        $reply = new ChefReply('egg', [new SearchMeals(['m3', 'invented', 'm1'])]);

        $kept = $reply->keepingMeals(['m1', 'm2', 'm3']);

        self::assertEquals([new SearchMeals(['m3', 'm1'])], $kept->actions());
        self::assertSame('egg', $kept->heard());
    }

    public function testKeepingMealsLeavesOtherActionsAlone(): void
    {
        $other = new class implements Action {};
        $reply = new ChefReply('hi', [$other]);

        self::assertSame([$other], $reply->keepingMeals([])->actions());
    }

    public function testNothingHeardHasNoActions(): void
    {
        $reply = ChefReply::nothingHeard();

        self::assertSame('', $reply->heard());
        self::assertSame([], $reply->actions());
        self::assertNull($reply->message());
        self::assertNull($reply->language());
    }

    public function testASearchHasNoMessage(): void
    {
        $reply = new ChefReply('egg', [new SearchMeals(['m1'])]);

        self::assertNull($reply->message());
        self::assertNull($reply->language());
    }

    public function testAnAnswerHasAMessageInALanguageAndNoActions(): void
    {
        $reply = ChefReply::answer('co zamiast śmietany?', 'Jogurt grecki, tylko nie gotuj go.', 'pl');

        self::assertSame('co zamiast śmietany?', $reply->heard());
        self::assertSame([], $reply->actions());
        self::assertSame('Jogurt grecki, tylko nie gotuj go.', $reply->message());
        self::assertSame('pl', $reply->language());
    }

    public function testAnExchangeHoldsWhatWasHeardAndTheAnswer(): void
    {
        $exchange = new Exchange('how long?', 'About ten minutes.');

        self::assertSame('how long?', $exchange->heard);
        self::assertSame('About ten minutes.', $exchange->message);
    }
}
