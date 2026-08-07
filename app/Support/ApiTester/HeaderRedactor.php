<?php

namespace App\Support\ApiTester;

class HeaderRedactor
{
    /**
     * Redact sensitive header values for storage.
     *
     * @param  array<string, mixed>  $headers
     * @return array<string, mixed>
     */
    public static function redact(array $headers): array
    {
        $sensitive = ['Authorization', 'X-API-Key', 'Cookie'];
        $out = $headers;

        foreach ($out as $k => $v) {
            if (in_array($k, $sensitive, true)) {
                $val = is_array($v) ? ($v[0] ?? '') : (string) $v;
                $tail = substr($val, -4);
                $prefix = str_starts_with($val, 'Bearer ') ? 'Bearer ' : '';
                $out[$k] = $prefix.'****'.$tail;
            }
        }

        return $out;
    }
}
