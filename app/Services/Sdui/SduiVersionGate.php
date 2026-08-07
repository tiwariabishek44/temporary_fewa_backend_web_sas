<?php

namespace App\Services\Sdui;

use App\Support\Sdui\SduiManifest;

/**
 * Filters keywords to what the requesting app build can render.
 *
 * Floors come from the **imported manifest**, which the app generates. They used
 * to come from `config/sdui.php` — a hand-maintained third copy alongside
 * `sdui_manifest.dart` and `resources/sdui/manifest.json`. Three copies across
 * two languages is how the manifest drifted in the first place.
 *
 * A config override is still honoured, but only for tests that need to simulate
 * an old client. Production reads the manifest.
 *
 * The gate is only meaningful because `RequireAppVersion` makes it fail closed.
 * It previously saw a `999.0.0` default and passed everything, shipping widgets
 * an old app could not draw — which then vanished silently.
 */
class SduiVersionGate
{
    private readonly SduiManifest $manifest;

    public function __construct(?SduiManifest $manifest = null)
    {
        $this->manifest = $manifest ?? new SduiManifest;
    }

    public function widgetAllowed(string $tag, string $appVersion): bool
    {
        return version_compare($appVersion, $this->widgetFloor($tag), '>=');
    }

    public function navAllowed(string $tag, string $appVersion): bool
    {
        return version_compare($appVersion, $this->navFloor($tag), '>=');
    }

    private function widgetFloor(string $tag): string
    {
        return config("sdui.widgets.{$tag}") ?? $this->manifest->widgetFloor($tag);
    }

    private function navFloor(string $tag): string
    {
        return config("sdui.nav.{$tag}") ?? $this->manifest->navFloor($tag);
    }
}
