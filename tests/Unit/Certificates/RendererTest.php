<?php

namespace Tests\Unit\Certificates;

use App\Models\CertificateIssue;
use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateField;
use App\Services\Certificates\Renderer;
use App\Services\Certificates\Rendering\CertificateRendererDriver;
use App\Services\Certificates\Rendering\FakeRendererDriver;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RendererTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_html_with_sanitized_nepali_text(): void
    {
        config(['certificates.renderer.driver' => 'fake']);

        $template = CertificateTemplate::query()->create([
            'name' => 'Test Template',
            'slug' => 'test-template',
            'width' => 1600,
            'height' => 1200,
            'header_config' => [
                'zones' => [
                    'center' => [
                        'heading_ne' => 'मदिरा व्यवसायी संघ',
                        'heading_en' => 'Fewa OMS',
                    ],
                ],
            ],
            'title_config' => [
                'text_ne' => 'सदस्यता प्रमाण-पत्र',
                'size' => 92,
                'gradient' => ['#2E7D32', '#C49B2A'],
            ],
            'body_config' => [
                'statement_ne' => 'यसले प्रमाणित गर्दछ कि सदस्यता वैध छ।',
                'statement_alignment' => 'center',
            ],
            'footer_config' => [
                'divider_color' => '#B08968',
                'signatures' => [
                    'left' => ['label_ne' => 'सदस्य'],
                    'center' => ['label_ne' => 'महासचिव'],
                    'right' => ['label_ne' => 'अध्यक्ष'],
                ],
            ],
            'options_json' => [
                'background_color' => '#FFFFFF',
                'pattern_variant' => 'ribbon-crest',
            ],
        ]);

        CertificateTemplateField::query()->create([
            'template_id' => $template->id,
            'key' => 'entity_name',
            'label_ne' => 'कम्पनीको नाम',
            'type' => CertificateTemplateField::TYPE_TEXT_LINE,
            'order_index' => 1,
        ]);

        $issue = CertificateIssue::query()->create([
            'template_id' => $template->id,
            'status' => CertificateIssue::STATUS_DRAFT,
            'serial' => 'CERT-0001',
            'payload_json' => [],
        ]);

        /** @var Renderer $renderer */
        $renderer = $this->app->make(Renderer::class);

        /** @var FakeRendererDriver $driver */
        $driver = $this->app->make(CertificateRendererDriver::class);

        $payload = [
            'entity_name' => "नेपाल\u{200D}\u{200C} मदिरा",
        ];

        $binary = $renderer->render($template, $issue, $payload);

        $this->assertNotEmpty($binary);
        $this->assertCount(1, $driver->renders);

        $rendered = $driver->renders[0];
        $html = $rendered['html'];
        $this->assertStringContainsString('नेपाल मदिरा', $html);
        $this->assertStringNotContainsString('\u200d', json_encode($html, JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('कम्पनीको नाम', $html);
        $this->assertStringContainsString('certificate certificate--pattern-ribbon-crest', $html);
        $this->assertStringContainsString('--pattern-accent:', $html);
        $this->assertStringContainsString('certificate__signatures-item--seal', $html);
        $this->assertStringContainsString('certificate__signature-label', $html);
        $this->assertSame(1600, $rendered['options']['width']);
        $this->assertSame(1200, $rendered['options']['height']);
    }
}
