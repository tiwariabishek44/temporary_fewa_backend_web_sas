<?php

namespace App\Jobs;

use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendRenewalReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public Membership $membership,
        public Invoice $invoice,
        public int $daysBeforeExpiry
    ) {}

    public function handle(): void
    {
        $titleEn = match ($this->daysBeforeExpiry) {
            14 => 'Membership Renewal Reminder - 14 Days',
            3 => 'Membership Renewal Reminder - 3 Days',
            0 => 'Membership Renewal - Expires Today',
            default => sprintf('Membership Renewal Reminder - %d Days', $this->daysBeforeExpiry),
        };

        $titleNe = match ($this->daysBeforeExpiry) {
            14 => 'सदस्यता नवीकरण अनुस्मारक - १४ दिन',
            3 => 'सदस्यता नवीकरण अनुस्मारक - ३ दिन',
            0 => 'सदस्यता नवीकरण - आज समाप्त हुन्छ',
            default => sprintf('सदस्यता नवीकरण अनुस्मारक - %d दिन', $this->daysBeforeExpiry),
        };

        $bodyEn = sprintf(
            'Your membership expires on %s (%d days remaining). Please pay your renewal invoice (NPR %s) to continue your membership.',
            $this->membership->term_end?->format('Y-m-d'),
            $this->daysBeforeExpiry,
            number_format((float) $this->invoice->amount_npr, 2)
        );

        $bodyNe = sprintf(
            'तपाईंको सदस्यता %s मा समाप्त हुन्छ (%d दिन बाँकी)। आफ्नो सदस्यता जारी राख्न कृपया आफ्नो नवीकरण इनभ्वाइस (NPR %s) भुक्तान गर्नुहोस्।',
            $this->membership->term_end?->format('Y-m-d'),
            $this->daysBeforeExpiry,
            number_format((float) $this->invoice->amount_npr, 2)
        );

        Notification::create([
            'user_id' => $this->user->id,
            'topic' => 'renewal_reminder',
            'type' => 'renewal',
            'title_en' => $titleEn,
            'title_ne' => $titleNe,
            'body_en' => $bodyEn,
            'body_ne' => $bodyNe,
            'link' => route('dashboard.invoices.index'),
            'channel_mask' => 1, // In-app only (bit 0)
            'sent_at' => now(),
        ]);
    }
}
