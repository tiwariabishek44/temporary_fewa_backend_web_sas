<?php

namespace Tests\Feature\Admin\Certificates;

use App\Jobs\Certificates\RenderCertificateJob;
use App\Livewire\Admin\Certificates\CertificateGenerator;
use App\Models\AdminUser;
use App\Models\CertificateIssue;
use App\Models\CertificateTemplate;
use App\Models\Member;
use App\Models\Permission;
use App\Services\Certificates\IssueService;
use App\Services\Certificates\Renderer;
use App\Services\Certificates\Rendering\CertificateRendererDriver;
use App\Services\Certificates\Rendering\FakeRendererDriver;
use Database\Seeders\CertificateSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CertificateGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_generate_certificate_image(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(CertificateSeeder::class);

        Storage::fake('private');
        Queue::fake();

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $permission = Permission::query()->where('name', 'certificates.generate')->firstOrFail();
        $admin->permissions()->attach($permission);

        $member = Member::factory()->create([
            'member_code' => '22010001',
        ]);

        $template = CertificateTemplate::query()->with('fields')->firstOrFail();

        $this->actingAs($admin, 'admin');

        $payload = [
            'entity_name' => 'पोखरेली लिकर',
            'address' => 'काठमाडौँ - १',
            'proprietor_name' => 'कृष्ण लामा',
            'issue_date' => now()->toDateString(),
        ];

        $component = Livewire::test(CertificateGenerator::class)
            ->set('templateId', $template->id);

        foreach ($payload as $key => $value) {
            $component->set("fieldValues.$key", $value);
        }

        $component->call('generateCertificate')
            ->assertHasNoErrors();

        $issue = CertificateIssue::query()->latest()->first();
        $this->assertNotNull($issue);

        Queue::assertPushed(RenderCertificateJob::class, function (RenderCertificateJob $job) use ($issue) {
            return $job->issueId === $issue->id;
        });

        $this->assertSame($issue->id, $component->get('pendingIssueId'));

        // Simulate rendering so we can test pollPendingIssue:
        $issueService = app(IssueService::class);
        $renderer = app(Renderer::class);
        $issue->refresh();
        $binary = $renderer->render($issue->template, $issue, $issue->payload_json ?? []);
        $issueService->finalize($issue, $binary);

        // Ensure render_status is 'ready' as the new job would set it:
        $issue->refresh()->forceFill(['render_status' => 'ready'])->save();

        $component->call('pollPendingIssue');

        $preview = $component->get('previewDataUri');
        $this->assertNotEmpty($preview);
        $this->assertStringStartsWith('data:image/png;base64,', $preview);

        $driver = $this->app->make(CertificateRendererDriver::class);
        $this->assertInstanceOf(FakeRendererDriver::class, $driver);
        $this->assertCount(1, $driver->renders);
        $renderedHtml = $driver->renders[0]['html'];
        $this->assertStringContainsString('पोखरेली लिकर', $renderedHtml);
        $this->assertStringNotContainsString("\u200d", json_encode($renderedHtml, JSON_UNESCAPED_UNICODE));

        $issue->refresh();
        $this->assertEquals(CertificateIssue::STATUS_GENERATED, $issue->status);
        $this->assertNotNull($issue->file_id);
        $this->assertNotNull($issue->render_started_at);
        $this->assertNotNull($issue->render_completed_at);
        $this->assertNull($issue->render_error);

        $file = $issue->file;
        $this->assertNotNull($file);
        $this->assertTrue(Storage::disk('private')->exists($file->path));
    }
}
