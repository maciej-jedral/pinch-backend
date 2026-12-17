<?php

declare(strict_types=1);

namespace App\Assistant\Application;

/** Decides how often a Caller may Ask. The one place limits live. */
interface ChefUsagePolicy
{
    /** Whether this Caller may Ask now; a yes counts as one use. */
    public function allow(Caller $caller): bool;
}
