<?php

namespace App\Support\Api;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

class ApiResponse
{
    public static function success(array $data, array $meta = [], int $status = 200, array $headers = []): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => $meta,
            'error' => null,
        ], $status, $headers);
    }

    public static function error(string $code, string $message, array $details = [], int $status = 400, array $meta = [], array $headers = []): JsonResponse
    {
        $metaPayload = Arr::add($meta, 'request_id', request()->headers->get('X-Request-Id'));

        return response()->json([
            'data' => null,
            'meta' => $metaPayload,
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => $details,
            ],
        ], $status, $headers);
    }

    /**
     * Build a cursor-paginated list envelope.
     *
     * Emits BOTH cursor-meta shapes for backward compatibility, so neither the
     * current Flutter client (flat `meta.next_cursor` / `meta.prev_cursor`) nor
     * the newer nested contract (`meta.cursors.{next,prev}`) ever breaks:
     *
     *   meta.next_cursor      meta.cursors.next
     *   meta.prev_cursor      meta.cursors.prev
     *
     * @param  array<string,mixed>  $data  Response payload, typically ['items' => [...]].
     * @param  CursorPaginator|array<string,mixed>|null  $paginator
     *                                                               A cursor paginator, OR an array carrying 'next_cursor'/'prev_cursor'
     *                                                               (as returned by the PublicSite listing services), OR null for a
     *                                                               single, non-paginated page (both cursors resolve to null).
     * @param  array<string,mixed>  $meta  Extra meta merged alongside the cursor keys
     *                                     (cursor keys always win).
     */
    public static function paginated(array $data, CursorPaginator|array|null $paginator = null, array $meta = [], int $status = 200, array $headers = []): JsonResponse
    {
        [$next, $prev] = self::resolveCursors($paginator);

        return self::success($data, self::cursorMeta($next, $prev, $meta), $status, $headers);
    }

    /**
     * Merge both cursor-meta shapes (flat + nested) into a meta array.
     *
     * Use directly when the cursor values are already computed (e.g. a manual
     * geo cursor) and there is no paginator/listing array to hand.
     *
     * @param  array<string,mixed>  $meta
     * @return array<string,mixed>
     */
    public static function cursorMeta(?string $next, ?string $prev, array $meta = []): array
    {
        return array_merge($meta, [
            'next_cursor' => $next,
            'prev_cursor' => $prev,
            'cursors' => [
                'next' => $next,
                'prev' => $prev,
            ],
        ]);
    }

    /**
     * Resolve [next, prev] encoded cursor strings from a paginator or listing array.
     *
     * @param  CursorPaginator|array<string,mixed>|null  $paginator
     * @return array{0: ?string, 1: ?string}
     */
    private static function resolveCursors(CursorPaginator|array|null $paginator): array
    {
        if ($paginator instanceof CursorPaginator) {
            return [
                $paginator->nextCursor()?->encode(),
                $paginator->previousCursor()?->encode(),
            ];
        }

        if (is_array($paginator)) {
            return [
                $paginator['next_cursor'] ?? null,
                $paginator['prev_cursor'] ?? null,
            ];
        }

        return [null, null];
    }
}
