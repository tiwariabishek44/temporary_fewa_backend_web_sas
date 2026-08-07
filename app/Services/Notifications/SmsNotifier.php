<?php

namespace App\Services\Notifications;

use App\Models\Notification;
use App\Models\User;
use App\Services\Notifications\Exceptions\NotificationChannelException;
use App\Support\Phone\Exceptions\InvalidPhoneNumberException;
use App\Support\Phone\PhoneNumber;
use App\Support\Sms\Contracts\SmsClient;

class SmsNotifier
{
    public function __construct(private readonly SmsClient $client) {}

    /**
     * @return array<string, mixed>
     */
    public function send(Notification $notification, User $user, ?string $idempotencyKey = null): array
    {
        // Belt-and-suspenders for account removal: an anonymized/removed user
        // (null phone, inactive, or soft-deleted) must never receive SMS, even
        // if future code reintroduces a phone-like value. Skip silently.
        if (! $user->canBeNotified()) {
            return [];
        }

        $enabled = (bool) config('notifications.sms.enabled', false);

        if (! $enabled) {
            throw new NotificationChannelException('SMS channel is disabled.');
        }

        $phone = $user->phone;

        if (! $phone) {
            throw new NotificationChannelException('User does not have a phone number.');
        }

        try {
            $recipient = PhoneNumber::assertTenDigits($phone);
        } catch (InvalidPhoneNumberException) {
            throw new NotificationChannelException(__('notifications.errors.sms_invalid_phone'));
        }

        $message = $notification->body_en ?: $notification->body_ne ?: $notification->title_en ?: '';

        if ($message === '') {
            throw new NotificationChannelException('Notification payload missing SMS body.');
        }

        return $this->client->send([$recipient], $message, $idempotencyKey)->toArray();
    }
}
