<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Infrastructure\UsagePolicy;

use App\Assistant\Application\Caller;
use App\Assistant\Infrastructure\UsagePolicy\IpRateLimitPolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class IpRateLimitPolicyTest extends TestCase
{
    private function policy(int $perMinute, int $perDay): IpRateLimitPolicy
    {
        $storage = new InMemoryStorage();

        return new IpRateLimitPolicy(
            new RateLimiterFactory(['id' => 'minute', 'policy' => 'sliding_window', 'limit' => $perMinute, 'interval' => '1 minute'], $storage),
            new RateLimiterFactory(['id' => 'day', 'policy' => 'fixed_window', 'limit' => $perDay, 'interval' => '1 day'], $storage),
        );
    }

    /** @return list<bool> */
    private static function ask(IpRateLimitPolicy $policy, Caller $caller, int $times): array
    {
        return array_map(static fn(): bool => $policy->allow($caller), range(1, $times));
    }

    public function testAllowsTenAMinute(): void
    {
        $policy = $this->policy(10, 20);
        $caller = new Caller('203.0.113.7');

        self::assertSame([...array_fill(0, 10, true), false], self::ask($policy, $caller, 11));
    }

    public function testAllowsTwentyADay(): void
    {
        $policy = $this->policy(100, 20);
        $caller = new Caller('203.0.113.7');

        self::assertSame([...array_fill(0, 20, true), false], self::ask($policy, $caller, 21));
    }

    public function testCountsEachCallerApart(): void
    {
        $policy = $this->policy(1, 20);

        self::assertTrue($policy->allow(new Caller('203.0.113.7')));
        self::assertFalse($policy->allow(new Caller('203.0.113.7')));
        self::assertTrue($policy->allow(new Caller('198.51.100.2')));
    }
}
