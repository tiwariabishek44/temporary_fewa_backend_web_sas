<?php

namespace App\Livewire\Admin\Mailbox;

use App\Jobs\Mailbox\SendMailJob;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\MailAttachment;
use App\Models\MailMessage;
use App\Services\Mailbox\AdminMailService;
use App\Services\Mailbox\ContactService;
use App\Services\Mailbox\MailTrackingService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

class MailboxComposer extends Component
{
    use InteractsWithToasts, WithFileUploads;

    public string $recipientSearch = '';

    public array $to = [];

    public array $cc = [];

    public array $bcc = [];

    public string $subject = '';

    public string $bodyHtml = '';

    /** @var array<\Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $newAttachments = [];

    public bool $showCc = false;

    public bool $showBcc = false;

    public ?int $replyToId = null;

    public ?int $forwardId = null;

    public ?int $draftId = null;

    public array $searchResults = [];

    public function mount(?int $replyTo = null, ?int $forward = null, ?int $draft = null): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'mailbox.send'), 403);

        $mailService = app(AdminMailService::class);

        if ($replyTo) {
            $original = MailMessage::where('admin_user_id', $admin->id)->findOrFail($replyTo);
            $data = $mailService->prepareReply($admin, $original);
            $this->to = $data['to'];
            $this->subject = $data['subject'] ?? '';
            $this->bodyHtml = $data['body_html'] ?? '';
            $this->replyToId = $replyTo;
        } elseif ($forward) {
            $original = MailMessage::where('admin_user_id', $admin->id)->findOrFail($forward);
            $data = $mailService->prepareForward($admin, $original);
            $this->subject = $data['subject'] ?? '';
            $this->bodyHtml = $data['body_html'] ?? '';
            $this->forwardId = $forward;
        } elseif ($draft) {
            $draftMessage = MailMessage::where('admin_user_id', $admin->id)
                ->where('direction', 'draft')
                ->findOrFail($draft);
            $this->draftId = $draftMessage->id;
            $this->to = $draftMessage->to_json ?? [];
            $this->cc = $draftMessage->cc_json ?? [];
            $this->bcc = $draftMessage->bcc_json ?? [];
            $this->subject = $draftMessage->subject ?? '';
            $this->bodyHtml = $draftMessage->body_html ?? '';
            $this->showCc = ! empty($this->cc);
            $this->showBcc = ! empty($this->bcc);
        }
    }

    public function updatedRecipientSearch(): void
    {
        if (strlen($this->recipientSearch) < 2) {
            $this->searchResults = [];

            return;
        }

        $contactService = app(ContactService::class);
        $this->searchResults = $contactService->search(auth('admin')->user(), $this->recipientSearch)->all();
    }

    public function addRecipient(string $field, string $email, ?string $name = null): void
    {
        if (! in_array($field, ['to', 'cc', 'bcc'], true)) {
            return;
        }

        $email = trim($email);
        if ($email === '') {
            return;
        }

        // Prevent duplicates
        $existing = collect($this->{$field})->pluck('email')->all();
        if (in_array($email, $existing, true)) {
            return;
        }

        $this->{$field}[] = ['email' => $email, 'name' => $name ?? ''];
        $this->recipientSearch = '';
        $this->searchResults = [];
    }

    /**
     * Add a manually typed email (from Enter/comma key) to the To field.
     */
    public function addTypedRecipient(string $field, string $email): void
    {
        $email = trim($email, ' ,');
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $this->addRecipient($field, $email);
    }

    public function removeRecipient(string $field, int $index): void
    {
        if (! in_array($field, ['to', 'cc', 'bcc'], true)) {
            return;
        }

        unset($this->{$field}[$index]);
        $this->{$field} = array_values($this->{$field});
    }

    public function send(): void
    {
        $this->validate([
            'to' => ['required', 'array', 'min:1'],
            'to.*.email' => ['required', 'email'],
            'cc.*.email' => ['nullable', 'email'],
            'bcc.*.email' => ['nullable', 'email'],
            'subject' => ['required', 'string', 'max:500'],
            'newAttachments.*' => ['nullable', 'file', 'max:10240'], // 10MB per file
        ]);

        $admin = auth('admin')->user();
        $account = $admin->mailAccount;

        if (! $account || ! $account->is_verified) {
            $this->toastError(__('mailbox.errors.no_account'));

            return;
        }

        $trackingService = app(MailTrackingService::class);
        $trackingHash = $trackingService->generateTrackingHash();

        // Create or update message
        $messageData = [
            'admin_user_id' => $admin->id,
            'direction' => 'sent',
            'from_email' => $account->email_address,
            'from_name' => $account->display_name ?? $admin->name,
            'to_json' => $this->to,
            'cc_json' => ! empty($this->cc) ? $this->cc : null,
            'bcc_json' => ! empty($this->bcc) ? $this->bcc : null,
            'subject' => $this->subject,
            'body_html' => $this->bodyHtml,
            'body_text' => strip_tags($this->bodyHtml),
            'status' => 'queued',
            'tracking_hash' => $trackingHash,
            'in_reply_to' => $this->replyToId
                ? MailMessage::find($this->replyToId)?->message_id
                : null,
        ];

        if ($this->draftId) {
            $message = MailMessage::where('admin_user_id', $admin->id)->findOrFail($this->draftId);
            $message->update($messageData);
        } else {
            $message = MailMessage::create($messageData);
        }

        // Store attachments on filesystem
        foreach ($this->newAttachments as $file) {
            $dir = "mail-attachments/{$admin->id}/{$message->id}";
            $path = $file->storeAs($dir, $file->getClientOriginalName(), 'private');

            MailAttachment::create([
                'mail_message_id' => $message->id,
                'filename' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size_bytes' => $file->getSize(),
                'storage_path' => $path,
            ]);
        }

        // Copy forward attachments if applicable
        if ($this->forwardId) {
            $originalAttachments = MailAttachment::where('mail_message_id', $this->forwardId)->get();
            foreach ($originalAttachments as $att) {
                $newDir = "mail-attachments/{$admin->id}/{$message->id}";
                $newPath = "{$newDir}/{$att->filename}";

                if (Storage::disk('private')->exists($att->storage_path)) {
                    Storage::disk('private')->copy($att->storage_path, $newPath);

                    MailAttachment::create([
                        'mail_message_id' => $message->id,
                        'filename' => $att->filename,
                        'mime_type' => $att->mime_type,
                        'size_bytes' => $att->size_bytes,
                        'storage_path' => $newPath,
                    ]);
                }
            }
        }

        SendMailJob::dispatch($message->id);

        $this->toastSuccess(__('mailbox.toast.sending'));
        $this->redirect(route('admin.mailbox.index', ['tab' => 'sent']), navigate: true);
    }

    public function saveDraft(): void
    {
        $admin = auth('admin')->user();
        $mailService = app(AdminMailService::class);

        $message = $mailService->saveDraft($admin, [
            'draft_id' => $this->draftId,
            'to' => $this->to,
            'cc' => ! empty($this->cc) ? $this->cc : null,
            'bcc' => ! empty($this->bcc) ? $this->bcc : null,
            'subject' => $this->subject,
            'body_html' => $this->bodyHtml,
        ]);

        $this->draftId = $message->id;
        $this->toastSuccess(__('mailbox.toast.draft_saved'));
    }

    public function render(): View
    {
        return view('livewire.admin.mailbox.mailbox-composer')
            ->layout('layouts.dashboard', ['title' => __('mailbox.composer.title')]);
    }
}
