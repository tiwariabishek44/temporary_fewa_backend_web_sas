<?php

namespace App\Http\Controllers\Admin\Mailbox;

use App\Http\Controllers\Controller;
use App\Services\Mailbox\MailTrackingService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;

class TrackingController extends Controller
{
    public function __construct(
        private readonly MailTrackingService $trackingService,
    ) {}

    /**
     * Serve a 1x1 transparent PNG and record an open event.
     */
    public function pixel(string $hash, Request $request): Response
    {
        $this->trackingService->recordOpen($hash, $request);

        // 1x1 transparent PNG
        $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        return response($pixel, 200, [
            'Content-Type' => 'image/png',
            'Content-Length' => strlen($pixel),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * Record a click event and redirect to the original URL.
     */
    public function click(string $hash, Request $request): RedirectResponse
    {
        $url = $request->query('url', '');

        // Prevent open redirect: only allow http(s) URLs
        if (! preg_match('/^https?:\/\//i', $url)) {
            abort(400, 'Invalid redirect URL.');
        }

        $this->trackingService->recordClick($hash, $url, $request);

        return redirect()->away($url);
    }
}
