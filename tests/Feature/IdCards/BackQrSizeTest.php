<?php

namespace Tests\Feature\IdCards;

use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Services\IdCards\QrCodeGenerator;
use App\Services\IdCards\Renderer;
use Mockery;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class BackQrSizeTest extends TestCase
{
    use RefreshTwoDatabases;

    /**
     * T8: the back-QR slot is 180 SVG-units → 360px at the 2× device scale, so
     * generating the QR at 240px upscaled (blurred) it. It must now be generated
     * at 512px so it is downscaled into the slot. Assert the generator is called
     * with the larger size for EVERY face rendered (mockery fails on any other).
     */
    public function test_back_qr_is_generated_at_512(): void
    {
        config(['id-cards.renderer.driver' => 'fake']);

        $mock = Mockery::mock(QrCodeGenerator::class);
        $mock->shouldReceive('generate')
            ->with(Mockery::type('string'), 512)
            ->atLeast()->once()
            ->andReturn('data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkAAIAAAoAAv/lxKUAAAAASUVORK5CYII=');
        $this->app->instance(QrCodeGenerator::class, $mock);

        $template = IdCardTemplate::factory()->create([
            'layout_key' => 'vertical-standard',
            'has_back' => true,
            'width' => 638,
            'height' => 1012,
        ]);
        $member = Member::factory()->create();
        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'payload_json' => ['name' => 'Test User', 'member_code' => 'M-1'],
        ]);

        app(Renderer::class)->render($template, $issue, $issue->payload_json);

        // Reaching here without a Mockery expectation failure proves every
        // generate() call used size 512.
        $this->assertTrue(true);
    }
}
