<?php

namespace App\Http\Controllers\Api\V1\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Chat\StoreUserBlockRequest;
use App\Models\User;
use App\Services\Chat\BlockService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * User-to-user blocking endpoints (AC-UGC-3 — Apple Guideline 1.2).
 *
 * Reachable under `module:chats` but deliberately NOT behind the `chat.eula`
 * gate: a user must be able to block / unblock / review blocks regardless of
 * whether they have accepted the chat EULA.
 */
class BlockController extends Controller
{
    public function __construct(private readonly BlockService $blocks) {}

    /**
     * List the users the caller has blocked (id + minimal profile).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $blockedIds = $this->blocks->blockedUserIds($user->id);

        $items = User::query()
            ->whereIn('id', $blockedIds)
            ->with('member:id,user_id,profile_photo_file_id,profile_photo_path')
            ->get(['id', 'name'])
            ->map(fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'avatar_url' => $u->member?->profilePhotoFile ? $u->member->profilePhotoUrl() : null,
            ])
            ->values();

        return ApiResponse::success(['items' => $items]);
    }

    /**
     * Block a user. Idempotent — re-blocking an already-blocked user is a no-op
     * and still returns 200.
     */
    public function store(StoreUserBlockRequest $request): JsonResponse
    {
        $user = $request->user();
        $targetId = (int) $request->validated()['user_id'];

        $this->blocks->block($user->id, $targetId);

        return ApiResponse::success([
            'blocked_user_id' => $targetId,
            'is_blocked' => true,
        ]);
    }

    /**
     * Unblock a user. Idempotent — unblocking a non-blocked user is a no-op.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        $caller = $request->user();

        $this->blocks->unblock($caller->id, $user->id);

        return ApiResponse::success([
            'blocked_user_id' => $user->id,
            'is_blocked' => false,
        ]);
    }
}
