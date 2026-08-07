<?php

namespace App\Services\Professionals;

use App\Models\AdminUser;
use App\Models\Professional;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Facades\DB;

class ProfessionalApprovalService
{
    public function __construct(private NotificationDispatcher $notifications) {}

    public function approve(Professional $pro, AdminUser $admin): void
    {
        DB::transaction(function () use ($pro, $admin): void {
            $pro->fill([
                'status' => Professional::STATUS_APPROVED,
                'approved_at' => now(),
                'approved_by' => $admin->id,
                'rejection_reason' => null,
            ])->save();
        });

        $this->notify($pro, 'approved');
    }

    public function reject(Professional $pro, AdminUser $admin, string $reason): void
    {
        DB::transaction(function () use ($pro, $admin, $reason): void {
            $pro->fill([
                'status' => Professional::STATUS_REJECTED,
                'rejection_reason' => $reason,
                'approved_at' => null,
                'approved_by' => $admin->id,
            ])->save();
        });

        $this->notify($pro, 'rejected');
    }

    private function notify(Professional $pro, string $type): void
    {
        if ($pro->user_id === null) {
            return;
        }

        $isApproved = $type === 'approved';

        $this->notifications->dispatch([
            'user_id' => $pro->user_id,
            'topic' => 'professional.status',
            'type' => $type,
            'title_en' => $isApproved ? 'Application approved' : 'Application needs attention',
            'body_en' => $isApproved
                ? 'Your professional record was approved.'
                : 'Your application was rejected: '.($pro->rejection_reason ?? ''),
            'link' => '/professionals/me',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
