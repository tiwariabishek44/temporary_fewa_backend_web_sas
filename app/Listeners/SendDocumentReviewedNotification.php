<?php

namespace App\Listeners;

use App\Events\DocumentReviewed;
use App\Models\MemberDocument;
use App\Models\MembershipRequestDocument;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendDocumentReviewedNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(DocumentReviewed $event): void
    {
        $document = $event->document;
        $link = route('dashboard.documents.index');
        $userId = null;
        $documentType = null;

        if ($document instanceof MemberDocument) {
            $userId = $document->membership?->member?->user_id;
            $documentType = $document->documentType;
        } elseif ($document instanceof MembershipRequestDocument) {
            $userId = $document->membershipRequest?->user_id;
            $documentType = $document->documentType;
            $link = route('membership.request.show');
        }

        if (! $userId || ! $documentType) {
            return;
        }

        $docNameEn = $documentType->name_en ?? 'Document';
        $docNameNe = $documentType->name_ne ?? 'कागजात';

        $titleEn = 'Document Reviewed';
        $titleNe = 'कागजात समीक्षा';

        if ($event->newStatus === 'approved') {
            $bodyEn = "Your {$docNameEn} has been approved.";
            $bodyNe = "तपाईंको {$docNameNe} स्वीकृत भएको छ।";
        } elseif ($event->newStatus === 'rejected') {
            $bodyEn = "Your {$docNameEn} has been rejected. Please re-upload a valid document.";
            $bodyNe = "तपाईंको {$docNameNe} अस्वीकार गरिएको छ। कृपया मान्य कागजात पुन: अपलोड गर्नुहोस्।";
        } else {
            $bodyEn = "Your {$docNameEn} status has been updated to: {$event->newStatus}";
            $bodyNe = "तपाईंको {$docNameNe} स्थिति अद्यावधिक गरिएको छ: {$event->newStatus}";
        }

        $this->dispatcher->dispatch([
            'user_id' => $userId,
            'type' => 'document_reviewed',
            'title_en' => $titleEn,
            'title_ne' => $titleNe,
            'body_en' => $bodyEn,
            'body_ne' => $bodyNe,
            'link' => $link,
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH | NotificationDispatcher::CHANNEL_EMAIL,
        ]);
    }
}
