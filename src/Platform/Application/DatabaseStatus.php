<?php

declare(strict_types=1);

namespace App\Platform\Application;

interface DatabaseStatus
{
    /**
     * Whether the database answers a trivial query right now. Never throws.
     */
    public function isReachable(): bool;
}
