<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chat-ban gate (AC-UGC-6 — Apple Guideline 1.2 moderation-SLA tooling). Blocks
 * the chat surface with HTTP 403 + error code CHAT_ACCESS_BANNED whenever the
 * authenticated user has been banned from chat by a moderator
 * ({@see \App\Services\Chat\ChatModerationService::banUser()}).
 *
 * Applied to the SAME chat-USE route subgroup as the EULA gate (`chat.eula`),
 * so a banned user cannot list / show / send / create / read chats — and thus
 * cannot trigger any outgoing message or push. The ban is CHAT-SCOPED: the user
 * may still use the rest of the app (this is not a full login disable), so this
 * gate is NOT applied app-wide.
 */
class EnsureNotChatBanned
{
    public const ERROR_CODE = 'CHAT_ACCESS_BANNED';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->isChatBanned()) {
            return ApiResponse::error(
                self::ERROR_CODE,
                __('chat.messages.banned'),
                [],
                403,
                [
                    'banned_at' => optional($user->chat_banned_at)->toIso8601String(),
                ]
            );
        }

        return $next($request);
    }
}
