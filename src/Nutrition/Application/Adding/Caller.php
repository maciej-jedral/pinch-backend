<?php

declare(strict_types=1);

namespace App\Nutrition\Application\Adding;

/** Who is adding, as far as limits are concerned: an opaque key (today the client IP). */
final readonly class Caller
{
    public function __construct(
        public string $key,
    ) {}
}
