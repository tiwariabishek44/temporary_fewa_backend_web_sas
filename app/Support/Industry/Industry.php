<?php

namespace App\Support\Industry;

class Industry
{
    public const GENERIC = 'generic';

    public const TOURISM = 'tourism';

    public const NGO = 'ngo';

    public const COOPERATIVE = 'cooperative';

    public const TRADE = 'trade';

    /**
     * All supported industry identifiers.
     */
    public static function available(): array
    {
        return [
            self::GENERIC,
            self::TOURISM,
            self::NGO,
            self::COOPERATIVE,
            self::TRADE,
        ];
    }

    /**
     * Get the current industry identifier, falling back to generic if invalid.
     */
    public static function current(): string
    {
        $industry = strtolower((string) config('app.industry', self::GENERIC));

        return in_array($industry, self::available(), true) ? $industry : self::GENERIC;
    }

    /**
     * Check if the current industry matches the given identifier(s).
     */
    public static function is(string ...$industries): bool
    {
        return in_array(self::current(), array_map('strtolower', $industries), true);
    }

    /**
     * Check if the current industry does NOT match the given identifier(s).
     */
    public static function isNot(string ...$industries): bool
    {
        return ! self::is(...$industries);
    }

    /**
     * Run a callback only when the current industry matches.
     */
    public static function when(string|array $industries, callable $callback, ?callable $fallback = null): mixed
    {
        $industries = (array) $industries;

        if (self::is(...$industries)) {
            return $callback();
        }

        if ($fallback) {
            return $fallback();
        }

        return null;
    }
}
