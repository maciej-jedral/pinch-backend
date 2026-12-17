<?php

declare(strict_types=1);

namespace App\Platform\Application;

/** New entity ids, so the Domain generates none. */
interface IdGenerator
{
    /** A new UUID v7 string. */
    public function next(): string;
}
