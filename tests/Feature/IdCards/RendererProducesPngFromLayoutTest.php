<?php

namespace Tests\Feature\IdCards;

use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Services\IdCards\Renderer;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class RendererProducesPngFromLayoutTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_renderer_produces_png_for_each_shipped_layout(): void
    {
        config(['id-cards.renderer.driver' => 'imagick']);
        if (! extension_loaded('imagick')) {
            $this->markTestSkipped('imagick missing');
        }

        $layouts = [
            'horizontal-photo-left' => true,
            'vertical-badge' => true,
            'premium-gradient' => true,
            'minimalist' => true,
            'modern-dark' => false,
            'photo-top-stack' => true,
        ];

        foreach ($layouts as $layout => $hasBack) {
            $template = IdCardTemplate::factory()->create([
                'layout_key' => $layout,
                'has_back' => $hasBack,
                'width' => 1012,
                'height' => 638,
                'primary_color' => '#1E3A5F',
                'secondary_color' => '#FFFFFF',
                'accent_color' => '#4A90D9',
            ]);
            $member = Member::factory()->create();
            $issue = IdCardIssue::factory()->for($template, 'template')->create([
                'recipient_type' => 'member',
                'recipient_id' => $member->id,
                'payload_json' => [
                    'name' => 'Test User',
                    'member_code' => 'M-1',
                    'phone' => '+977 9700000000',
                    'address' => 'Kathmandu',
                ],
            ]);

            $binaries = app(Renderer::class)->render($template, $issue, $issue->payload_json);

            $this->assertNotEmpty($binaries['front'], "front empty for {$layout}");
            $this->assertSame("\x89PNG", substr($binaries['front'], 0, 4), "front not PNG for {$layout}");

            if ($hasBack) {
                $this->assertNotEmpty($binaries['back'], "back empty for {$layout}");
            }
        }
    }

    public function test_unknown_layout_key_is_rejected(): void
    {
        $template = IdCardTemplate::factory()->create(['layout_key' => '../../etc/passwd']);
        $issue = IdCardIssue::factory()->for($template, 'template')->create();

        $this->expectException(\RuntimeException::class);
        app(Renderer::class)->render($template, $issue, []);
    }
}
