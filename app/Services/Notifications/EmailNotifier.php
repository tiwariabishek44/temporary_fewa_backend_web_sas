<?php

namespace App\Services\Notifications;

use App\Mail\NotificationMail;
use App\Models\Notification;
use App\Models\User;
use App\Services\Notifications\Exceptions\NotificationChannelException;
use Illuminate\Support\Facades\Mail;

class EmailNotifier
{
    public function send(Notification $notification, User $user): void
    {
        if (! $user->email) {
            throw new NotificationChannelException('User has no email address.');
        }

        if (! config('notifications.email.enabled', true)) {
            throw new NotificationChannelException('Email channel is disabled.');
        }

        Mail::to($user->email)->queue(new NotificationMail($notification, $user));
    }
}
