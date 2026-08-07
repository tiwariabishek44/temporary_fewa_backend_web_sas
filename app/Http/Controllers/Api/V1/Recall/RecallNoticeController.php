<?php

namespace App\Http\Controllers\Api\V1\Recall;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Recall\RecallNoticeResource;
use App\Models\RecallNotice;
use App\Support\Api\ApiResponse;
use App\Support\Visibility\AudienceScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecallNoticeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = RecallNotice::query()
            ->with('items')
            ->where('status', 'published')
            ->orderByDesc('published_at');

        // Anonymous users see all published recalls (mirrors public web
        // route in tenant-web.php). Authenticated users get audience scope
        // applied so members_only tenants still restrict to active members.
        if ($request->user() !== null) {
            AudienceScope::applyToQuery($query, 'recall', $request->user());
        }

        $page = $query->cursorPaginate(20);

        return ApiResponse::paginated(
            ['items' => RecallNoticeResource::collection($page->items())],
            $page
        );
    }

    public function show(Request $request, RecallNotice $recall): JsonResponse
    {
        abort_if($recall->status !== 'published', 404);

        // Anonymous users may view published recalls (public-safety content,
        // matches public web behavior). Audience scope only applies when a
        // user is authenticated and the tenant has scope=members_only.
        if ($request->user() !== null) {
            abort_if(! AudienceScope::userCanSee($request->user(), 'recall'), 403, 'RECALL_AUDIENCE_RESTRICTED');
        }

        $recall->load('items');

        return ApiResponse::success((new RecallNoticeResource($recall))->resolve());
    }
}
