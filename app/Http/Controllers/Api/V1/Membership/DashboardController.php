<?php

namespace App\Http\Controllers\Api\V1\Membership;

use App\Http\Controllers\Controller;
use App\Services\Membership\DashboardAggregateService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardAggregateService $dashboard) {}

    public function __invoke(): JsonResponse
    {
        $locale = request()->input('lang', app()->getLocale());
        $data = $this->dashboard->build(request()->user(), $locale);

        return ApiResponse::success([
            'dashboard' => $data,
        ]);
    }
}
