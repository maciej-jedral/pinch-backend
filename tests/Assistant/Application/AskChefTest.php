<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Application;

use App\Assistant\Application\AskChef;
use App\Assistant\Application\Audio;
use App\Assistant\Application\ChefBusy;
use App\Assistant\Application\ChefUnavailable;
use App\Assistant\Application\MealOutline;
use App\Assistant\Domain\ChefReply;
use App\Assistant\Domain\SearchMeals;
use PHPUnit\Framework\TestCase;

final class AskChefTest extends TestCase
{
    private FakeSpeechToText $speech;
    private FakeChef $chef;
    private AskChef $askChef;

    protected function setUp(): void
    {
        $this->speech = new FakeSpeechToText();
        $this->chef = new FakeChef();
        $catalog = new FakeMealCatalog([
            new MealOutline('m1', 'Spaghetti carbonara', ['Spaghetti', 'Egg'], null),
            new MealOutline('m2', 'Overnight oats', ['Oats', 'Milk'], 'vegetarian'),
        ]);
        $this->askChef = new AskChef($this->speech, $this->chef, $catalog);
    }

    public function testAsksTheChefWithTheTrimmedTextAndEveryMeal(): void
    {
        $this->chef->reply = static fn(string $words): ChefReply => new ChefReply($words, [new SearchMeals(['m1'])]);

        $reply = ($this->askChef)('  chcę spaghetti ');

        self::assertSame('chcę spaghetti', $reply->heard());
        self::assertEquals([new SearchMeals(['m1'])], $reply->actions());
        self::assertSame(['chcę spaghetti'], $this->chef->asked);
        self::assertSame(['m1', 'm2'], array_map(static fn(MealOutline $m): string => $m->id, $this->chef->meals));
        self::assertSame([], $this->speech->heard);
    }

    public function testTranscribesAudioAndAsksTheChefWithTheTranscript(): void
    {
        $this->speech->transcript = ' something with egg ';
        $this->chef->reply = static fn(string $words): ChefReply => new ChefReply($words, [new SearchMeals(['m1'])]);
        $audio = new Audio('…', 'audio/webm');

        $reply = ($this->askChef)($audio);

        self::assertSame([$audio], $this->speech->heard);
        self::assertSame('something with egg', $reply->heard());
        self::assertSame(['something with egg'], $this->chef->asked);
    }

    public function testSilenceIsAnsweredAtOnceWithoutTheChef(): void
    {
        $this->speech->transcript = '  ';

        $reply = ($this->askChef)(new Audio('…', 'audio/webm'));

        self::assertSame('', $reply->heard());
        self::assertSame([], $reply->actions());
        self::assertSame([], $this->chef->asked);
    }

    public function testDropsMealsTheChefInvented(): void
    {
        $this->chef->reply = static fn(string $words): ChefReply => new ChefReply($words, [new SearchMeals(['m2', 'm9', 'm1'])]);

        $reply = ($this->askChef)('anything');

        self::assertEquals([new SearchMeals(['m2', 'm1'])], $reply->actions());
    }

    public function testANonFoodRequestHasNoActions(): void
    {
        $this->chef->reply = static fn(string $words): ChefReply => new ChefReply($words, []);

        self::assertSame([], ($this->askChef)("what's the weather?")->actions());
    }

    public function testLetsUnavailableThrough(): void
    {
        $this->chef->reply = static fn(): never => throw new ChefUnavailable('no key');

        $this->expectException(ChefUnavailable::class);
        ($this->askChef)('egg');
    }

    public function testLetsBusyThroughFromSpeech(): void
    {
        $this->speech->failure = new ChefBusy('rate limited');

        $this->expectException(ChefBusy::class);
        ($this->askChef)(new Audio('…', 'audio/mp4'));
    }
}
