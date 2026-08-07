<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Me\UpdatePharmacyDdaRequest;
use App\Http\Resources\Api\V1\PharmacyDdaResource;
use App\Models\PharmacyDdaInfo;
use App\Services\Members\MemberPharmacyDdaService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PharmacyDdaController extends Controller
{
    public function __construct(private readonly MemberPharmacyDdaService $service) {}

    public function show(Request $request): JsonResponse
    {
        $member = $request->user()->member;
        if ($member === null) {
            return ApiResponse::error('NOT_PHARMACY_MEMBER', 'Pharmacy member profile required.', [], 404);
        }

        $info = $this->service->get($member);

        return $this->respondWithInfo($info);
    }

    public function update(UpdatePharmacyDdaRequest $request): JsonResponse
    {
        $member = $request->user()->member;
        if ($member === null) {
            return ApiResponse::error('NOT_PHARMACY_MEMBER', 'Pharmacy member profile required.', [], 404);
        }

        $info = $this->service->upsert($member, $request->validated());

        return $this->respondWithInfo($info);
    }

    private function respondWithInfo(?PharmacyDdaInfo $info): JsonResponse
    {
        if ($info === null) {
            return response()->json([
                'data' => null,
                'meta' => [],
                'error' => null,
            ]);
        }

        return ApiResponse::success((new PharmacyDdaResource($info))->resolve());
    }
}
