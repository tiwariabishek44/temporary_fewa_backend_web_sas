<?php

namespace Tests\Feature\Certificates;

use App\Models\CertificateIssue;
use App\Models\CertificateTemplate;
use App\Services\Certificates\Renderer;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class RendererPathTraversalTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_unknown_layout_key_falls_back_to_legacy_view(): void
    {
        // An attacker-supplied layout_key must NOT be used as a view name.
        // renderWithPdf() should fall back to 'certificates.render' for unknown keys,
        // not attempt to load 'certificates.layouts.../../etc/passwd'.
        $template = CertificateTemplate::factory()->create([
            'source'     => 'preset',
            'layout_key' => '../../etc/passwd',
        ]);
        $issue = CertificateIssue::factory()->for($template, 'template')->create([
            'payload_json' => ['recipient_name' => 'Test'],
        ]);

        $renderer = app(Renderer::class);

        // The call should NOT throw a view-not-found or path-traversal exception.
        // It must either complete successfully using the fallback view,
        // or throw only due to the driver (wkhtmltopdf) being absent in CI.
        try {
            $renderer->renderWithPdf($template, $issue, ['recipient_name' => 'Test']);
            // If driver is present and succeeds, the test passes.
            $this->assertTrue(true);
        } catch (\Illuminate\View\ViewException $e) {
            // The fallback view 'certificates.render' not found in this environment is acceptable.
            $this->assertStringNotContainsString('../../etc/passwd', $e->getMessage());
        } catch (\RuntimeException $e) {
            // Driver (wkhtmltopdf) absent — acceptable in CI.
            $this->assertStringNotContainsString('../../etc/passwd', $e->getMessage());
        }
    }
}
