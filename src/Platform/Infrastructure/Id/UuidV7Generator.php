<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Id;

use App\Platform\Application\IdGenerator;
use Symfony\Component\Uid\Uuid;

final class UuidV7Generator implements IdGenerator
{
    public function next(): string
    {
        return Uuid::v7()->toRfc4122();
    }
}
