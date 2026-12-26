<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * An amount, such as a balance or a cost: `{"amount": "1200.50", "unit": "credit"}`.
 *
 * `amount` is a decimal number written as a string, so it stays exact. The
 * SDK never turns it into a float: compare amounts with compareTo(), get an
 * exact integer with toMinorUnits(), or hand amount() to a decimal library.
 * Don't assume how many decimal places it has.
 */
final class Amount extends ApiObject
{
    private const DECIMAL = '/^(-?)(\d+)(?:\.(\d+))?$/D';

    /**
     * The decimal amount as a string, e.g. `1200.50`.
     */
    public function amount(): ?string
    {
        return $this->stringValue('amount');
    }

    /**
     * What the amount counts, e.g. `credit`, as the API sent it.
     */
    public function unit(): ?string
    {
        return $this->stringValue('unit');
    }

    /**
     * The unit as an enum, or null for a unit the SDK does not know yet.
     */
    public function unitEnum(): ?AmountUnit
    {
        return $this->enumValue('unit', AmountUnit::class);
    }

    /**
     * Compares this amount with another, exactly (no floats, no bcmath).
     *
     * @param Amount|string $other another amount, or a decimal string such as `"25"` or `"-1.5"`
     *
     * @return int|null -1, 0 or 1 when this amount is less than, equal to or
     *                  greater than $other; null when either is not a decimal
     *                  number, or both are Amounts in different units
     */
    public function compareTo(self|string $other): ?int
    {
        if ($other instanceof self) {
            if ($this->unit() !== $other->unit()) {
                return null;
            }
            $other = $other->amount();
        }

        $left = self::parse($this->amount());
        $right = self::parse($other);
        if ($left === null || $right === null) {
            return null;
        }

        if ($left[0] !== $right[0]) {
            return $left[0] ? -1 : 1;
        }

        $magnitude = self::compareMagnitudes($left, $right);

        return $left[0] ? -$magnitude : $magnitude;
    }

    /**
     * The amount as an integer number of 10^-$decimals units, when that is
     * exact: `"1200.50"` is `120050` with 2 decimals and `12005` with 1, and
     * `null` with 0, since 1200.5 is not a whole number.
     *
     * @param int<0, max> $decimals
     *
     * @return int|null null when the amount has more decimal places than
     *                  $decimals (other than trailing zeros), does not fit in
     *                  an int, or is not a decimal number
     */
    public function toMinorUnits(int $decimals): ?int
    {
        if ($decimals < 0) {
            throw new \InvalidArgumentException('$decimals must be 0 or more.');
        }

        $parsed = self::parse($this->amount());
        if ($parsed === null) {
            return null;
        }
        [$negative, $integer, $fraction] = $parsed;
        if (\strlen($fraction) > $decimals) {
            return null;
        }

        $digits = ltrim($integer . str_pad($fraction, $decimals, '0'), '0');
        $digits = $digits === '' ? '0' : $digits;
        // The largest magnitude that fits: PHP_INT_MAX, or one more for a negative amount (PHP_INT_MIN).
        $max = $negative ? substr((string) \PHP_INT_MIN, 1) : (string) \PHP_INT_MAX;
        if (\strlen($digits) > \strlen($max) || (\strlen($digits) === \strlen($max) && strcmp($digits, $max) > 0)) {
            return null;
        }
        if ($negative && $digits === $max) {
            return \PHP_INT_MIN;
        }

        return $negative ? -(int) $digits : (int) $digits;
    }

    /**
     * Splits a decimal string into its sign, integer digits without leading
     * zeros, and fraction digits without trailing zeros. Zero is never negative.
     *
     * @return array{bool, string, string}|null
     */
    private static function parse(?string $value): ?array
    {
        if ($value === null || preg_match(self::DECIMAL, $value, $matches) !== 1) {
            return null;
        }

        $integer = ltrim($matches[2], '0');
        $fraction = rtrim($matches[3] ?? '', '0');
        $integer = $integer === '' ? '0' : $integer;

        return [$matches[1] === '-' && ($integer !== '0' || $fraction !== ''), $integer, $fraction];
    }

    /**
     * @param array{bool, string, string} $left
     * @param array{bool, string, string} $right
     */
    private static function compareMagnitudes(array $left, array $right): int
    {
        $integer = \strlen($left[1]) <=> \strlen($right[1]);
        if ($integer !== 0) {
            return $integer;
        }
        $integer = strcmp($left[1], $right[1]) <=> 0;
        if ($integer !== 0) {
            return $integer;
        }

        $length = max(\strlen($left[2]), \strlen($right[2]));

        return strcmp(str_pad($left[2], $length, '0'), str_pad($right[2], $length, '0')) <=> 0;
    }
}
