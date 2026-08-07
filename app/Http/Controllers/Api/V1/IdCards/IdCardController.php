<?php

namespace App\Http\Controllers\Api\V1\IdCards;

use App\Http\Controllers\Controller;
use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\Member;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IdCardController extends Controller
{
    /**
     * Signed-image URL lifetime (minutes). Long enough for a Flutter
     * Image.network / CachedNetworkImage to load (and briefly re-load on a
     * scroll-back) without an auth header, short enough that a leaked URL
     * stops working quickly.
     */
    private const IMAGE_URL_TTL_MINUTES = 45;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $memberId = $user->member?->id;

        if (! $memberId) {
            return ApiResponse::paginated([
                'items' => [],
            ], null, [
                'page_size' => $request->integer('page_size', 10),
            ]);
        }

        $pageSize = max(5, min($request->integer('page_size', 10), 50));

        $idCards = IdCardIssue::query()
            ->where('recipient_type', 'member')
            ->where('recipient_id', $memberId)
            ->where('visible_to_member', true)
            ->where('status', IdCardIssue::STATUS_GENERATED)
            ->latest('issued_at')
            ->cursorPaginate($pageSize);

        $items = $idCards->map(fn (IdCardIssue $issue) => $this->transformIdCard($issue))->values();

        return ApiResponse::paginated([
            'items' => $items,
        ], $idCards, [
            'page_size' => $idCards->perPage(),
        ]);
    }

    /**
     * Companion endpoint for the mobile app: the CURRENT member's LATEST issue
     * REGARDLESS of render status. Unlike index() (which filters to
     * STATUS_GENERATED and therefore renders a still-generating card invisible),
     * this exposes an explicit `status` so the app can show a "generating"
     * skeleton, the finished card, or a failure/empty state.
     *
     * "Current" excludes superseded (a newer regenerate replaced it) and revoked
     * cards via scopeCurrent(), so a regenerate's newest row wins and a revoked
     * card is never served — the app auto-reflects admin regenerate/revoke on its
     * next fetch without any envelope-shape change.
     *
     * Image URLs are short-lived SIGNED URLs (no bearer needed) so a plain
     * Image.network / CachedNetworkImage can load them; they are non-null only
     * once the card is `ready` and the file exists on disk.
     */
    public function me(Request $request): JsonResponse
    {
        $memberId = $request->user()?->member?->id;

        if (! $memberId) {
            return ApiResponse::success(['id_card' => $this->emptyIdCard()]);
        }

        $issue = IdCardIssue::query()
            ->where('recipient_type', 'member')
            ->where('recipient_id', $memberId)
            ->where('visible_to_member', true)
            ->current()
            ->latest('id')
            ->first();

        if (! $issue) {
            return ApiResponse::success(['id_card' => $this->emptyIdCard()]);
        }

        return ApiResponse::success(['id_card' => $this->transformMeIdCard($issue)]);
    }

    /**
     * Stream the front-face PNG for a signed URL (no bearer auth). The route's
     * `signed` middleware validates the signature — that signature is the
     * capability, minted by me() only for the owning member.
     */
    public function imageFront(IdCardIssue $idCardIssue): StreamedResponse
    {
        return $this->streamImage($idCardIssue, $idCardIssue->file, 'front');
    }

    public function imageBack(IdCardIssue $idCardIssue): StreamedResponse
    {
        return $this->streamImage($idCardIssue, $idCardIssue->backFile, 'back');
    }

    public function download(Request $request, IdCardIssue $idCardIssue): StreamedResponse
    {
        if (! $this->issueBelongsToUser($idCardIssue, $request->user()?->id)) {
            abort(404);
        }

        $file = $idCardIssue->file;

        if (! $file) {
            abort(404);
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            abort(404);
        }

        return $disk->download($file->path, sprintf('%s-front.png', $idCardIssue->serial));
    }

    public function downloadBack(Request $request, IdCardIssue $idCardIssue): StreamedResponse
    {
        if (! $this->issueBelongsToUser($idCardIssue, $request->user()?->id)) {
            abort(404);
        }

        $file = $idCardIssue->backFile;

        if (! $file) {
            abort(404);
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            abort(404);
        }

        return $disk->download($file->path, sprintf('%s-back.png', $idCardIssue->serial));
    }

    private function transformIdCard(IdCardIssue $issue): array
    {
        return [
            'id' => $issue->id,
            'serial' => $issue->serial,
            'issued_at' => optional($issue->issued_at)->toIso8601String(),
            'valid_from' => optional($issue->valid_from)->toDateString(),
            'valid_until' => optional($issue->valid_until)->toDateString(),
            'is_expired' => $issue->isExpired(),
            'is_lifetime' => $issue->valid_until === null,
            'status' => $issue->status,
            'has_back' => (bool) $issue->back_file_id,
            'file_id' => $issue->file_id,
            'download_url' => route('api.v1.id-cards.download', $issue),
            'download_back_url' => $issue->back_file_id ? route('api.v1.id-cards.download-back', $issue) : null,
            'verification_url' => $issue->verificationUrl(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function transformMeIdCard(IdCardIssue $issue): array
    {
        $status = $this->deriveStatus($issue);
        $ready = $status === 'ready';

        return [
            'status' => $status,
            'serial' => $issue->serial,
            'issued_at' => optional($issue->issued_at)->toIso8601String(),
            'valid_from' => optional($issue->valid_from)->toDateString(),
            'valid_until' => optional($issue->valid_until)->toDateString(),
            'is_lifetime' => $issue->valid_until === null,
            'has_back' => (bool) $issue->back_file_id,
            'front_url' => $ready ? $this->signedImageUrl($issue, 'front') : null,
            'back_url' => ($ready && $issue->back_file_id) ? $this->signedImageUrl($issue, 'back') : null,
            'verification_url' => $issue->verificationUrl(),
        ];
    }

    /**
     * Empty/none shape — same keys as a real card so the Flutter client parses
     * one consistent model. `status: "none"` means "this member has no ID card".
     *
     * @return array<string, mixed>
     */
    private function emptyIdCard(): array
    {
        return [
            'status' => 'none',
            'serial' => null,
            'issued_at' => null,
            'valid_from' => null,
            'valid_until' => null,
            'is_lifetime' => false,
            'has_back' => false,
            'front_url' => null,
            'back_url' => null,
            'verification_url' => null,
        ];
    }

    /**
     * Map the internal issue state to the app-facing status:
     *  - generated                       → "ready"
     *  - draft + render failure signal   → "failed"
     *  - draft + render pending/rendering→ "generating"
     */
    private function deriveStatus(IdCardIssue $issue): string
    {
        if ($issue->status === IdCardIssue::STATUS_GENERATED) {
            return 'ready';
        }

        if ($issue->render_status === 'failed'
            || $issue->render_error !== null
            || $issue->failure_reason !== null) {
            return 'failed';
        }

        return 'generating';
    }

    /**
     * Short-lived signed URL for a card face, or null when the file is missing.
     */
    private function signedImageUrl(IdCardIssue $issue, string $side): ?string
    {
        $file = $side === 'front' ? $issue->file : $issue->backFile;

        if (! $file) {
            return null;
        }

        if (! Storage::disk($file->disk)->exists($file->path)) {
            return null;
        }

        $route = $side === 'front'
            ? 'api.v1.id-cards.image.front'
            : 'api.v1.id-cards.image.back';

        return URL::temporarySignedRoute(
            $route,
            now()->addMinutes(self::IMAGE_URL_TTL_MINUTES),
            ['idCardIssue' => $issue->id],
        );
    }

    private function streamImage(IdCardIssue $issue, ?File $file, string $side): StreamedResponse
    {
        // The `signed` middleware already validated the signature (the capability
        // minted for the owning member). Defence in depth: only a member-visible,
        // fully generated card is streamable.
        if ($issue->recipient_type !== 'member'
            || ! $issue->visible_to_member
            || $issue->status !== IdCardIssue::STATUS_GENERATED
            || ! $file) {
            abort(404);
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            abort(404);
        }

        return $disk->response($file->path, sprintf('%s-%s.png', $issue->serial, $side), [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    private function issueBelongsToUser(IdCardIssue $issue, ?int $userId): bool
    {
        if (! $userId || $issue->recipient_type !== 'member') {
            return false;
        }

        $member = Member::find($issue->recipient_id);

        return $member && $member->user_id === $userId;
    }
}
