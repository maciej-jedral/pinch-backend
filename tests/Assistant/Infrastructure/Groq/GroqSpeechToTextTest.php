<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Infrastructure\Groq;

use App\Assistant\Application\Audio;
use App\Assistant\Application\ChefBusy;
use App\Assistant\Application\ChefUnavailable;
use App\Assistant\Infrastructure\Groq\GroqApi;
use App\Assistant\Infrastructure\Groq\GroqSpeechToText;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GroqSpeechToTextTest extends TestCase
{
    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $requests = [];

    private function speech(MockResponse $response, string $key = 'gsk_test'): GroqSpeechToText
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($response): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return $response;
        });

        return new GroqSpeechToText(new GroqApi($client, $key), 'whisper-model');
    }

    /** @param list<array{text: string, no_speech_prob: float}> $segments */
    private static function transcript(string $text, array $segments): MockResponse
    {
        return new MockResponse((string) json_encode(['text' => $text, 'segments' => $segments]));
    }

    public function testSendsTheAudioAsAFormWithTheModelAndNoLanguage(): void
    {
        $this->speech(self::transcript('Hi', [['text' => 'Hi', 'no_speech_prob' => 0.01]]))
            ->transcribe(new Audio('RECORDED-BYTES', 'audio/webm;codecs=opus'));

        ['method' => $method, 'url' => $url, 'options' => $options] = $this->requests[0];
        self::assertSame('POST', $method);
        self::assertSame('https://api.groq.com/openai/v1/audio/transcriptions', $url);
        self::assertContains('Authorization: Bearer gsk_test', $options['headers']);
        self::assertIsString($options['body']);
        $body = $options['body'];
        self::assertStringContainsString("name=\"model\"\r\n", $body);
        self::assertStringContainsString('whisper-model', $body);
        self::assertStringContainsString('name="file"; filename="ask.webm"', $body);
        self::assertStringContainsString('RECORDED-BYTES', $body);
        self::assertStringContainsString('verbose_json', $body);
        self::assertStringNotContainsString('name="language"', $body);
    }

    public function testNamesAnMp4RecordingAsMp4(): void
    {
        $this->speech(self::transcript('Hi', []))->transcribe(new Audio('x', 'audio/mp4'));

        self::assertIsString($this->requests[0]['options']['body']);
        self::assertStringContainsString('filename="ask.mp4"', $this->requests[0]['options']['body']);
    }

    public function testReturnsTheSpokenSegments(): void
    {
        $text = $this->speech(self::transcript(' Chcę spaghetti. Z jajkiem.', [
            ['text' => ' Chcę spaghetti.', 'no_speech_prob' => 0.02],
            ['text' => ' Z jajkiem.', 'no_speech_prob' => 0.1],
        ]))->transcribe(new Audio('x', 'audio/webm'));

        self::assertSame('Chcę spaghetti. Z jajkiem.', $text);
    }

    public function testSilenceIsNoWordsEvenWhenWhisperImaginesSome(): void
    {
        $text = $this->speech(self::transcript(' Thank you.', [['text' => ' Thank you.', 'no_speech_prob' => 0.92]]))
            ->transcribe(new Audio('x', 'audio/webm'));

        self::assertSame('', $text);
    }

    public function testRateLimitIsBusy(): void
    {
        $this->expectException(ChefBusy::class);
        $this->speech(new MockResponse('{}', ['http_code' => 429]))->transcribe(new Audio('x', 'audio/webm'));
    }

    public function testAServerErrorIsUnavailable(): void
    {
        $this->expectException(ChefUnavailable::class);
        $this->speech(new MockResponse('{}', ['http_code' => 503]))->transcribe(new Audio('x', 'audio/webm'));
    }

    public function testAnAnswerWithoutTextIsUnavailable(): void
    {
        $this->expectException(ChefUnavailable::class);
        $this->speech(new MockResponse('{"segments":[]}'))->transcribe(new Audio('x', 'audio/webm'));
    }

    public function testWithoutAKeyItIsUnavailableAndCallsNothing(): void
    {
        try {
            $this->speech(self::transcript('Hi', []), key: '')->transcribe(new Audio('x', 'audio/webm'));
            self::fail('Expected ChefUnavailable');
        } catch (ChefUnavailable) {
            self::assertSame([], $this->requests);
        }
    }
}
