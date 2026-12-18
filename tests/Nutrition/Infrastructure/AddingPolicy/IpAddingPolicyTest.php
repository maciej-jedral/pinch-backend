<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Infrastructure\AddingPolicy;

use App\Nutrition\Application\Adding\Caller;
use App\Nutrition\Infrastructure\AddingPolicy\IpAddingPolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class IpAddingPolicyTest extends TestCase
{
    private function policy(): IpAddingPolicy
    {
        $storage = new InMemoryStorage();

        return new IpAddingPolicy(
            new RateLimiterFactory(['id' => 'meal', 'policy' => 'fixed_window', 'limit' => 10, 'interval' => '1 day'], $storage),
            new RateLimiterFactory(['id' => 'food', 'policy' => 'fixed_window', 'limit' => 10, 'interval' => '1 day'], $storage),
        );
    }

    public function testAllowsTenMealsADay(): void
    {
        $policy = $this->policy();
        $caller = new Caller('203.0.113.7');

        $answers = array_map(static fn(): bool => $policy->allowMeal($caller), range(1, 11));

        self::assertSame([...array_fill(0, 10, true), false], $answers);
    }

    public function testCountsFoodEstimatesApartFromMeals(): void
    {
        $policy = $this->policy();
        $caller = new Caller('203.0.113.7');
        foreach (range(1, 10) as $_) {
            $policy->allowMeal($caller);
        }

        $answers = array_map(static fn(): bool => $policy->allowFoodEstimate($caller), range(1, 11));

        self::assertSame([...array_fill(0, 10, true), false], $answers);
    }

    public function testCountsEachCallerApart(): void
    {
        $policy = $this->policy();
        foreach (range(1, 10) as $_) {
            $policy->allowMeal(new Caller('203.0.113.7'));
        }

        self::assertFalse($policy->allowMeal(new Caller('203.0.113.7')));
        self::assertTrue($policy->allowMeal(new Caller('198.51.100.2')));
    }
}
