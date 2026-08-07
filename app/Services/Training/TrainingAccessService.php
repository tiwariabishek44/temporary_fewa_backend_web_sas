<?php

namespace App\Services\Training;

use App\Models\Training;
use App\Models\User;

class TrainingAccessService
{
    public function canView(?User $user, Training $training): bool
    {
        if (! $training->is_published) {
            return false;
        }

        return match ($training->access_tier) {
            Training::TIER_PUBLIC => true,
            Training::TIER_REGISTERED => $user !== null,
            Training::TIER_MEMBER => $this->userIsMember($user),
            default => false,
        };
    }

    public function canEnroll(?User $user, Training $training): bool
    {
        if ($user === null || ! $training->is_published) {
            return false;
        }

        return match ($training->access_tier) {
            Training::TIER_PUBLIC, Training::TIER_REGISTERED => true,
            Training::TIER_MEMBER => $this->userIsMember($user),
            default => false,
        };
    }

    private function userIsMember(?User $user): bool
    {
        return $user !== null && $user->member()->exists();
    }
}
