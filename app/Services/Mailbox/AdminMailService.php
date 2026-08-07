<?php

namespace App\Services\Mailbox;

use App\Models\AdminMailAccount;
use App\Models\AdminUser;
use App\Models\MailAttachment;
use App\Models\MailMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

class AdminMailService
{
    /**
     * Create a Symfony Mailer transport from admin's SMTP credentials.
     *
     * EsmtpTransport 3rd param ($tls):
     *  - true  = use STARTTLS on a plain-text port (typically 587)
     *  - false = implicit TLS/SSL (typically 465) or no encryption
     */
    private function createTransport(AdminMailAccount $account): EsmtpTransport
    {
        $encryption = $account->smtp_encryption; // 'tls', 'ssl', or 'none'
        $port = $account->smtp_port;

        // STARTTLS (port 587): $tls = true
        // Implicit SSL (port 465): $tls = false, but we set the scheme to 'smtps'
        // None: $tls = false
        $tls = $encryption === 'tls';

        $transport = new EsmtpTransport(
            $account->smtp_host,
            $port,
            $tls,
        );

        $transport->setUsername($account->smtp_username);
        $transport->setPassword($account->smtp_password); // Auto-decrypted

        return $transport;
    }

    /**
     * Test SMTP connection by sending a NOOP.
     */
    public function testSmtp(AdminMailAccount $account): bool
    {
        try {
            $transport = $this->createTransport($account);
            $transport->start();
            $transport->stop();

            return true;
        } catch (Throwable $e) {
            Log::warning('SMTP connection test failed', [
                'admin_user_id' => $account->admin_user_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Send an email message using the admin's SMTP credentials.
     */
    public function send(AdminMailAccount $account, MailMessage $mailMessage): void
    {
        $transport = $this->createTransport($account);
        $mailer = new Mailer($transport);

        $email = (new Email)
            ->from(new Address($account->email_address, $account->display_name ?? ''))
            ->subject($mailMessage->subject ?? '(No Subject)');

        // Add recipients
        foreach ($mailMessage->to_json ?? [] as $recipient) {
            $email->addTo(new Address($recipient['email'], $recipient['name'] ?? ''));
        }

        foreach ($mailMessage->cc_json ?? [] as $recipient) {
            $email->addCc(new Address($recipient['email'], $recipient['name'] ?? ''));
        }

        foreach ($mailMessage->bcc_json ?? [] as $recipient) {
            $email->addBcc(new Address($recipient['email'], $recipient['name'] ?? ''));
        }

        // Set body
        if ($mailMessage->body_html) {
            $email->html($mailMessage->body_html);
        }

        if ($mailMessage->body_text) {
            $email->text($mailMessage->body_text);
        } elseif ($mailMessage->body_html) {
            $email->text(strip_tags($mailMessage->body_html));
        }

        // Add In-Reply-To header for threading
        if ($mailMessage->in_reply_to) {
            $email->getHeaders()->addTextHeader('In-Reply-To', $mailMessage->in_reply_to);
        }

        // Attach files from filesystem
        $attachments = $mailMessage->attachments()->get();
        foreach ($attachments as $attachment) {
            /** @var MailAttachment $attachment */
            $content = Storage::disk('private')->get($attachment->storage_path);
            if ($content) {
                $email->attach($content, $attachment->filename, $attachment->mime_type);
            }
        }

        $mailer->send($email);
    }

    /**
     * Save a draft message.
     */
    public function saveDraft(AdminUser $admin, array $data): MailMessage
    {
        $account = $admin->mailAccount;

        $attributes = [
            'admin_user_id' => $admin->id,
            'direction' => 'draft',
            'from_email' => $account?->email_address ?? $admin->email,
            'from_name' => $account?->display_name ?? $admin->name,
            'to_json' => $data['to'] ?? [],
            'cc_json' => $data['cc'] ?? null,
            'bcc_json' => $data['bcc'] ?? null,
            'subject' => $data['subject'] ?? null,
            'body_html' => $data['body_html'] ?? null,
            'body_text' => $data['body_text'] ?? null,
            'status' => 'draft',
            'in_reply_to' => $data['in_reply_to'] ?? null,
        ];

        if (! empty($data['draft_id'])) {
            $message = MailMessage::query()
                ->where('id', $data['draft_id'])
                ->where('admin_user_id', $admin->id)
                ->where('direction', 'draft')
                ->firstOrFail();

            $message->update($attributes);
        } else {
            $message = MailMessage::create($attributes);
        }

        return $message;
    }

    /**
     * Prepare a reply message (pre-fill fields from original).
     */
    public function prepareReply(AdminUser $admin, MailMessage $original, bool $replyAll = false): array
    {
        $account = $admin->mailAccount;

        $data = [
            'to' => [['email' => $original->from_email, 'name' => $original->from_name ?? '']],
            'cc' => $replyAll ? $original->cc_json : null,
            'subject' => str_starts_with(strtolower($original->subject ?? ''), 're:')
                ? $original->subject
                : 'Re: '.$original->subject,
            'in_reply_to' => $original->message_id,
            'body_html' => '<br><br><blockquote style="border-left:2px solid #ccc;padding-left:10px;margin-left:0;color:#666;">'
                .'On '.($original->sent_at ?? $original->received_at)?->format('M d, Y \a\t H:i').', '
                .htmlspecialchars($original->from_name ?? $original->from_email).' wrote:<br><br>'
                .($original->body_html ?? nl2br(htmlspecialchars($original->body_text ?? '')))
                .'</blockquote>',
        ];

        return $data;
    }

    /**
     * Prepare a forward message.
     */
    public function prepareForward(AdminUser $admin, MailMessage $original): array
    {
        return [
            'to' => [],
            'cc' => null,
            'subject' => str_starts_with(strtolower($original->subject ?? ''), 'fwd:')
                ? $original->subject
                : 'Fwd: '.$original->subject,
            'in_reply_to' => null,
            'body_html' => '<br><br>---------- Forwarded message ----------<br>'
                .'From: '.htmlspecialchars($original->from_name ?? '').' &lt;'.htmlspecialchars($original->from_email).'&gt;<br>'
                .'Date: '.($original->sent_at ?? $original->received_at)?->format('M d, Y \a\t H:i').'<br>'
                .'Subject: '.htmlspecialchars($original->subject ?? '').'<br><br>'
                .($original->body_html ?? nl2br(htmlspecialchars($original->body_text ?? ''))),
            'forward_attachments_from' => $original->id,
        ];
    }
}
