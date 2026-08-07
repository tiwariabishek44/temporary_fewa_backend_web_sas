<?php

namespace App\Support\Calendar;

/**
 * Convert ASCII (Western Arabic) digits 0-9 to Devanagari digits ०-९.
 *
 * Only the ten digit code-points are remapped; every other character —
 * separators (`-`, `/`), spaces, Latin/Devanagari letters, punctuation and
 * words such as "Lifetime" — is left byte-for-byte untouched. This keeps the
 * helper safe to run over already-formatted BS date strings (e.g. "2081-03-15"
 * → "२०८१-०३-१५") and over mixed strings without corrupting them.
 */
class DevanagariNumerals
{
    /** @var array<string, string> ASCII digit → Devanagari digit */
    private const MAP = [
        '0' => '०',
        '1' => '१',
        '2' => '२',
        '3' => '३',
        '4' => '४',
        '5' => '५',
        '6' => '६',
        '7' => '७',
        '8' => '८',
        '9' => '९',
    ];

    /**
     * Return $value with any ASCII digits replaced by Devanagari digits.
     */
    public static function fromAscii(string $value): string
    {
        return strtr($value, self::MAP);
    }
}
