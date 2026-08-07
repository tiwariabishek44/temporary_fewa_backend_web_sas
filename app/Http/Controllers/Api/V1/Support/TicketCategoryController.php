<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class TicketCategoryController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $items = collect([
            SupportTicket::CATEGORY_GENERAL,
            SupportTicket::CATEGORY_BILLING,
            SupportTicket::CATEGORY_TECHNICAL,
        ])->map(fn (string $slug) => [
            'slug' => $slug,
            'label_en' => __('support.categories.'.$slug, [], 'en'),
            'label_ne' => __('support.categories.'.$slug, [], 'ne'),
        ])->values();

        return ApiResponse::success(
            ['items' => $items],
            ApiResponse::cursorMeta(null, null, [
                'page_size' => $items->count(),
            ])
        );
    }
}
