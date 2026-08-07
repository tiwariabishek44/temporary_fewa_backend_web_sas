<?php

namespace App\Services\Support;

use App\Events\SupportTicketCreated;
use App\Events\SupportTicketReplied;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupportTicketService
{
    public function createTicket(User $user, array $payload): SupportTicket
    {
        $ticket = DB::transaction(function () use ($user, $payload): SupportTicket {
            $ticket = SupportTicket::query()->create([
                'reference' => $this->generateReference(),
                'user_id' => $user->id,
                'member_id' => $user->member?->id,
                'subject' => $payload['subject'],
                'category' => $payload['category'] ?? SupportTicket::CATEGORY_GENERAL,
                'status' => SupportTicket::STATUS_PENDING_ADMIN,
            ]);

            $this->storeMessage(
                $ticket,
                senderType: 'user',
                body: $payload['message'],
                attachmentFileId: $payload['attachment_file_id'] ?? null,
                senderUserId: $user->id
            );

            return $ticket->fresh(['messages']);
        });

        // Confirm to the member that their ticket has been raised (queued listener).
        SupportTicketCreated::dispatch($ticket);

        return $ticket;
    }

    public function addUserMessage(SupportTicket $ticket, User $user, array $payload): SupportTicketMessage
    {
        return DB::transaction(function () use ($ticket, $user, $payload): SupportTicketMessage {
            $message = $this->storeMessage(
                $ticket,
                senderType: 'user',
                body: $payload['message'],
                attachmentFileId: $payload['attachment_file_id'] ?? null,
                senderUserId: $user->id
            );

            $ticket->forceFill([
                'status' => SupportTicket::STATUS_PENDING_ADMIN,
            ])->save();

            return $message;
        });
    }

    public function addAdminMessage(SupportTicket $ticket, AdminUser $adminUser, array $payload): SupportTicketMessage
    {
        $message = DB::transaction(function () use ($ticket, $adminUser, $payload): SupportTicketMessage {
            $message = $this->storeMessage(
                $ticket,
                senderType: 'admin',
                body: $payload['message'],
                attachmentFileId: $payload['attachment_file_id'] ?? null,
                senderAdminId: $adminUser->id
            );

            $ticket->forceFill([
                'status' => SupportTicket::STATUS_WAITING_MEMBER,
            ])->save();

            return $message;
        });

        // Notify the ticket owner that support has replied (queued listener).
        SupportTicketReplied::dispatch($ticket, $message);

        return $message;
    }

    protected function storeMessage(
        SupportTicket $ticket,
        string $senderType,
        string $body,
        ?int $attachmentFileId = null,
        ?int $senderUserId = null,
        ?int $senderAdminId = null
    ): SupportTicketMessage {
        if ($attachmentFileId) {
            $this->validateAttachment($attachmentFileId);
        }

        /** @var SupportTicketMessage $message */
        $message = $ticket->messages()->create([
            'sender_type' => $senderType,
            'sender_user_id' => $senderUserId,
            'sender_admin_id' => $senderAdminId,
            'body' => $body,
            'attachment_file_id' => $attachmentFileId,
        ]);

        return $message;
    }

    protected function validateAttachment(int $fileId): void
    {
        /** @var File|null $file */
        $file = File::query()->find($fileId);

        if (! $file || $file->scope !== 'private') {
            throw ValidationException::withMessages([
                'attachment_file_id' => [__('Selected attachment is invalid.')],
            ]);
        }
    }

    protected function generateReference(): string
    {
        do {
            $reference = strtoupper(Str::random(3)).'-'.now()->format('Ymd').'-'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        } while (SupportTicket::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
