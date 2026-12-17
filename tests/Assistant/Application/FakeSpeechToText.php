<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Application;

use App\Assistant\Application\Audio;
use App\Assistant\Application\SpeechToText;

final class FakeSpeechToText implements SpeechToText
{
    public string $transcript = '';
    public ?\Throwable $failure = null;
    /** @var list<Audio> */
    public array $heard = [];

    public function transcribe(Audio $audio): string
    {
        $this->heard[] = $audio;
        if (null !== $this->failure) {
            throw $this->failure;
        }

        return $this->transcript;
    }
}
