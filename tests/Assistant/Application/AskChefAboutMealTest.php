<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Application;

use App\Assistant\Application\AskChefAboutMeal;
use App\Assistant\Application\Audio;
use App\Assistant\Application\ChefBusy;
use App\Assistant\Application\MealNotFound;
use App\Assistant\Application\MealRecipe;
use App\Assistant\Domain\ChefReply;
use App\Assistant\Domain\Exchange;
use PHPUnit\Framework\TestCase;

final class AskChefAboutMealTest extends TestCase
{
    private FakeSpeechToText $speech;
    private FakeChef $chef;
    private MealRecipe $carbonara;

    protected function setUp(): void
    {
        $this->speech = new FakeSpeechToText();
        $this->chef = new FakeChef();
        $this->carbonara = new MealRecipe('Spaghetti carbonara', 2, ['200 g Spaghetti', '2 Egg'], ['Boil the pasta.'], ['Energy: 520 kcal'], null);
    }

    private function askChef(int $historyExchanges = 3): AskChefAboutMeal
    {
        return new AskChefAboutMeal($this->speech, $this->chef, new FakeMealCatalog([], ['m1' => $this->carbonara]), $historyExchanges);
    }

    /** @return list<Exchange> */
    private static function conversation(int $exchanges): array
    {
        return array_map(static fn(int $i): Exchange => new Exchange("q{$i}", "a{$i}"), range(1, $exchanges));
    }

    public function testAnswersTheTrimmedTextFromTheMealsRecipe(): void
    {
        $this->chef->answer = static fn(string $words): ChefReply => ChefReply::answer($words, 'Jogurt grecki.', 'pl');

        $reply = ($this->askChef())('m1', '  co zamiast śmietany? ', []);

        self::assertSame('co zamiast śmietany?', $reply->heard());
        self::assertSame('Jogurt grecki.', $reply->message());
        self::assertSame('pl', $reply->language());
        self::assertSame([], $reply->actions());
        self::assertSame('co zamiast śmietany?', $this->chef->answered[0]['words']);
        self::assertSame($this->carbonara, $this->chef->answered[0]['meal']);
        self::assertSame([], $this->chef->asked);
    }

    public function testTheChefSeesOnlyTheLatestExchangesOldestFirst(): void
    {
        ($this->askChef(historyExchanges: 3))('m1', 'and then?', self::conversation(5));

        self::assertEquals([new Exchange('q3', 'a3'), new Exchange('q4', 'a4'), new Exchange('q5', 'a5')], $this->chef->answered[0]['conversation']);
    }

    public function testAShortConversationIsSeenWhole(): void
    {
        ($this->askChef(historyExchanges: 3))('m1', 'and then?', self::conversation(2));

        self::assertEquals(self::conversation(2), $this->chef->answered[0]['conversation']);
    }

    public function testNoHistoryWhenTheSettingIsZero(): void
    {
        ($this->askChef(historyExchanges: 0))('m1', 'and then?', self::conversation(2));

        self::assertSame([], $this->chef->answered[0]['conversation']);
    }

    public function testTranscribesAudioFirst(): void
    {
        $this->speech->transcript = ' how long for the pasta? ';
        $audio = new Audio('…', 'audio/webm');

        $reply = ($this->askChef())('m1', $audio, []);

        self::assertSame([$audio], $this->speech->heard);
        self::assertSame('how long for the pasta?', $reply->heard());
    }

    public function testSilenceIsAnsweredAtOnceWithoutTheChef(): void
    {
        $this->speech->transcript = ' ';

        $reply = ($this->askChef())('m1', new Audio('…', 'audio/webm'), []);

        self::assertSame('', $reply->heard());
        self::assertNull($reply->message());
        self::assertSame([], $this->chef->answered);
    }

    public function testAnUnknownMealIsNotFoundBeforeAnythingIsTranscribed(): void
    {
        try {
            ($this->askChef())('nope', new Audio('…', 'audio/webm'), []);
            self::fail('Expected MealNotFound');
        } catch (MealNotFound) {
            self::assertSame([], $this->speech->heard);
            self::assertSame([], $this->chef->answered);
        }
    }

    public function testLetsBusyThrough(): void
    {
        $this->chef->answer = static fn(): never => throw new ChefBusy('rate limit');

        $this->expectException(ChefBusy::class);
        ($this->askChef())('m1', 'egg?', []);
    }
}
