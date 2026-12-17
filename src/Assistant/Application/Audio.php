<?php

declare(strict_types=1);

namespace App\Assistant\Application;

/** A spoken Ask, as recorded by the browser. */
final readonly class Audio
{
    public function __construct(
        public string $bytes,
        /** e.g. audio/webm or audio/mp4 */
        public string $mimeType,
    ) {}

    /** A file name with the extension speech-to-text services read the format from. */
    public function fileName(): string
    {
        return str_contains($this->mimeType, 'mp4') ? 'ask.mp4' : 'ask.webm';
    }
}
