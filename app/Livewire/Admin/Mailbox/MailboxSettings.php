<?php

namespace App\Livewire\Admin\Mailbox;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AdminMailAccount;
use App\Services\Mailbox\AdminMailService;
use App\Services\Mailbox\ImapService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class MailboxSettings extends Component
{
    use InteractsWithToasts;

    public string $displayName = '';

    public string $emailAddress = '';

    // SMTP
    public string $smtpHost = '';

    public int $smtpPort = 587;

    public string $smtpEncryption = 'tls';

    public string $smtpUsername = '';

    public string $smtpPassword = '';

    // IMAP
    public string $imapHost = '';

    public int $imapPort = 993;

    public string $imapEncryption = 'ssl';

    public string $imapUsername = '';

    public string $imapPassword = '';

    public bool $isVerified = false;

    public bool $hasExistingAccount = false;

    public function mount(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'mailbox.access'), 403);

        $account = $admin->mailAccount;

        if ($account) {
            $this->hasExistingAccount = true;
            $this->displayName = $account->display_name ?? '';
            $this->emailAddress = $account->email_address;
            $this->smtpHost = $account->smtp_host;
            $this->smtpPort = $account->smtp_port;
            $this->smtpEncryption = $account->smtp_encryption;
            $this->smtpUsername = $account->smtp_username;
            // Password fields left blank for security — only set if user types new value
            $this->imapHost = $account->imap_host;
            $this->imapPort = $account->imap_port;
            $this->imapEncryption = $account->imap_encryption;
            $this->imapUsername = $account->imap_username;
            $this->isVerified = $account->is_verified;
        }
    }

    public function save(): void
    {
        $validated = $this->validate([
            'displayName' => ['nullable', 'string', 'max:255'],
            'emailAddress' => ['required', 'email', 'max:255'],
            'smtpHost' => ['required', 'string', 'max:255'],
            'smtpPort' => ['required', 'integer', 'min:1', 'max:65535'],
            'smtpEncryption' => ['required', 'in:tls,ssl,none'],
            'smtpUsername' => ['required', 'string', 'max:255'],
            'smtpPassword' => [$this->hasExistingAccount ? 'nullable' : 'required', 'string', 'max:500'],
            'imapHost' => ['required', 'string', 'max:255'],
            'imapPort' => ['required', 'integer', 'min:1', 'max:65535'],
            'imapEncryption' => ['required', 'in:ssl,tls,none'],
            'imapUsername' => ['required', 'string', 'max:255'],
            'imapPassword' => [$this->hasExistingAccount ? 'nullable' : 'required', 'string', 'max:500'],
        ]);

        $admin = auth('admin')->user();

        $data = [
            'display_name' => $validated['displayName'] ?: null,
            'email_address' => $validated['emailAddress'],
            'smtp_host' => $validated['smtpHost'],
            'smtp_port' => $validated['smtpPort'],
            'smtp_encryption' => $validated['smtpEncryption'],
            'smtp_username' => $validated['smtpUsername'],
            'imap_host' => $validated['imapHost'],
            'imap_port' => $validated['imapPort'],
            'imap_encryption' => $validated['imapEncryption'],
            'imap_username' => $validated['imapUsername'],
            'is_verified' => false, // Reset on config change
        ];

        // Only update passwords if new values provided
        if (! empty($validated['smtpPassword'])) {
            $data['smtp_password'] = $validated['smtpPassword'];
        }

        if (! empty($validated['imapPassword'])) {
            $data['imap_password'] = $validated['imapPassword'];
        }

        AdminMailAccount::updateOrCreate(
            ['admin_user_id' => $admin->id],
            $data
        );

        $this->hasExistingAccount = true;
        $this->isVerified = false;
        $this->smtpPassword = '';
        $this->imapPassword = '';

        $this->toastSuccess(__('mailbox.settings.saved'));

        // Notify parent to refresh state
        $this->dispatch('mailbox-account-updated');
    }

    public function testSmtp(): void
    {
        $admin = auth('admin')->user();
        $account = $admin->mailAccount;

        if (! $account) {
            $this->toastError(__('mailbox.settings.save_first'));

            return;
        }

        $mailService = app(AdminMailService::class);

        if ($mailService->testSmtp($account)) {
            $this->toastSuccess(__('mailbox.settings.smtp_ok'));
        } else {
            $this->toastError(__('mailbox.settings.smtp_fail'));
        }
    }

    public function testImap(): void
    {
        $admin = auth('admin')->user();
        $account = $admin->mailAccount;

        if (! $account) {
            $this->toastError(__('mailbox.settings.save_first'));

            return;
        }

        $imapService = app(ImapService::class);

        if ($imapService->testConnection($account)) {
            $account->update(['is_verified' => true]);
            $this->isVerified = true;
            $this->toastSuccess(__('mailbox.settings.imap_ok'));
        } else {
            $this->toastError(__('mailbox.settings.imap_fail'));
        }
    }

    public function testBoth(): void
    {
        $admin = auth('admin')->user();
        $account = $admin->mailAccount;

        if (! $account) {
            $this->toastError(__('mailbox.settings.save_first'));

            return;
        }

        $smtpOk = app(AdminMailService::class)->testSmtp($account);
        $imapOk = app(ImapService::class)->testConnection($account);

        if ($smtpOk && $imapOk) {
            $account->update(['is_verified' => true]);
            $this->isVerified = true;
            $this->toastSuccess(__('mailbox.settings.both_ok'));
            $this->dispatch('mailbox-account-updated');
        } else {
            $errors = [];
            if (! $smtpOk) {
                $errors[] = 'SMTP';
            }
            if (! $imapOk) {
                $errors[] = 'IMAP';
            }
            $this->toastError(__('mailbox.settings.test_fail', ['services' => implode(' & ', $errors)]));
        }
    }

    public function render(): View
    {
        return view('livewire.admin.mailbox.mailbox-settings');
    }
}
