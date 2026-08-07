<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\PublicRemovalRequestController;
use App\Http\Requests\Web\RemovalRequestStoreRequest;
use App\Mail\RemovalRequestReceivedMail;
use App\Models\AppSetting;
use App\Models\RemovalRequest;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RemovalRequestNotifiesAdminTest extends TestCase
{
    use RefreshDatabase;

    private function submit(string $type): void
    {
        $controller = new PublicRemovalRequestController;

        $request = RemovalRequestStoreRequest::create("/{$type}-deletion", 'POST', [
            'name' => 'Requester',
            'phone' => '9800000009',
            'reason' => 'please remove',
        ]);
        $request->setContainer($this->app)->setRedirector($this->app['redirect']);
        $request->validateResolved();

        $controller->store($request, $type);
    }

    public function test_emails_the_configured_notify_address_on_submit(): void
    {
        Mail::fake();

        AppSetting::updateValue('removal.notify_email', ['value_string' => 'inbox@example.com']);
        Settings::flushCache();

        $this->submit(RemovalRequest::TYPE_ACCOUNT);

        Mail::assertQueued(RemovalRequestReceivedMail::class, function ($mail) {
            return $mail->hasTo('inbox@example.com')
                && $mail->removalRequest->type === 'account';
        });
    }

    public function test_falls_back_to_org_email_when_no_notify_address(): void
    {
        Mail::fake();

        // No removal.notify_email set; org.email default exists in config.
        $this->submit(RemovalRequest::TYPE_DATA);

        $orgEmail = Settings::get('org.email');

        Mail::assertQueued(RemovalRequestReceivedMail::class, function ($mail) use ($orgEmail) {
            return $mail->hasTo($orgEmail);
        });
    }

    public function test_does_not_notify_the_requester(): void
    {
        Mail::fake();

        AppSetting::updateValue('removal.notify_email', ['value_string' => 'inbox@example.com']);
        Settings::flushCache();

        $this->submit(RemovalRequest::TYPE_ACCOUNT);

        // The requester provided no email and must never be emailed; only the
        // admin address is targeted.
        Mail::assertQueued(RemovalRequestReceivedMail::class, fn ($mail) => $mail->hasTo('inbox@example.com'));
        Mail::assertQueuedCount(1);
    }
}
