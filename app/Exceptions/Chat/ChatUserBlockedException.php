<?php

namespace App\Exceptions\Chat;

use RuntimeException;

/**
 * Thrown when a chat action is attempted between two users where a block
 * exists in either direction (AC-UGC-3 — Apple Guideline 1.2 UGC requirement).
 * Mapped to a 403 with error code CHAT_USER_BLOCKED by the render handler in
 * bootstrap/app.php.
 */
class ChatUserBlockedException extends RuntimeException
{
    public const ERROR_CODE = 'CHAT_USER_BLOCKED';

    /**
     * Translation key for the user-safe message. Resolved by the render
     * handler in bootstrap/app.php; the constructor stays free of the
     * translator so the exception can be thrown from pure (non-container)
     * contexts such as unit tests.
     */
    public const MESSAGE_KEY = 'chat.messages.user_blocked';

    public function __construct(string $message = '')
    {
        parent::__construct($message, 403);
    }
}
