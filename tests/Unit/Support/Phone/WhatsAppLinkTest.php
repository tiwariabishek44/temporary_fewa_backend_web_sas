<?php
// tests/Unit/Support/Phone/WhatsAppLinkTest.php
namespace Tests\Unit\Support\Phone;

use App\Support\Phone\WhatsAppLink;
use Tests\TestCase;

class WhatsAppLinkTest extends TestCase
{
    public function test_normalizes_local_and_rejects_garbage(): void
    {
        $this->assertSame('https://wa.me/9779812345678', WhatsAppLink::for('9812345678'));
        $this->assertSame('https://wa.me/9779812345678', WhatsAppLink::for('+977 98-1234-5678'));
        $this->assertNull(WhatsAppLink::for('123'));
        $this->assertNull(WhatsAppLink::for(null));
    }
}
