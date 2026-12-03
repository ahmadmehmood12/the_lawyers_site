<?php

namespace App\Services\LegalTools;

use InvalidArgumentException;

/**
 * Exact rational number for inheritance shares (no floating point drift: 1/6 + 1/3 is exactly 1/2).
 * Immutable; always stored in lowest terms with a positive denominator.
 */
final class Fraction
{
    public readonly int $numerator;

    public readonly int $denominator;

    public function __construct(int $numerator, int $denominator = 1)
    {
        if ($denominator === 0) {
            throw new InvalidArgumentException('Denominator cannot be zero.');
        }
        if ($denominator < 0) {
            $numerator = -$numerator;
            $denominator = -$denominator;
        }
        $gcd = self::gcd(abs($numerator), $denominator);
        $this->numerator = intdiv($numerator, $gcd ?: 1);
        $this->denominator = intdiv($denominator, $gcd ?: 1);
    }

    public static function of(int $numerator, int $denominator = 1): self
    {
        return new self($numerator, $denominator);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public static function one(): self
    {
        return new self(1);
    }

    public function add(self $other): self
    {
        return new self($this->numerator * $other->denominator + $other->numerator * $this->denominator, $this->denominator * $other->denominator);
    }

    public function sub(self $other): self
    {
        return new self($this->numerator * $other->denominator - $other->numerator * $this->denominator, $this->denominator * $other->denominator);
    }

    public function mul(self|int $other): self
    {
        $other = is_int($other) ? new self($other) : $other;

        return new self($this->numerator * $other->numerator, $this->denominator * $other->denominator);
    }

    public function div(self|int $other): self
    {
        $other = is_int($other) ? new self($other) : $other;
        if ($other->numerator === 0) {
            throw new InvalidArgumentException('Division by zero.');
        }

        return new self($this->numerator * $other->denominator, $this->denominator * $other->numerator);
    }

    public function compare(self $other): int
    {
        return ($this->numerator * $other->denominator) <=> ($other->numerator * $this->denominator);
    }

    public function isZero(): bool
    {
        return $this->numerator === 0;
    }

    public function isPositive(): bool
    {
        return $this->numerator > 0;
    }

    public function toFloat(): float
    {
        return $this->numerator / $this->denominator;
    }

    public function __toString(): string
    {
        return $this->denominator === 1 ? (string) $this->numerator : $this->numerator.'/'.$this->denominator;
    }

    /** @param  list<self>  $fractions */
    public static function sum(array $fractions): self
    {
        return array_reduce($fractions, fn (self $carry, self $f) => $carry->add($f), self::zero());
    }

    /** Least common denominator of several fractions (the "base" / asl al-mas'ala of a distribution). */
    public static function commonDenominator(array $fractions): int
    {
        return array_reduce($fractions, fn (int $carry, self $f) => $f->isZero() ? $carry : intdiv($carry * $f->denominator, self::gcd($carry, $f->denominator)), 1);
    }

    private static function gcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a;
    }
}
