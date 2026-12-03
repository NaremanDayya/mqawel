<?php

namespace App\Services;

use App\Models\User;

/**
 * Matches an inbound WhatsApp number (always a full international number, no "+",
 * e.g. "970594302492") against Mqawel+ users.phone — which in practice holds whatever
 * format each company typed in: local numbers with no country code, inconsistent
 * lengths, sometimes a leading 0, etc. Exact string comparison would miss almost
 * everything, so this matches on the shared trailing digits instead.
 *
 * Deliberately conservative: only ever returns a match when exactly one user's phone
 * matches. Any ambiguity is left for a human to resolve in the "unknown numbers"
 * dashboard rather than risk linking a message to the wrong company.
 */
class PhoneNumberMatcher
{
    /**
     * Numbers shorter than this after normalization are too generic to match safely
     * (the shortest real local numbers seen in Mqawel+ data are 8 digits).
     */
    private const MIN_DIGITS = 8;

    public static function normalize(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return str_starts_with($digits, '00') ? substr($digits, 2) : $digits;
    }

    /**
     * @return User|null the single unambiguous match, or null if there's zero or more than one
     */
    public static function findUniqueMatch(string $incomingPhone): ?User
    {
        $incoming = self::normalize($incomingPhone);

        if (strlen($incoming) < self::MIN_DIGITS) {
            return null;
        }

        $matches = User::query()
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->get(['id', 'phone'])
            ->filter(fn (User $user): bool => self::sharesTrailingDigits($incoming, self::normalize($user->phone)));

        return $matches->count() === 1 ? User::find($matches->first()->id) : null;
    }

    private static function sharesTrailingDigits(string $a, string $b): bool
    {
        $length = min(strlen($a), strlen($b));

        if ($length < self::MIN_DIGITS) {
            return false;
        }

        return substr($a, -$length) === substr($b, -$length);
    }
}
