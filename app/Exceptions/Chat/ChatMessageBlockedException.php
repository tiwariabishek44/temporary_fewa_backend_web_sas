<?php

namespace App\Exceptions\Chat;

use RuntimeException;

/**
 * Thrown when a chat message body fails the server-side content filter
 * (AC-UGC-1 — Apple Guideline 1.2 UGC requirement). Mapped to a 422 with
 * error code CHAT_MESSAGE_BLOCKED by the render handler in bootstrap/app.php.
 */
class ChatMessageBlockedException extends RuntimeException
{
    public const ERROR_CODE = 'CHAT_MESSAGE_BLOCKED';

    /**
     * Translation key for the user-safe message. The render handler in
     * bootstrap/app.php resolves this to a localized string; the constructor
     * stays free of the translator so the exception can be thrown from pure
     * (non-container) contexts such as unit tests.
     */
    public const MESSAGE_KEY = 'chat.messages.blocked';

    public function __construct(string $message = '')
    {
        parent::__construct($message, 422);
    }
}
