<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Site\ContactMessageRequest;
use App\Models\ContactMessage;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class ContactMessageController extends Controller
{
    public function __invoke(ContactMessageRequest $request): JsonResponse
    {
        $locale = request('lang', app()->getLocale());

        $data = $request->validated();

        ContactMessage::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'message' => $data['message'],
            'ip_address' => $request->ip(),
            'submitted_at' => now(),
        ]);

        return ApiResponse::success([
            'message' => trans('cms.contact.api_thank_you', [], $locale),
        ], [], 201);
    }
}
