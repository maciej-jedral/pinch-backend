<?php

declare(strict_types=1);

namespace App\Assistant\Application;

interface SpeechToText
{
    /**
     * The words spoken, in the language they were spoken in; "" when there is no speech.
     *
     * @throws ChefUnavailable|ChefBusy
     */
    public function transcribe(Audio $audio): string;
}
