<?php

namespace Tests\Feature\Web;

use Database\Seeders\StaticPagesSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PublicStaticPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StaticPagesSeeder::class);
    }

    public function test_about_page_displays_static_content(): void
    {
        $this->get('/about')
            ->assertOk()
            ->assertSeeText('About Us')
            ->assertSeeText('Our Story');
    }

    public function test_about_page_respects_locale(): void
    {
        $this->withCookie('fewaoms_locale', 'ne')
            ->get('/about')
            ->assertOk()
            ->assertSee('हाम्रो कथा', false)
            ->assertSee('जिम्मेवार वितरण', false);
    }

    public function test_contact_page_displays_contact_details(): void
    {
        $this->get('/contact')
            ->assertOk()
            ->assertSeeText('Contact Us')
            ->assertSeeText('info@fewaoms.com')
            ->assertSee('<iframe', false)
            ->assertSee('&amp;z=', false);
    }

    public function test_contact_page_respects_locale(): void
    {
        $this->withCookie('fewaoms_locale', 'ne')
            ->get('/contact')
            ->assertOk()
            ->assertSee('कार्यालय ठेगाना', false)
            ->assertSee('+९७७-१-५५५५५५५', false);
    }
}
