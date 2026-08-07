<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\File;
use App\Support\Members\MemberIdCardAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams the signed-in member's OWN rendered ID-card face (front|back).
 *
 * ── Why a streaming route and not base64 in the Blade ──────────────────────────
 * The rendered faces live on the `private` disk, so they are not URL-addressable
 * and the obvious shortcut is a `data:` URI. That shortcut is wrong here:
 *
 *  - Two ~1 MB PNGs become ~2.7 MB of base64 INSIDE the component's HTML, and
 *    Livewire re-serialises the rendered HTML into every snapshot — on a page
 *    that POLLS while the card is being prepared. The payload would be paid over
 *    and over.
 *  - A data: URI is uncacheable. A streamed URL is cached by the browser per
 *    face, so the second view of the card costs nothing.
 *  - Download becomes a native `Content-Disposition: attachment` instead of a
 *    JS/anchor dance (and public/member pages have no Alpine to do that dance).
 *
 * ── Why there is no id in the URL ─────────────────────────────────────────────
 * The route is `/dashboard/id-card/{side}` with `side` whitelisted to
 * `front|back`. There is NOTHING in the URL to tamper with: the issue is resolved
 * purely from `auth('web')->user()->member`. Member A and member B request the
 * byte-identical URL and each receive only their own bytes.
 *
 * This repo has a documented IDOR bug class (file-id resolvers that checked
 * scope/collection but never the requesting user), so ownership is re-asserted
 * here even though the resolution path cannot produce someone else's row:
 * recipient_type === 'member', recipient_id === the authed member's id, and
 * visible_to_member. Every miss is a 404 — never a 403 (which would confirm the
 * resource exists) and never a 500.
 */
class MemberIdCardImageController extends Controller
{
    /**
     * Browser-side cache lifetime. Paired with a `?v={id}-{updated_at}` buster on
     * the <img>/download URLs in the Blade: because a regenerate REFRESHES the
     * member's existing issue row in place (stable id), the URL alone would stay
     * identical after a regenerate and the browser would happily serve the old
     * card from cache. The version param changes with `updated_at`, so the new
     * card is fetched immediately while the unchanged card stays cached.
     */
    private const CACHE_SECONDS = 300;

    public function __invoke(Request $request, string $side): StreamedResponse
    {
        // Belt and braces: the route already constrains {side}, but never trust a
        // string that indexes into a file lookup.
        if (! in_array($side, ['front', 'back'], true)) {
            abort(404);
        }

        $user = Auth::guard('web')->user();
        $member = $user?->member;

        if ($member === null) {
            abort(404);
        }

        $issue = MemberIdCardAccess::currentIssue($user);

        if ($issue === null) {
            abort(404);
        }

        // Ownership + visibility, re-asserted against the authenticated member.
        if ($issue->recipient_type !== 'member'
            || (int) $issue->recipient_id !== (int) $member->id
            || ! $issue->visible_to_member
            || $issue->isRevoked()
            || $issue->isSuperseded()) {
            abort(404);
        }

        // Only a finished card streams. Pending/rendering/failed rows 404 rather
        // than leaking a half-written blob or a broken image.
        if (MemberIdCardAccess::renderState($issue) !== MemberIdCardAccess::STATE_READY) {
            abort(404);
        }

        $file = $side === 'front' ? $issue->file : $issue->backFile;

        if (! $file instanceof File) {
            abort(404);
        }

        $disk = Storage::disk($file->disk);

        // A File row can outlive its blob. 404 beats a 500 or an empty stream.
        if (! $disk->exists($file->path)) {
            abort(404);
        }

        $filename = sprintf('%s-%s.png', $issue->serial ?: 'id-card', $side);

        $headers = [
            'Content-Type' => $file->mime_type ?: 'image/png',
            // `private`: a shared/CDN cache must never hold one member's card.
            'Cache-Control' => 'private, max-age='.self::CACHE_SECONDS,
        ];

        // `?download=1` → attachment (the Download affordance). Default → inline,
        // which is what the <img> tags use. The flag only picks a
        // Content-Disposition; it is not part of any authorization decision.
        return $request->boolean('download')
            ? $disk->download($file->path, $filename, $headers)
            : $disk->response($file->path, $filename, $headers);
    }
}
