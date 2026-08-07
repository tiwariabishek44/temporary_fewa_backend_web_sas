<?php

namespace App\Http\Controllers\Api\V1\Members;

use App\Http\Controllers\Controller;
use App\Services\Members\MemberDirectoryService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class MemberDirectoryController extends Controller
{
    public function __construct(private readonly MemberDirectoryService $directory) {}

    public function directory(): JsonResponse
    {
        $locale = request()->string('lang', app()->getLocale())->value();
        $includeAllLocales = request()->boolean('include_all_locales', false);

        $payload = $this->directory->directory($locale, $includeAllLocales);

        return ApiResponse::success(
            [
                'categories' => $payload['categories'],
            ],
            [
                'total_members' => $payload['total_members'],
            ]
        );
    }

    public function categories(): JsonResponse
    {
        $locale = request()->string('lang', app()->getLocale())->value();
        $categories = $this->directory->categories($locale);

        return ApiResponse::success([
            'items' => $categories->map(static fn (array $category): array => [
                'id' => $category['id'],
                'slug' => $category['slug'],
                'name' => $category['name'],
                'name_en' => $category['name_en'],
                'name_ne' => $category['name_ne'],
                'membership_type_ids' => $category['membership_type_ids'],
            ])->all(),
        ], [
            'count' => $categories->count(),
        ]);
    }
}
