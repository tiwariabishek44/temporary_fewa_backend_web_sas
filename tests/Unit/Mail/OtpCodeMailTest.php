<?php

namespace Tests\Unit\Mail;

use App\Mail\OtpCodeMail;
use Tests\TestCase;

class OtpCodeMailTest extends TestCase
{
    public function test_mailable_renders_code_and_expiry(): void
    {
        $mail = new OtpCodeMail('654321', 5);

        $html = $mail->render();

        $this->assertStringContainsString('654321', $html);
        $this->assertStringContainsString('5', $html);
        $this->assertSame(__('Your OTP Code'), $mail->build()->subject);
    }
}
