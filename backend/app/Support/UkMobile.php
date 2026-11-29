<?php

namespace App\Support;

/**
 * UK mobile numbers. Every way a player types one (07700 900123, +44 7700 900123, 0044 7700-900123, (07700) 900123)
 * becomes one form, +447700900123, which is what is stored and what SMS tools take. Anything that is not a UK
 * mobile (landlines, short or foreign numbers) is refused.
 */
final class UkMobile
{
    public const MESSAGE = 'Enter a UK mobile number, for example 07700 900123.';

    /** The number as +447xxxxxxxxx, or null if it is not a UK mobile. */
    public static function normalise(?string $typed): ?string
    {
        if ($typed === null) {
            return null;
        }
        $n = preg_replace('/[\s().\-]/', '', trim($typed)) ?? '';
        $n = match (true) {
            str_starts_with($n, '+44') => substr($n, 3),
            str_starts_with($n, '0044') => substr($n, 4),
            str_starts_with($n, '44') && strlen($n) === 12 => substr($n, 2),
            str_starts_with($n, '0') => substr($n, 1),
            default => $n,
        };
        if (str_starts_with($n, '0')) {
            $n = substr($n, 1); // +44 (0)7700 …
        }

        return preg_match('/^7\d{9}$/', $n) === 1 ? '+44'.$n : null;
    }

    /** A validation rule: refuses anything that isn't a UK mobile. */
    public static function rule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_string($value) || self::normalise($value) === null) {
                $fail(self::MESSAGE);
            }
        };
    }
}
