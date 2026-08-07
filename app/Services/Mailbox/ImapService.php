<?php

namespace App\Services\Mailbox;

use App\Models\AdminMailAccount;
use App\Models\MailAttachment;
use App\Models\MailMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\Message;

class ImapService
{
    /**
     * Create an IMAP client from the admin's mail account credentials.
     */
    public function createClient(AdminMailAccount $account): Client
    {
        $cm = new ClientManager;

        $client = $cm->make([
            'host' => $account->imap_host,
            'port' => $account->imap_port,
            'encryption' => $account->imap_encryption === 'none' ? false : $account->imap_encryption,
            'validate_cert' => true,
            'username' => $account->imap_username,
            'password' => $account->imap_password, // Auto-decrypted by encrypted cast
            'protocol' => 'imap',
            'authentication' => null,
            'timeout' => 30,
        ]);

        $client->connect();

        return $client;
    }

    /**
     * Test IMAP connection.
     */
    public function testConnection(AdminMailAccount $account): bool
    {
        try {
            $client = $this->createClient($account);
            $client->disconnect();

            return true;
        } catch (Throwable $e) {
            Log::warning('IMAP connection test failed', [
                'admin_user_id' => $account->admin_user_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Get all IMAP folders.
     *
     * @return Collection<int, array{name: string, full_name: string, children: int}>
     */
    public function getFolders(AdminMailAccount $account): Collection
    {
        $client = $this->createClient($account);

        try {
            $folders = $client->getFolders(false);

            return collect($folders)->map(fn (Folder $folder) => [
                'name' => $folder->name,
                'full_name' => $folder->full_name,
                'children' => $folder->children->count(),
            ]);
        } finally {
            $client->disconnect();
        }
    }

    /**
     * Get messages from a folder (headers only for listing).
     *
     * @return array{messages: Collection, total: int}
     */
    public function getMessages(AdminMailAccount $account, string $folderName = 'INBOX', int $page = 1, int $perPage = 25): array
    {
        $client = $this->createClient($account);

        try {
            $folder = $client->getFolderByName($folderName);

            if (! $folder) {
                return ['messages' => collect(), 'total' => 0];
            }

            $query = $folder->messages()->all();
            $query->setFetchBody(false);
            $query->leaveUnread();

            $allMessages = $query->get();
            $total = $allMessages->count();

            $paginated = $allMessages->reverse()
                ->slice(($page - 1) * $perPage, $perPage)
                ->values();

            $messages = $paginated->map(fn (Message $msg) => [
                'uid' => $msg->getUid(),
                'subject' => (string) $msg->getSubject(),
                'from' => $msg->getFrom()->first()?->mail ?? '',
                'from_name' => $msg->getFrom()->first()?->personal ?? '',
                'date' => $msg->getDate()?->toDate(),
                'is_seen' => $msg->getFlags()->contains('Seen'),
                'has_attachments' => $msg->hasAttachments(),
            ]);

            return ['messages' => $messages, 'total' => $total];
        } finally {
            $client->disconnect();
        }
    }

    /**
     * Get a single full message by UID.
     */
    public function getMessage(AdminMailAccount $account, string $folderName, int $uid): ?array
    {
        $client = $this->createClient($account);

        try {
            $folder = $client->getFolderByName($folderName);

            if (! $folder) {
                return null;
            }

            $message = $folder->messages()->getMessageByUid($uid);

            if (! $message) {
                return null;
            }

            $attachments = $message->hasAttachments()
                ? collect($message->getAttachments())->map(fn ($att) => [
                    'name' => $att->getName(),
                    'mime' => $att->getMimeType(),
                    'size' => $att->getSize(),
                    'content' => base64_encode($att->getContent()),
                ])->all()
                : [];

            return [
                'uid' => $message->getUid(),
                'message_id' => (string) $message->getMessageId(),
                'in_reply_to' => (string) $message->getInReplyTo(),
                'subject' => (string) $message->getSubject(),
                'from' => $message->getFrom()->first()?->mail ?? '',
                'from_name' => $message->getFrom()->first()?->personal ?? '',
                'to' => collect($message->getTo()->toArray())->map(fn ($addr) => [
                    'email' => $addr->mail ?? '',
                    'name' => $addr->personal ?? '',
                ])->all(),
                'cc' => collect($message->getCc()->toArray())->map(fn ($addr) => [
                    'email' => $addr->mail ?? '',
                    'name' => $addr->personal ?? '',
                ])->all(),
                'date' => $message->getDate()?->toDate(),
                'body_html' => $message->getHTMLBody() ?: null,
                'body_text' => $message->getTextBody() ?: null,
                'is_seen' => $message->getFlags()->contains('Seen'),
                'attachments' => $attachments,
            ];
        } finally {
            $client->disconnect();
        }
    }

    /**
     * Sync new messages from an IMAP folder into the local database.
     */
    public function syncFolder(AdminMailAccount $account, string $folderName = 'INBOX'): int
    {
        $client = $this->createClient($account);
        $synced = 0;

        try {
            $folder = $client->getFolderByName($folderName);

            if (! $folder) {
                return 0;
            }

            // Get the highest UID we already have for this folder
            $lastUid = MailMessage::query()
                ->where('admin_user_id', $account->admin_user_id)
                ->where('imap_folder', $folderName)
                ->max('imap_uid') ?? 0;

            $query = $folder->messages()->all();
            $query->leaveUnread();

            $messages = $query->get();

            foreach ($messages as $message) {
                /** @var Message $message */
                if ($message->getUid() <= $lastUid) {
                    continue;
                }

                $mailMessage = MailMessage::create([
                    'admin_user_id' => $account->admin_user_id,
                    'direction' => 'received',
                    'message_id' => (string) $message->getMessageId(),
                    'in_reply_to' => (string) $message->getInReplyTo() ?: null,
                    'imap_uid' => $message->getUid(),
                    'imap_folder' => $folderName,
                    'from_email' => $message->getFrom()->first()?->mail ?? '',
                    'from_name' => $message->getFrom()->first()?->personal ?? '',
                    'to_json' => collect($message->getTo()->toArray())->map(fn ($addr) => [
                        'email' => $addr->mail ?? '',
                        'name' => $addr->personal ?? '',
                    ])->all(),
                    'cc_json' => collect($message->getCc()->toArray())->map(fn ($addr) => [
                        'email' => $addr->mail ?? '',
                        'name' => $addr->personal ?? '',
                    ])->all() ?: null,
                    'subject' => (string) $message->getSubject(),
                    'body_html' => $message->getHTMLBody() ?: null,
                    'body_text' => $message->getTextBody() ?: null,
                    'status' => 'sent',
                    'received_at' => $message->getDate()?->toDate(),
                ]);

                // Save attachments to filesystem
                if ($message->hasAttachments()) {
                    foreach ($message->getAttachments() as $attachment) {
                        $dir = "mail-attachments/{$account->admin_user_id}/{$mailMessage->id}";
                        $filename = $attachment->getName() ?: 'attachment';
                        $path = "{$dir}/{$filename}";

                        Storage::disk('private')->put($path, $attachment->getContent());

                        MailAttachment::create([
                            'mail_message_id' => $mailMessage->id,
                            'filename' => $filename,
                            'mime_type' => $attachment->getMimeType() ?? 'application/octet-stream',
                            'size_bytes' => $attachment->getSize() ?? strlen($attachment->getContent()),
                            'storage_path' => $path,
                        ]);
                    }
                }

                $synced++;
            }

            $account->update(['last_synced_at' => now()]);

            return $synced;
        } finally {
            $client->disconnect();
        }
    }
}
