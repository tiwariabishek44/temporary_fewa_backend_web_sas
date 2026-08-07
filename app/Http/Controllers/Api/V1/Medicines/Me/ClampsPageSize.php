<?php

namespace App\Http\Controllers\Api\V1\Medicines\Me;

use Illuminate\Http\Request;

/**
 * The house `?page_size=` clamp: `max(5, min(page_size, 50))`, default 20.
 *
 * Same range as the four endpoints hardened in the uncapped-page_size audit (see
 * tests/Feature/Api/V1/PageSizeClampTest.php). These lists are authenticated and
 * scoped to one business, so the blast radius is smaller than the public Board
 * endpoint's — but "small list today" is not a property that survives contact
 * with a manufacturer who submits a thousand brands.
 *
 * The NCDA client sends no `page_size` at all, so in practice this only ever
 * resolves to the default; it exists for the callers that are not that client.
 */
trait ClampsPageSize
{
    private function pageSize(Request $request, int $default = 20): int
    {
        $requested = $request->query('page_size');

        // Non-scalar (`?page_size[]=1`) or non-numeric input falls back to the
        // default rather than casting to 0 and then clamping UP to the floor of 5
        // — same answer, but only by accident.
        if (! is_scalar($requested) || ! is_numeric($requested)) {
            return $default;
        }

        return max(5, min((int) $requested, 50));
    }
}
