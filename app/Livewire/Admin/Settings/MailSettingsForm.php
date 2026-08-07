<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Mail\MailTestNotification;
use App\Models\AppSetting;
use App\Models\Tenant;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Throwable;

/**
 * Admin-facing Mail Settings form.
 *
 * Persists `mail.*` configuration into AppSetting (per-tenant rows) and the
 * SMTP password into the per-tenant secret store. {@see MailConfigOverrideProvider}
 * reads both at boot to override the env-supplied defaults.
 *
 * Closes the T13-001 user-self-serve gap: the user can now paste working
 * SMTP credentials without touching env/.env.production.
 */
class MailSettingsForm extends Component
{
    use InteractsWithToasts;

    private const MAILER_OPTIONS = ['smtp', 'log'];

    private const ENCRYPTION_OPTIONS = ['tls', 'ssl', 'null'];

    public string $mailer = 'log';

    public string $host = '';

    public int $port = 587;

    public string $encryption = 'tls';

    public string $username = '';

    public string $fromAddress = '';

    public string $fromName = '';

    /**
     * Write-only field. Never hydrated from storage — only used on submit to
     * push the new value into the per-tenant secret store.
     */
    public string $password = '';

    public string $testEmail = '';

    public bool $passwordConfigured = false;

    public function mount(): void
    {
        $this->hydrateFromStorage();

        $admin = auth('admin')->user();
        $this->testEmail = (string) ($admin->email ?? '');
    }

    public function save(): void
    {
        $validated = $this->validate([
            'mailer' => ['required', Rule::in(self::MAILER_OPTIONS)],
            'host' => ['nullable', 'string', 'max:160', 'required_if:mailer,smtp'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(self::ENCRYPTION_OPTIONS)],
            'username' => ['nullable', 'string', 'max:160'],
            'fromAddress' => ['required', 'email', 'max:160'],
            'fromName' => ['required', 'string', 'max:160'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        AppSetting::updateValue('mail.mailer', ['value_string' => $validated['mailer']], auth('admin')->id());
        AppSetting::updateValue('mail.host', ['value_string' => $validated['host'] ?? ''], auth('admin')->id());
        AppSetting::updateValue('mail.port', ['value_int' => (int) $validated['port']], auth('admin')->id());
        AppSetting::updateValue('mail.encryption', ['value_string' => $validated['encryption']], auth('admin')->id());
        AppSetting::updateValue('mail.username', ['value_string' => $validated['username'] ?? ''], auth('admin')->id());
        AppSetting::updateValue('mail.from_address', ['value_string' => $validated['fromAddress']], auth('admin')->id());
        AppSetting::updateValue('mail.from_name', ['value_string' => $validated['fromName']], auth('admin')->id());

        if (filled($validated['password'] ?? null)) {
            $tenant = $this->currentTenant();
            if ($tenant !== null) {
                $tenant->setSecret('mail.password', $validated['password']);
            }
            // Never echo the password back to the form.
            $this->password = '';
        }

        Settings::flushCache();
        $this->applyOverridesToRuntime();
        $this->hydrateFromStorage();

        $this->toastSuccess(__('mail_settings.messages.saved'));
    }

    public function sendTest(): void
    {
        $validated = $this->validate([
            'testEmail' => ['required', 'email'],
        ]);

        $this->applyOverridesToRuntime();

        try {
            Mail::to($validated['testEmail'])->send(new MailTestNotification);
        } catch (Throwable $exception) {
            $this->toastError(__('mail_settings.messages.test_failed', [
                'message' => $exception->getMessage(),
            ]));

            return;
        }

        $this->toastSuccess(__('mail_settings.messages.test_sent', [
            'email' => $validated['testEmail'],
        ]));
    }

    public function resetSettings(): void
    {
        AppSetting::query()
            ->whereIn('key', [
                'mail.mailer',
                'mail.host',
                'mail.port',
                'mail.encryption',
                'mail.username',
                'mail.from_address',
                'mail.from_name',
            ])
            ->delete();

        $tenant = $this->currentTenant();
        if ($tenant !== null && method_exists($tenant, 'hasSecret') && $tenant->hasSecret('mail.password')) {
            $tenant->forgetSecret('mail.password');
        }

        Settings::flushCache();
        $this->hydrateFromStorage();

        $this->toastSuccess(__('mail_settings.messages.reset_done'));
    }

    public function render(): View
    {
        return view('livewire.admin.settings.mail-settings-form', [
            'mailerOptions' => self::MAILER_OPTIONS,
            'encryptionOptions' => self::ENCRYPTION_OPTIONS,
            'passwordConfigured' => $this->passwordConfigured,
        ])->layout('layouts.dashboard', [
            'title' => __('mail_settings.page.heading'),
        ]);
    }

    private function hydrateFromStorage(): void
    {
        $this->mailer = (string) (Settings::get('mail.mailer', config('mail.default', 'log')) ?? 'log');
        if (! in_array($this->mailer, self::MAILER_OPTIONS, true)) {
            $this->mailer = 'log';
        }

        $this->host = (string) (Settings::get('mail.host', config('mail.mailers.smtp.host', '')) ?? '');
        $this->port = (int) (Settings::get('mail.port', config('mail.mailers.smtp.port', 587)) ?? 587);

        $encryption = Settings::get('mail.encryption', config('mail.mailers.smtp.encryption'));
        if ($encryption === null || $encryption === '') {
            $encryption = 'null';
        }
        $this->encryption = in_array($encryption, self::ENCRYPTION_OPTIONS, true) ? (string) $encryption : 'null';

        $this->username = (string) (Settings::get('mail.username', config('mail.mailers.smtp.username', '')) ?? '');
        $this->fromAddress = (string) (Settings::get('mail.from_address', config('mail.from.address', '')) ?? '');
        $this->fromName = (string) (Settings::get('mail.from_name', config('mail.from.name', config('app.name', 'FewaOMS'))) ?? '');

        $tenant = $this->currentTenant();
        $this->passwordConfigured = $tenant !== null
            && method_exists($tenant, 'hasSecret')
            && $tenant->hasSecret('mail.password');

        // Never expose the existing password value.
        $this->password = '';
    }

    private function applyOverridesToRuntime(): void
    {
        // Mirror MailConfigOverrideProvider so the very next Mail::send()
        // inside this request picks up the freshly-saved values without
        // waiting for a process restart.
        config([
            'mail.default' => $this->mailer,
            'mail.mailers.smtp.host' => $this->host,
            'mail.mailers.smtp.port' => (int) $this->port,
            'mail.mailers.smtp.encryption' => $this->encryption === 'null' ? null : $this->encryption,
            'mail.mailers.smtp.username' => $this->username !== '' ? $this->username : null,
            'mail.from.address' => $this->fromAddress,
            'mail.from.name' => $this->fromName,
        ]);

        $tenant = $this->currentTenant();
        if ($tenant !== null) {
            $password = $tenant->getSecret('mail.password');
            if (filled($password)) {
                config(['mail.mailers.smtp.password' => $password]);
            }
        }

        // Forget the resolved mailer so the next Mail::mailer() call rebuilds
        // its transport from the updated config.
        if (app()->resolved('mail.manager')) {
            app('mail.manager')->forgetMailers();
        }
    }

    private function currentTenant(): ?Tenant
    {
        if (! function_exists('tenant')) {
            return null;
        }

        $tenant = tenant();

        return $tenant instanceof Tenant ? $tenant : null;
    }
}
