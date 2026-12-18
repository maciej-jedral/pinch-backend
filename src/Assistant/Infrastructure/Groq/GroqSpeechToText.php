<?php

declare(strict_types=1);

namespace App\Assistant\Infrastructure\Groq;

use App\Assistant\Application\Audio;
use App\Assistant\Application\ChefBusy;
use App\Assistant\Application\ChefUnavailable;
use App\Assistant\Application\SpeechToText;
use App\Platform\Infrastructure\Groq\GroqApi;
use App\Platform\Infrastructure\Groq\GroqBusy;
use App\Platform\Infrastructure\Groq\GroqUnavailable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;

/**
 * Speech to text with Groq's Whisper. No language is given: Whisper detects Polish or English itself.
 * Whisper invents words for silence ("Thank you."), so segments it marks as likely no speech are dropped.
 */
final readonly class GroqSpeechToText implements SpeechToText
{
    private const float NO_SPEECH = 0.6;

    public function __construct(
        private GroqApi $groq,
        #[Autowire('%env(GROQ_TRANSCRIPTION_MODEL)%')]
        private string $model,
    ) {}

    public function transcribe(Audio $audio): string
    {
        $form = new FormDataPart([
            'model' => $this->model,
            'response_format' => 'verbose_json',
            'temperature' => '0',
            'file' => new DataPart($audio->bytes, $audio->fileName(), $audio->mimeType),
        ]);
        $answer = $this->post('audio/transcriptions', [
            'headers' => $form->getPreparedHeaders()->toArray(),
            'body' => $form->bodyToString(),
        ]);

        if (!\is_string($answer['text'] ?? null)) {
            throw new ChefUnavailable('Groq answered a transcription without text.');
        }
        $segments = $answer['segments'] ?? null;
        if (!\is_array($segments) || [] === $segments) {
            return trim($answer['text']);
        }

        $spoken = [];
        foreach ($segments as $segment) {
            if (\is_array($segment) && \is_string($segment['text'] ?? null)
                && (float) ($segment['no_speech_prob'] ?? 0) < self::NO_SPEECH) {
                $spoken[] = trim($segment['text']);
            }
        }

        return trim(implode(' ', $spoken));
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<mixed>
     */
    private function post(string $path, array $options): array
    {
        try {
            return $this->groq->post($path, $options);
        } catch (GroqBusy $e) {
            throw new ChefBusy($e->getMessage(), previous: $e);
        } catch (GroqUnavailable $e) {
            throw new ChefUnavailable($e->getMessage(), previous: $e);
        }
    }
}
