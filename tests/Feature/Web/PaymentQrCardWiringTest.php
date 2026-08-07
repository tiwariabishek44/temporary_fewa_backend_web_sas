<?php

namespace Tests\Feature\Web;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Proves the org payment-qr card is wired into the two payment-facing views
 * and that both views compile with the new component tag present.
 *
 * (The card's render behaviour — localization, empty-state, QR — is covered
 * by PaymentQrCardTest against the component in isolation. These host views
 * are heavyweight to mount via Livewire::test, so we assert the seam directly
 * and compile the Blade to catch directive/tag errors.)
 */
class PaymentQrCardWiringTest extends TestCase
{
    public function test_registration_wizard_includes_payment_qr_card(): void
    {
        $source = file_get_contents(resource_path('views/livewire/public/registration-wizard.blade.php'));

        $this->assertStringContainsString('<x-public.payment-qr-card', $source);
    }

    public function test_invoice_show_includes_payment_qr_card(): void
    {
        $source = file_get_contents(resource_path('views/livewire/user/invoices/show.blade.php'));

        $this->assertStringContainsString('<x-public.payment-qr-card', $source);
    }

    public function test_both_views_compile(): void
    {
        // Blade::compileString throws on malformed directives/tags.
        foreach ([
            'views/livewire/public/registration-wizard.blade.php',
            'views/livewire/user/invoices/show.blade.php',
            'views/components/public/payment-qr-card.blade.php',
        ] as $relative) {
            $compiled = Blade::compileString(file_get_contents(resource_path($relative)));
            $this->assertNotEmpty($compiled, "Failed to compile {$relative}");
        }
    }
}
