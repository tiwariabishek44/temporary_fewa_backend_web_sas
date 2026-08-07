<?php

namespace App\Http\Controllers\Api\V1\Professionals;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProfessionalResource;
use App\Models\Professional;
use App\Services\Professionals\ProfessionalRegistrationService;
use App\Support\Api\ApiResponse;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ApiMyProfessionalController extends Controller
{
    public function __construct(private ProfessionalRegistrationService $service) {}

    public function apply(Request $request): JsonResponse
    {
        try {
            $pro = $this->service->apply($request->user(), $request->all());
        } catch (DomainException $e) {
            return ApiResponse::error('CONFLICT', $e->getMessage(), [], 409);
        } catch (ValidationException $e) {
            return ApiResponse::error('VALIDATION', 'Invalid payload', $e->errors(), 422);
        }

        $pro->load('category.fieldDefinitions');
        return ApiResponse::success(
            (new ProfessionalResource($pro))->withCustom()->resolve($request),
            [],
            201
        );
    }

    public function me(Request $request): JsonResponse
    {
        $pro = Professional::query()
            ->where('user_id', $request->user()->id)
            ->with('category.fieldDefinitions')
            ->firstOrFail();

        return ApiResponse::success((new ProfessionalResource($pro))->withCustom()->resolve($request));
    }

    public function patchMe(Request $request): JsonResponse
    {
        $pro = Professional::query()
            ->where('user_id', $request->user()->id)
            ->with('category.fieldDefinitions')
            ->firstOrFail();

        try {
            $pro = $this->service->updateOwn($pro, $request->all());
        } catch (DomainException $e) {
            return ApiResponse::error('FORBIDDEN', $e->getMessage(), [], 403);
        } catch (ValidationException $e) {
            return ApiResponse::error('VALIDATION', 'Invalid payload', $e->errors(), 422);
        }

        $pro->load('category.fieldDefinitions');
        return ApiResponse::success((new ProfessionalResource($pro))->withCustom()->resolve($request));
    }
}
