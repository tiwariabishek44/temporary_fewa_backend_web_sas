<?php

namespace Tests\Unit\Support\Api;

use App\Support\Api\ApiResponse;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Backward-compatible cursor meta (audit fix #2).
 *
 * `ApiResponse::paginated()` / `ApiResponse::cursorMeta()` MUST emit BOTH cursor
 * shapes so neither the current Flutter client (flat `meta.next_cursor` /
 * `meta.prev_cursor`) nor the newer nested contract (`meta.cursors.{next,prev}`)
 * ever breaks. These are pure helper assertions — no DB is touched.
 */
class ApiResponsePaginationTest extends TestCase
{
    public function test_cursor_meta_emits_both_shapes_for_null_cursors(): void
    {
        $meta = ApiResponse::cursorMeta(null, null);

        $this->assertArrayHasKey('next_cursor', $meta);
        $this->assertArrayHasKey('prev_cursor', $meta);
        $this->assertArrayHasKey('cursors', $meta);
        $this->assertNull($meta['next_cursor']);
        $this->assertNull($meta['prev_cursor']);
        $this->assertSame(['next' => null, 'prev' => null], $meta['cursors']);
    }

    public function test_cursor_meta_keeps_extra_meta_and_mirrors_values(): void
    {
        $meta = ApiResponse::cursorMeta('NEXT', 'PREV', ['page_size' => 20, 'count' => 3]);

        // Extra meta preserved.
        $this->assertSame(20, $meta['page_size']);
        $this->assertSame(3, $meta['count']);

        // Flat + nested shapes carry the SAME values.
        $this->assertSame('NEXT', $meta['next_cursor']);
        $this->assertSame('PREV', $meta['prev_cursor']);
        $this->assertSame('NEXT', $meta['cursors']['next']);
        $this->assertSame('PREV', $meta['cursors']['prev']);
    }

    public function test_paginated_with_null_paginator_returns_envelope_with_both_shapes(): void
    {
        $response = ApiResponse::paginated(['items' => []], null, ['page_size' => 10]);
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([], $payload['data']['items']);
        $this->assertNull($payload['error']);

        $this->assertNull($payload['meta']['next_cursor']);
        $this->assertNull($payload['meta']['prev_cursor']);
        $this->assertNull($payload['meta']['cursors']['next']);
        $this->assertNull($payload['meta']['cursors']['prev']);
        $this->assertSame(10, $payload['meta']['page_size']);
    }

    public function test_paginated_from_listing_array_mirrors_flat_and_nested(): void
    {
        // Emulates the PublicSite listing-service array shape.
        $listing = ['next_cursor' => 'abc', 'prev_cursor' => 'xyz'];

        $response = ApiResponse::paginated(['items' => [1, 2]], $listing);
        $meta = $response->getData(true)['meta'];

        $this->assertSame('abc', $meta['next_cursor']);
        $this->assertSame('xyz', $meta['prev_cursor']);
        $this->assertSame('abc', $meta['cursors']['next']);
        $this->assertSame('xyz', $meta['cursors']['prev']);
    }

    public function test_paginated_from_cursor_paginator_emits_matching_flat_and_nested(): void
    {
        // perPage 1 with 2 rows => hasMore, so nextCursor() is non-null.
        $paginator = new CursorPaginator(
            new Collection([['id' => 1], ['id' => 2]]),
            1,
            null,
            ['parameters' => ['id']]
        );

        $response = ApiResponse::paginated(['items' => [['id' => 1]]], $paginator);
        $meta = $response->getData(true)['meta'];

        $this->assertNotNull($meta['next_cursor'], 'next_cursor should be set when more pages exist');
        $this->assertSame($meta['next_cursor'], $meta['cursors']['next']);
        // No previous page from a first-page cursor.
        $this->assertNull($meta['prev_cursor']);
        $this->assertNull($meta['cursors']['prev']);
    }
}
