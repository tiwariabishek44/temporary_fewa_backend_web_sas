<?php

namespace Tests\Feature\Marketing;

use App\Models\MarketingLead;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ContactFormTest extends TestCase
{
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private function host(): string
    {
        $hosts = config('tenancy.central_domains', []);
        if (empty($hosts)) {
            config(['tenancy.central_domains' => ['localhost']]);
            return 'localhost';
        }
        return $hosts[0];
    }

    public function test_contact_page_renders(): void
    {
        $this->get('http://' . $this->host() . '/contact')
            ->assertStatus(200)
            ->assertSee(__('marketing.contact.title'));
    }

    public function test_valid_submission_persists_a_lead(): void
    {
        $response = $this->post('http://' . $this->host() . '/contact', [
            'name' => 'Pranjal Pandey',
            'email' => 'pranjal@example.com',
            'organization' => 'Acme Co-op',
            'message' => 'I would like a demo for our membership organization.',
            'website' => '',
        ]);

        $response->assertRedirect(route('marketing.contact.show'));
        $response->assertSessionHas('lead_received');

        $lead = MarketingLead::query()->latest()->first();
        $this->assertNotNull($lead);
        $this->assertSame('pranjal@example.com', $lead->email);
        $this->assertSame('new', $lead->status);
        $this->assertSame('contact', $lead->type);
    }

    public function test_honeypot_blocks_bot_submission(): void
    {
        $response = $this->post('http://' . $this->host() . '/contact', [
            'name' => 'Bot',
            'email' => 'bot@example.com',
            'message' => 'spammy thing',
            'website' => 'https://spam.example',
        ]);

        $response->assertSessionHasErrors(['website']);
        $this->assertSame(0, MarketingLead::query()->count());
    }

    public function test_missing_fields_return_validation_errors(): void
    {
        $response = $this->post('http://' . $this->host() . '/contact', []);

        $response->assertSessionHasErrors(['name', 'email', 'message']);
    }
}
