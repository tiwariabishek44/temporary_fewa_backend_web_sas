<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __invoke(Request $request)
    {
        if (! $request->header('X-Signature')) {
            return ApiResponse::error('WEBHOOK_INVALID_SIGNATURE', __('Webhook signature missing.'), [], 400);
        }

        // TODO: Implement gateway-specific signature validation and payment reconciliation.

        return ApiResponse::success([
            'received' => true,
        ], status: 202);
    }
}
