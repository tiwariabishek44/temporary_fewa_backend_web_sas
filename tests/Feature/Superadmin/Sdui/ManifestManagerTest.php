<?php

namespace Tests\Feature\Superadmin\Sdui;

use App\Livewire\Superadmin\Sdui\ManifestManager;
use App\Models\SduiManifestImport;
use App\Models\SuperadminUser;
use Database\Seeders\SduiFederationLayoutSeeder;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The manifest screen.
 *
 * Its value is not the textarea — it is the import-time validation. The backend
 * is the only component that knows which keywords live layouts use, so it is the
 * only place that can refuse a manifest which would silently blank them.
 */
class ManifestManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $hosts = config('tenancy.central_domains', []);
        \URL::defaults(['centraldomain' => $hosts[0] ?? 'localhost']);

        $this->seed(SduiFederationLayoutSeeder::class);

        $admin = SuperadminUser::create([
            'name' => 'Test Admin',
            'email' => 'manifest-test@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');
    }

    private function manifest(): array
    {
        return json_decode(File::get(resource_path('sdui/manifest.json')), true);
    }

    public function test_the_screen_lists_the_vocabulary_with_usage_counts(): void
    {
        Livewire::test(ManifestManager::class)
            ->assertViewHas('navTags', function (array $nav): bool {
                $home = collect($nav)->firstWhere('tag', 'home');

                // "used by N layouts" is what turns a JSON dump into a tool.
                return $home['uses'] > 0;
            })
            ->assertViewHas('widgets', function (array $widgets): bool {
                $marquee = collect($widgets)->firstWhere('tag', 'marquee');

                return $marquee['uses'] === 0; // registered, unused
            });
    }

    public function test_inspecting_a_manifest_reports_what_would_change(): void
    {
        $manifest = $this->manifest();
        $manifest['widgets'][] = [
            'tag' => 'sports_scoreboard', 'label' => 'Sports', 'surface' => 'home',
            'data_mode' => 'data', 'min_app_version' => '2.0.0', 'schema_version' => 1, 'schema' => [],
        ];

        Livewire::test(ManifestManager::class)
            ->set('payload', json_encode($manifest))
            ->call('inspect')
            ->assertHasNoErrors()
            ->assertSet('preview.added', ['sports_scoreboard']);

        // Inspection is a dry run: nothing is live yet.
        $this->assertSame(0, SduiManifestImport::count());
    }

    public function test_importing_a_manifest_that_deletes_a_keyword_in_use_is_refused(): void
    {
        // A developer removes hero_banner, regenerates, an admin pastes it. Every
        // layout using it would silently blank — the app skips unknown keywords.
        $manifest = $this->manifest();
        $manifest['widgets'] = array_values(array_filter(
            $manifest['widgets'],
            fn (array $w): bool => $w['tag'] !== 'hero_banner',
        ));

        Livewire::test(ManifestManager::class)
            ->set('payload', json_encode($manifest))
            ->call('import')
            ->assertHasErrors('payload');

        $this->assertSame(0, SduiManifestImport::count());
    }

    public function test_a_hand_written_json_file_is_refused(): void
    {
        Livewire::test(ManifestManager::class)
            ->set('payload', '{"hello":"world"}')
            ->call('inspect')
            ->assertHasErrors('payload');
    }

    public function test_a_valid_manifest_becomes_live(): void
    {
        $manifest = $this->manifest();
        $manifest['app_version'] = '2.5.0';

        Livewire::test(ManifestManager::class)
            ->set('payload', json_encode($manifest))
            ->call('inspect')
            ->call('import')
            ->assertHasNoErrors()
            ->assertSet('payload', '');

        $active = SduiManifestImport::active();
        $this->assertNotNull($active);
        $this->assertSame('2.5.0', $active->app_version);
        $this->assertTrue($active->is_active);
    }
}
