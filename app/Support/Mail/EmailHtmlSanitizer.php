<?php

declare(strict_types=1);

namespace App\Support\Mail;

use Mews\Purifier\Facades\Purifier;

/**
 * Sanitizes inbound email HTML before it is rendered in the admin mailbox.
 *
 * Inbound IMAP messages are fully attacker-controlled: anyone can email the
 * connected inbox. The raw `body_html` must therefore never reach the admin's
 * DOM unsanitized — doing so is a stored XSS (attacker JS running in the admin
 * session). This runs the body through the strict `email` HTMLPurifier profile
 * (see config/purifier.php), which whitelists only safe presentational tags and
 * strips <script>, all on* event handlers, <iframe>/<object>/<embed> and any
 * javascript:/data: URLs.
 *
 * Defense in depth: the sanitized output is ALSO rendered inside a sandboxed
 * <iframe srcdoc> (no `allow-scripts`) in the mailbox view, so even a Purifier
 * miss cannot execute script or navigate the parent window.
 */
class EmailHtmlSanitizer
{
    /**
     * Return a sanitized, safe-to-render HTML string for the given raw email
     * body. Null/blank input returns an empty string.
     */
    public static function sanitize(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        return (string) Purifier::clean($html, 'email');
    }
}
