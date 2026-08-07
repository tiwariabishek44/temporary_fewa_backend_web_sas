<?php

namespace App\Http\Controllers\Api\V1\Media;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class TagController extends Controller
{
    public function index(): JsonResponse
    {
        return ApiResponse::success([
            'items' => [],
        ]);
    }

    public function show(string $tag): JsonResponse
    {
        return ApiResponse::success([
            'tag' => [
                'code' => $tag,
                'name' => $tag,
            ],
            'items' => [],
        ]);
    }
}
