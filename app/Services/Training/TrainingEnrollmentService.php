<?php

namespace App\Services\Training;

use App\Models\AdminUser;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use App\Services\Certificates\IssueService;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Facades\DB;

class TrainingEnrollmentService
{
    public function __construct(
        private IssueService $issueService,
        private ?NotificationDispatcher $dispatcher = null,
    ) {
        $this->dispatcher ??= app(NotificationDispatcher::class);
    }

    public function enroll(User $user, Training $training): TrainingEnrollment
    {
        return DB::transaction(function () use ($user, $training): TrainingEnrollment {
            $existing = TrainingEnrollment::query()
                ->where('training_id', $training->id)
                ->where('user_id', $user->id)
                ->first();

            if ($existing) {
                return $existing;
            }

            $enrollment = TrainingEnrollment::query()->create([
                'training_id' => $training->id,
                'user_id' => $user->id,
                'member_id' => $user->member?->id,
                'enrolled_at' => now(),
            ]);

            $this->dispatchEnrolled($enrollment, $user, $training);

            return $enrollment;
        });
    }

    public function complete(TrainingEnrollment $enrollment): TrainingEnrollment
    {
        if ($enrollment->completed_at !== null) {
            return $enrollment;
        }

        return DB::transaction(function () use ($enrollment): TrainingEnrollment {
            $enrollment->completed_at = now();

            $training = $enrollment->training()->with('certificateTemplate')->first();

            if ($training && $training->certificate_template_id !== null) {
                $issue = $this->issueService->createDraft(
                    template: $training->certificateTemplate,
                    payload: [
                        'training_id' => $training->id,
                        'training_title' => $training->title_en,
                        'completed_at' => $enrollment->completed_at->toIso8601String(),
                    ],
                    actor: $this->systemActor(),
                    memberId: $enrollment->member_id,
                );

                $enrollment->certificate_issue_id = $issue->id;
            }

            $enrollment->save();

            $this->dispatchCompleted($enrollment->fresh(), $training);

            return $enrollment->fresh();
        });
    }

    private function systemActor(): AdminUser
    {
        return AdminUser::query()->orderBy('id')->firstOrFail();
    }

    private function dispatchEnrolled(TrainingEnrollment $enrollment, User $user, Training $training): void
    {
        $title = $training->title_en ?: 'training';

        $this->dispatcher->dispatch([
            'user_id' => $user->id,
            'topic' => 'training',
            'type' => 'training_enrolled',
            'title_en' => 'Enrolled in training',
            'title_ne' => 'तालिममा भर्ना भयो',
            'body_en' => "You have been enrolled in: {$title}.",
            'body_ne' => "तपाईं भर्ना भएको तालिम: {$title}",
            'link' => '/trainings/'.$training->id,
            'data' => [
                'training_id' => (string) $training->id,
                'enrollment_id' => (string) $enrollment->id,
            ],
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }

    private function dispatchCompleted(TrainingEnrollment $enrollment, ?Training $training): void
    {
        $title = $training?->title_en ?: 'training';
        $trainingId = $enrollment->training_id;

        $this->dispatcher->dispatch([
            'user_id' => $enrollment->user_id,
            'topic' => 'training',
            'type' => 'training_completed',
            'title_en' => 'Training completed',
            'title_ne' => 'तालिम पूरा भयो',
            'body_en' => "You have completed: {$title}.",
            'body_ne' => "तपाईंले पूरा गर्नुभएको तालिम: {$title}",
            'link' => '/trainings/'.$trainingId,
            'data' => [
                'training_id' => (string) $trainingId,
                'enrollment_id' => (string) $enrollment->id,
                'certificate_issue_id' => $enrollment->certificate_issue_id
                    ? (string) $enrollment->certificate_issue_id
                    : null,
            ],
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
