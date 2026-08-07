<?php

namespace App\Mail;

use App\Models\Notification;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class NotificationMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public Notification $notification,
        public User $recipient,
    ) {}

    public function build(): self
    {
        $locale = $this->recipient->preferred_locale ?: app()->getLocale();

        $this->notification->loadMissing('notice');

        $title = $this->notification->localizedTitle($locale) ?? $this->notification->title_en ?? $this->notification->title_ne ?? '';
        $body = $this->notification->localizedBody($locale) ?? '';

        $environment = $this->notification->notice?->delivery_environment ?? 'production';
        $channels = $this->channelsFromMask($this->notification->channel_mask, $locale);

        $subject = $title ?: __('notifications.mail.subject', locale: $locale);

        return $this->subject($subject)
            ->view('emails.notifications.notice', [
                'title' => $title ?: __('notifications.feed.no_title', locale: $locale),
                'body' => $body ?: __('notifications.feed.page_subtitle', locale: $locale),
                'link' => $this->notification->link,
                'recipient' => $this->recipient,
                'environmentLabel' => __('notices.admin.environments.'.$environment, locale: $locale),
                'channelsLabel' => $channels,
                // The mail footer says "your account is registered with :name".
                // That name MUST be this tenant's, not the founding client's —
                // the shared ne string used to hardcode "काठमाडौँ मदिरा संघ" and
                // mailed it to every tenant's members. This mailable is queued;
                // QueueTenancyBootstrapper re-initializes tenancy before render,
                // so Settings resolves the correct tenant here.
                //
                // $locale is the RECIPIENT's locale. It is passed to the view
                // because the view's own __() calls would otherwise render in
                // the queue worker's app locale — which would pair a Nepali
                // sentence with an English org name (or vice versa).
                'orgName' => Settings::orgName($locale),
                'locale' => $locale,
            ]);
    }

    private function channelsFromMask(int $mask, string $locale): string
    {
        $channels = ['in_app'];

        if ($mask & NotificationDispatcher::CHANNEL_PUSH) {
            $channels[] = 'push';
        }

        if ($mask & NotificationDispatcher::CHANNEL_SMS) {
            $channels[] = 'sms';
        }

        if ($mask & NotificationDispatcher::CHANNEL_EMAIL) {
            $channels[] = 'email';
        }

        return collect($channels)->map(fn ($channel) => trans('notices.channels.'.$channel, locale: $locale))->implode(', ');
    }
}
