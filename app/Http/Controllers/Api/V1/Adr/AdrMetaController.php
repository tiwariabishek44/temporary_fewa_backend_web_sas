<?php

namespace App\Http\Controllers\Api\V1\Adr;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class AdrMetaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success([
            'enums' => config('adr.enums'),
            'attachments' => config('adr.attachments'),
            'field_limits' => config('adr.field_limits'),
        ]);
    }
}
