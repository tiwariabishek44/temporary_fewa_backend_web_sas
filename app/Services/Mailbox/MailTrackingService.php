<?php

namespace App\Services\Mailbox;

use App\Models\MailMessage;
use App\Models\MailTrackingEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MailTrackingService
{
    /**
     * Generate a unique tracking hash for a message.
     */
    public function generateTrackingHash(): string
    {
        return md5(Str::uuid()->toString());
    }

    /**
     * Inject a 1x1 tracking pixel into HTML email body.
     */
    public function injectTrackingPixel(string $html, string $hash): string
    {
        $pixelUrl = route('mailbox.tracking.pixel', ['hash' => $hash]);
        $pixel = '<img src="'.htmlspecialchars($pixelUrl).'" width="1" height="1" alt="" style="display:none;" />';

        // Insert before closing </body> tag if present, otherwise append
        if (stripos($html, '</body>') !== false) {
            return str_ireplace('</body>', $pixel.'</body>', $html);
        }

        return $html.$pixel;
    }

    /**
     * Rewrite links in HTML to pass through click tracking.
     */
    public function rewriteLinks(string $html, string $hash): string
    {
        return preg_replace_callback(
            '/<a\s([^>]*?)href=["\']([^"\']+)["\']/i',
            function (array $matches) use ($hash) {
                $url = $matches[2];

                // Skip mailto:, tel:, #anchors, and tracking URLs
                if (preg_match('/^(mailto:|tel:|#|javascript:)/i', $url)) {
                    return $matches[0];
                }

                if (str_contains($url, '/tracking/')) {
                    return $matches[0];
                }

                $trackingUrl = route('mailbox.tracking.click', ['hash' => $hash]).'?url='.urlencode($url);

                return '<a '.$matches[1].'href="'.htmlspecialchars($trackingUrl).'"';
            },
            $html
        ) ?? $html;
    }

    /**
     * Record an email open event.
     */
    public function recordOpen(string $hash, Request $request): void
    {
        $message = MailMessage::where('tracking_hash', $hash)->first();

        if (! $message) {
            return;
        }

        MailTrackingEvent::create([
            'mail_message_id' => $message->id,
            'event_type' => 'open',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);

        // Update first open timestamp
        if (! $message->opened_at) {
            $message->update(['opened_at' => now()]);
        }
    }

    /**
     * Record a link click event.
     */
    public function recordClick(string $hash, string $url, Request $request): void
    {
        $message = MailMessage::where('tracking_hash', $hash)->first();

        if (! $message) {
            return;
        }

        MailTrackingEvent::create([
            'mail_message_id' => $message->id,
            'event_type' => 'click',
            'url' => $url,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);

        // Update first click timestamp
        if (! $message->clicked_at) {
            $message->update(['clicked_at' => now()]);
        }
    }
}
