<?php

namespace App\Support;

/**
 * Reads a package duration typed by an admin (Umrah / Tours) — same rules as the form JS:
 *   "7 Days / 6 Nights", "6 nights", "14N/15D" → 6 / 14 nights
 *   "7 days"                                   → 6 nights (days − 1)
 *   "6/7", "6-7", "7-6"                        → 6 nights / 7 days (smaller = nights)
 *   "5"                                        → 5 days = 4 nights
 */
class PackageDuration
{
    /** @return array{nights:int, days:int}|null */
    public static function parse(?string $text): ?array
    {
        $t = strtolower((string) $text);
        $night = preg_match('/(\d+)\s*(?:nights?|nts?)\b/', $t, $n) ? (int) $n[1] : null;
        $day   = preg_match('/(\d+)\s*(?:days?|d)\b/', $t, $d) ? (int) $d[1] : null;

        if ($night !== null) return ['nights' => $night, 'days' => $day ?? $night + 1];
        if ($day !== null)   return ['nights' => max($day - 1, 0), 'days' => $day];

        preg_match_all('/\d+/', $t, $all);
        $nums = array_values(array_filter(array_map('intval', $all[0]), fn ($x) => $x > 0));
        if (count($nums) >= 2) {
            $a = min($nums[0], $nums[1]); $b = max($nums[0], $nums[1]);
            return ['nights' => $a, 'days' => $a === $b ? $a + 1 : $b];
        }
        if (count($nums) === 1) return ['nights' => max($nums[0] - 1, 0), 'days' => $nums[0]];
        return null;
    }

    public const FORMAT_HINT = 'Enter the duration as e.g. "7 Days / 6 Nights", "6 nights", "7 days", "6/7" or "6-7".';
}
