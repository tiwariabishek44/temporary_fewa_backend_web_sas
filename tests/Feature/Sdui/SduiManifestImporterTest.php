<?php

namespace Tests\Feature\Sdui;

use App\Models\SduiManifestImport;
use App\Services\Sdui\SduiManifestImporter;
use App\Services\Sdui\SduiVersionGate;
use App\Support\Sdui\SduiManifest;
use Database\Seeders\SduiFederationLayoutSeeder;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Importing a generated manifest.
 *
 * The upload is the only moment anything can check the manifest against reality,
 * and one check is why the screen exists: **refuse a manifest that removes a
 * keyword some live layout still uses.** The backend is the only component that
 * knows what is in use. Without it a developer deletes a widget, regenerates, an
 * admin imports, and every layout referencing it silently blanks — the app skips
 * unknown keywords to `SizedBox.shrink()` and says nothing at all.
 */
class SduiManifestImporterTest extends TestCase
{
    use RefreshDatabase;

    private SduiManifestImporter $importer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->importer = new SduiManifestImporter;
    }

    /** The real generated manifest, byte for byte. */
    private function manifest(): array
    {
        return json_decode(File::get(resource_path('sdui/manifest.json')), true);
    }

    private function asJson(array $manifest): string
    {
        return json_encode($manifest);
    }

    // ── refusals ─────────────────────────────────────────────────────────────

    public function test_a_manifest_that_deletes_a_keyword_in_use_is_refused(): void
    {
        // The seeded federation layout renders hero_banner.
        $manifest = $this->manifest();
        $manifest['widgets'] = array_values(array_filter(
            $manifest['widgets'],
            fn (array $w): bool => $w['tag'] !== 'hero_banner',
        ));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/hero_banner/');

        $this->importer->inspect($this->asJson($manifest));
    }

    public function test_a_manifest_that_deletes_a_nav_tab_in_use_is_refused(): void
    {
        $manifest = $this->manifest();
        $manifest['nav'] = array_values(array_filter(
            $manifest['nav'],
            fn (array $n): bool => $n['tag'] !== 'training',
        ));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/training/');

        $this->importer->inspect($this->asJson($manifest));
    }

    public function test_garbage_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->importer->inspect('not json at all');
    }

    public function test_a_json_file_that_is_not_a_manifest_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Not a manifest/');

        $this->importer->inspect('{"hello":"world"}');
    }

    // ── acceptances ──────────────────────────────────────────────────────────

    public function test_removing_an_unused_keyword_is_allowed_and_reported(): void
    {
        // `marquee` is registered but no seeded layout uses it.
        $manifest = $this->manifest();
        $manifest['widgets'] = array_values(array_filter(
            $manifest['widgets'],
            fn (array $w): bool => $w['tag'] !== 'marquee',
        ));

        $result = $this->importer->inspect($this->asJson($manifest));

        $this->assertContains('marquee', $result['removed_unused']);
        $this->assertSame([], $result['removed_in_use']);
    }

    public function test_new_keywords_are_reported(): void
    {
        $manifest = $this->manifest();
        $manifest['widgets'][] = [
            'tag' => 'sports_scoreboard',
            'label' => 'Sports Scoreboard',
            'surface' => 'home',
            'data_mode' => 'data',
            'min_app_version' => '2.0.0',
            'schema_version' => 1,
            'schema' => [],
        ];

        $result = $this->importer->inspect($this->asJson($manifest));

        $this->assertContains('sports_scoreboard', $result['added']);
    }

    public function test_a_raised_floor_is_reported_because_it_silently_drops(): void
    {
        // A keyword users saw yesterday vanishes for anyone below the new floor.
        $manifest = $this->manifest();
        foreach ($manifest['widgets'] as $i => $w) {
            if ($w['tag'] === 'info_card') {
                $manifest['widgets'][$i]['min_app_version'] = '3.0.0';
            }
        }

        $result = $this->importer->inspect($this->asJson($manifest));

        $this->assertNotEmpty($result['raised']);
        $this->assertStringContainsString('info_card', implode(' ', $result['raised']));
    }

    // ── persistence + the gate ───────────────────────────────────────────────

    public function test_importing_makes_it_live_and_keeps_history(): void
    {
        $this->importer->import($this->asJson($this->manifest()));
        $this->importer->import($this->asJson($this->manifest()));

        $this->assertSame(2, SduiManifestImport::count(), 'history is kept');
        $this->assertSame(1, SduiManifestImport::where('is_active', true)->count(), 'one row is live');
    }

    public function test_the_version_gate_reads_its_floors_from_the_imported_manifest(): void
    {
        // The floors used to live in config/sdui.php — a hand-maintained third
        // copy, and the reason the manifest drifted. They come from the import now.
        $manifest = $this->manifest();
        foreach ($manifest['nav'] as $i => $n) {
            if ($n['tag'] === 'training') {
                $manifest['nav'][$i]['min_app_version'] = '9.0.0';
            }
        }

        $this->importer->import($this->asJson($manifest));

        $gate = new SduiVersionGate(new SduiManifest);

        $this->assertFalse($gate->navAllowed('training', '1.4.0'), 'below the imported floor');
        $this->assertTrue($gate->navAllowed('training', '9.0.0'));
        $this->assertTrue($gate->navAllowed('home', '1.4.0'), 'untouched floor still passes');
    }

    public function test_the_live_manifest_is_the_imported_one(): void
    {
        $manifest = $this->manifest();
        $manifest['app_version'] = '2.5.0';

        $this->importer->import($this->asJson($manifest));

        $this->assertSame('2.5.0', (new SduiManifest)->sourceAppVersion());
    }

    public function test_usage_counts_are_what_make_the_screen_useful(): void
    {
        $usage = $this->importer->usageMap();

        $this->assertGreaterThan(0, $usage['hero_banner'] ?? 0);
        $this->assertGreaterThan(0, $usage['home'] ?? 0);
        $this->assertArrayNotHasKey('marquee', $usage, 'registered, but no layout uses it');

        $this->assertContains('federation', $this->importer->layoutKeysUsing('hero_banner'));
    }
}
