<?php

namespace App\Support\ApiTester;

use App\Models\ApiEndpoint;

class CurlExporter
{
    /**
     * Build a copy/pasteable cURL command for the given endpoint + request
     * envelope. Each segment is shell-escaped so values with quotes,
     * spaces, or newlines round-trip safely.
     *
     * @param  array<string, string>  $headers
     */
    public static function build(
        ApiEndpoint $endpoint,
        string $url,
        array $headers,
        ?string $body,
    ): string {
        $parts = ['curl -X '.escapeshellarg($endpoint->method)];
        $parts[] = escapeshellarg($url);

        foreach ($headers as $name => $value) {
            if ($name === '' || $value === null) {
                continue;
            }
            $parts[] = '-H '.escapeshellarg($name.': '.$value);
        }

        if ($body !== null && $body !== '') {
            $parts[] = '--data '.escapeshellarg($body);
        }

        return implode(" \\\n  ", $parts);
    }
}
