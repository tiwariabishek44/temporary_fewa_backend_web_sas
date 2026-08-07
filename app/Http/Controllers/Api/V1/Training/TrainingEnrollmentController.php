<?php

namespace App\Http\Controllers\Api\V1\Training;

use App\Http\Controllers\Controller;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Services\Training\TrainingAccessService;
use App\Services\Training\TrainingEnrollmentService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrainingEnrollmentController extends Controller
{
    public function __construct(
        private TrainingAccessService $access,
        private TrainingEnrollmentService $enrollment,
    ) {}

    public function store(Request $request, string $slug): JsonResponse
    {
        $training = Training::query()->where('slug', $slug)->firstOrFail();
        $user = $request->user();

        if (! $this->access->canEnroll($user, $training)) {
            return ApiResponse::error('FORBIDDEN', __('messages.unauthorized'), status: 403);
        }

        $enrollment = $this->enrollment->enroll($user, $training);

        return ApiResponse::success($this->serialize($enrollment));
    }

    public function complete(Request $request, int $id): JsonResponse
    {
        $enrollment = TrainingEnrollment::query()->findOrFail($id);

        if ($enrollment->user_id !== $request->user()->id) {
            return ApiResponse::error('FORBIDDEN', __('messages.unauthorized'), status: 403);
        }

        $completed = $this->enrollment->complete($enrollment);

        return ApiResponse::success($this->serialize($completed));
    }

    public function index(Request $request): JsonResponse
    {
        $items = TrainingEnrollment::query()
            ->where('user_id', $request->user()->id)
            ->with('training')
            ->latest('enrolled_at')
            ->get()
            ->map(fn (TrainingEnrollment $e) => $this->serialize($e))
            ->all();

        return ApiResponse::success(
            ['items' => $items],
            ['count' => count($items)]
        );
    }

    public function certificate(Request $request, int $id): JsonResponse
    {
        $enrollment = TrainingEnrollment::query()->findOrFail($id);

        if ($enrollment->user_id !== $request->user()->id) {
            return ApiResponse::error('FORBIDDEN', __('messages.unauthorized'), status: 403);
        }

        if ($enrollment->certificate_issue_id === null) {
            return ApiResponse::error('NOT_FOUND', 'Certificate not yet issued', status: 404);
        }

        $issue = $enrollment->certificateIssue()->with('file')->first();

        return ApiResponse::success([
            'serial' => $issue?->serial,
            'download_url' => $issue?->file
                ? route('files.private', ['path' => $issue->file->path])
                : null,
        ]);
    }

    private function serialize(TrainingEnrollment $e): array
    {
        return [
            'id' => $e->id,
            'training_id' => $e->training_id,
            'training_slug' => $e->training?->slug,
            'training_title' => $e->training?->title_en,
            'enrolled_at' => optional($e->enrolled_at)->toIso8601String(),
            'completed_at' => optional($e->completed_at)->toIso8601String(),
            'certificate_issue_id' => $e->certificate_issue_id,
        ];
    }
}
