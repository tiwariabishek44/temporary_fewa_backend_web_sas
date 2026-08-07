<?php

namespace App\Support\Forms;

class CalendarSystem
{
    public const AD = 'ad';
    public const BS = 'bs';

    /** @var string[] Canonical order: ad before bs. */
    public const ALL = [self::AD, self::BS];

    /**
     * @param array<int,string>|null $allowed
     * @return array<int,string> non-empty ordered subset of ALL
     */
    public static function normalize(?array $allowed, string $tenantDefault): array
    {
        $default = in_array($tenantDefault, self::ALL, true) ? $tenantDefault : self::AD;

        $filtered = array_values(array_filter(
            self::ALL,
            static fn (string $c) => is_array($allowed) && in_array($c, $allowed, true)
        ));

        return $filtered !== [] ? $filtered : [$default];
    }

    public static function isValidList(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $c) {
            if (! in_array($c, self::ALL, true)) {
                return false;
            }
        }

        return true;
    }
}
