<?php

namespace App\Http\Controllers\Api\V1\Legal;

use App\Http\Controllers\Controller;
use App\Http\Resources\Legal\LegalCategoryResource;
use App\Http\Resources\Legal\LegalDocumentResource;
use App\Http\Resources\Legal\LegalDocumentSummaryResource;
use App\Models\LegalCategory;
use App\Models\LegalDocument;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LegalController extends Controller
{
    public function categories(Request $request): JsonResponse
    {
        $categories = LegalCategory::query()
            ->where('is_active', true)
            ->withCount(['documents as published_documents_count' => fn ($q) => $q->published()])
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->get();

        return ApiResponse::success(
            ['items' => LegalCategoryResource::collection($categories)->resolve($request)]
        );
    }

    public function documents(Request $request, LegalCategory $category): JsonResponse
    {
        $limit = min(max((int) $request->query('page_size', 20), 5), 50);

        $cursor = LegalDocument::query()
            ->where('legal_category_id', $category->id)
            ->published()
            ->withCount('attachments')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->cursorPaginate($limit);

        return ApiResponse::paginated(
            ['items' => LegalDocumentSummaryResource::collection($cursor->items())->resolve($request)],
            $cursor,
            ['page_size' => $limit]
        );
    }

    public function show(Request $request, LegalDocument $document): JsonResponse
    {
        abort_unless(
            LegalDocument::query()->published()->whereKey($document->getKey())->exists(),
            404
        );

        $document->load(['category', 'attachments.file']);

        return ApiResponse::success(
            (new LegalDocumentResource($document))->resolve($request)
        );
    }
}
