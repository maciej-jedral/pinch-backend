<?php

declare(strict_types=1);

namespace App\Assistant\Infrastructure\UsagePolicy;

use App\Assistant\Application\Caller;
use App\Assistant\Application\ChefUsagePolicy;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Per-IP limits from config/packages/rate_limiter.yaml: a sliding window a minute and a fixed window a
 * day, counted in the app cache (so they reset on deploy). The minute is asked first, so a request it
 * refuses does not use up the day.
 */
final readonly class IpRateLimitPolicy implements ChefUsagePolicy
{
    public function __construct(
        #[Autowire(service: 'limiter.chef_per_minute')]
        private RateLimiterFactoryInterface $perMinute,
        #[Autowire(service: 'limiter.chef_per_day')]
        private RateLimiterFactoryInterface $perDay,
    ) {}

    public function allow(Caller $caller): bool
    {
        return $this->perMinute->create($caller->key)->consume()->isAccepted()
            && $this->perDay->create($caller->key)->consume()->isAccepted();
    }
}
