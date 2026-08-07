<?php

namespace App\Services\Chat;

use App\Exceptions\Chat\ChatMessageBlockedException;

/**
 * Server-side chat content filter (AC-UGC-1 — Apple Guideline 1.2 UGC
 * requirement). Rejects a message body that contains any config-driven
 * banned term, using case-insensitive, word-boundary matching so that
 * innocent words merely containing a banned substring (the "Scunthorpe
 * problem") are not flagged.
 *
 * The blocklist + enabled flag are injected (defaulting to config/chat.php)
 * so the filter is exercisable as a pure unit, and so non-HTTP callers are
 * protected — the gate lives at the service layer, not in an HTTP rule.
 */
class ChatContentModerationService
{
    /** @var list<string> */
    private array $blocklist;

    private bool $enabled;

    /**
     * @param  list<string>|null  $blocklist
     */
    public function __construct(?array $blocklist = null, ?bool $enabled = null)
    {
        $this->blocklist = $blocklist ?? (array) config('chat.moderation.blocklist', []);
        $this->enabled = $enabled ?? (bool) config('chat.moderation.enabled', true);
    }

    /**
     * Throw when the body contains a banned term; no-op when clean or disabled.
     *
     * @throws ChatMessageBlockedException
     */
    public function assertClean(string $body): void
    {
        if ($this->contains($body)) {
            throw new ChatMessageBlockedException;
        }
    }

    /**
     * Whether the body contains any blocklisted term (case-insensitive,
     * word-boundary). Returns false when moderation is disabled.
     */
    public function contains(string $body): bool
    {
        if (! $this->enabled) {
            return false;
        }

        $normalized = trim($body);

        if ($normalized === '') {
            return false;
        }

        foreach ($this->blocklist as $term) {
            $term = trim((string) $term);

            if ($term === '') {
                continue;
            }

            // \b word boundaries make "cunt" match in "you cunt" but NOT in
            // "Scunthorpe"; the /iu flags give case-insensitive, UTF-8 matching.
            $pattern = '/\b'.preg_quote($term, '/').'\b/iu';

            if (preg_match($pattern, $normalized) === 1) {
                return true;
            }
        }

        return false;
    }
}
