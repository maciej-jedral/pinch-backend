<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Nutrient;

use App\Nutrition\Domain\RuleViolation;

/** An amount per Nutrient, at most one each. Immutable. */
final readonly class Nutrition
{
    /** @param array<string, array{nutrient: Nutrient, amount: float}> $amounts keyed by Nutrient code */
    private function __construct(private array $amounts) {}

    public static function none(): self
    {
        return new self([]);
    }

    public function with(Nutrient $nutrient, float $amount): self
    {
        if (isset($this->amounts[$nutrient->code()])) {
            throw new RuleViolation(\sprintf('%s is reported twice.', $nutrient->name()));
        }
        if (!is_finite($amount) || $amount < 0) {
            throw new RuleViolation(\sprintf('%s must not be negative.', $nutrient->name()));
        }

        return new self([...$this->amounts, $nutrient->code() => ['nutrient' => $nutrient, 'amount' => $amount]]);
    }

    public function amountOf(string $code): ?float
    {
        return $this->amounts[$code]['amount'] ?? null;
    }

    public function has(string $code): bool
    {
        return isset($this->amounts[$code]);
    }

    public function scale(float $factor): self
    {
        return new self(array_map(
            static fn(array $entry): array => ['nutrient' => $entry['nutrient'], 'amount' => $entry['amount'] * $factor],
            $this->amounts,
        ));
    }

    public function add(self $other): self
    {
        $sum = $this->amounts;
        foreach ($other->amounts as $code => $entry) {
            $sum[$code] = [
                'nutrient' => $entry['nutrient'],
                'amount' => ($sum[$code]['amount'] ?? 0.0) + $entry['amount'],
            ];
        }

        return new self($sum);
    }

    /** @return list<array{nutrient: Nutrient, amount: float}> in the Nutrients' display order */
    public function amounts(): array
    {
        $amounts = array_values($this->amounts);
        usort($amounts, static fn(array $a, array $b): int => $a['nutrient']->position() <=> $b['nutrient']->position());

        return $amounts;
    }
}
