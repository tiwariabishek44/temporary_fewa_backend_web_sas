<?php

namespace App\Support\Sdui;

use App\Models\SduiManifestImport;
use Illuminate\Support\Facades\File;
use Throwable;

class SduiManifest
{
    private const REQUIRED_NAV_TAGS = ['home', 'you'];

    private ?array $data = null;

    /**
     * The live manifest: the active import, or the bundled file if nothing has
     * been imported yet (fresh install, tests, or the central DB unreachable).
     *
     * `resources/sdui/manifest.json` is the bootstrap copy. It is generator
     * output and must never be hand-edited — that is how `surface_type` was
     * added on this side, read by navTags(), and never emitted by the Dart
     * generator, so the file could no longer be regenerated from its source.
     */
    private function load(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }

        try {
            $import = SduiManifestImport::active();
            if ($import !== null) {
                return $this->data = $import->payload;
            }
        } catch (Throwable) {
            // No central DB (early boot / migrations) — fall through to the file.
        }

        return $this->data = json_decode(File::get(resource_path('sdui/manifest.json')), true);
    }

    /** The app release the live manifest was generated from. */
    public function sourceAppVersion(): string
    {
        return $this->load()['app_version'] ?? '0.0.0';
    }

    /**
     * The minimum app version that can render a home widget.
     *
     * These floors used to live in `config/sdui.php`, a hand-maintained THIRD
     * copy alongside `sdui_manifest.dart` and `resources/sdui/manifest.json`.
     * Three copies across two languages is how the manifest drifted. They come
     * from the manifest now — one artifact, one direction.
     */
    public function widgetFloor(string $tag): string
    {
        foreach ($this->load()['widgets'] ?? [] as $widget) {
            if ($widget['tag'] === $tag) {
                return $widget['min_app_version'] ?? '1.0.0';
            }
        }

        return '1.0.0';
    }

    /** The minimum app version that can render a bottom-nav tab. */
    public function navFloor(string $tag): string
    {
        foreach ($this->load()['nav'] ?? [] as $nav) {
            if ($nav['tag'] === $tag) {
                return $nav['min_app_version'] ?? '1.0.0';
            }
        }

        return '1.0.0';
    }

    public function appVersion(): string
    {
        return $this->load()['app_version'];
    }

    public function manifestVersion(): string
    {
        return $this->load()['manifest_version'];
    }

    /**
     * Returns all nav entries, each normalised to:
     * ['tag', 'label', 'required', 'surface_type', 'min_app_version']
     */
    public function navTags(): array
    {
        return array_map(function (array $nav): array {
            $tag = $nav['tag'];

            return [
                'tag'             => $tag,
                'label'           => $nav['label'],
                'required'        => in_array($tag, self::REQUIRED_NAV_TAGS, true),
                'surface_type'    => $nav['surface_type'],
                'min_app_version' => $nav['min_app_version'],
            ];
        }, $this->load()['nav']);
    }

    /**
     * Returns widgets whose surface === 'home', each normalised to:
     * ['tag', 'label', 'surface', 'description', 'min_app_version', 'schema_version', 'schema']
     */
    public function homeWidgets(): array
    {
        return array_values(array_filter(
            array_map(function (array $widget): array {
                return [
                    'tag'             => $widget['tag'],
                    'label'           => $widget['label'],
                    'surface'         => $widget['surface'],
                    'description'     => $widget['description'] ?? '',
                    'min_app_version' => $widget['min_app_version'],
                    'schema_version'  => $widget['schema_version'],
                    'schema'          => $widget['schema'] ?? [],
                ];
            }, $this->load()['widgets']),
            fn (array $w): bool => $w['surface'] === 'home'
        ));
    }

    /**
     * Returns a single widget by tag, or null if not found.
     */
    public function widget(string $tag): ?array
    {
        foreach ($this->load()['widgets'] as $widget) {
            if ($widget['tag'] === $tag) {
                return $widget;
            }
        }

        return null;
    }

    /**
     * Returns a single nav entry (with surface_type) by tag, or null if not found.
     */
    public function navTag(string $tag): ?array
    {
        foreach ($this->navTags() as $nav) {
            if ($nav['tag'] === $tag) {
                return $nav;
            }
        }

        return null;
    }

    /**
     * Icons the app can render by id. Icons are app-owned; the wire never carries
     * an icon, only its id, so a picker must offer exactly these.
     *
     * @return array<int, array<string, mixed>>
     */
    public function iconIds(): array
    {
        return $this->load()['icons'] ?? [];
    }

    /**
     * The declarative tap-action vocabulary, with the valid targets of each.
     *
     * @return array<int, array<string, mixed>>
     */
    public function actionTypes(): array
    {
        return $this->load()['actions'] ?? [];
    }

    /**
     * The fields of a widget a superadmin may actually type — everything whose
     * `filled_by` is `admin`.
     *
     * This is the whole reason the config forms were impossible before manifest
     * v1.1. `content_rail.items` and `membership_card.member_name` are both
     * `required: true`, but the first is filled by the composer from the news feed
     * and the second comes from the authenticated member. **`required` means "must
     * be present in the payload", not "an admin must type it."** A form built from
     * the raw schema would ask a human to type a member's name.
     *
     * @return array<int, array<string, mixed>>
     */
    public function adminSchema(string $tag): array
    {
        $widget = $this->widget($tag);

        if ($widget === null) {
            return [];
        }

        return array_values(array_filter(
            $widget['schema'] ?? [],
            fn (array $field): bool => ($field['filled_by'] ?? 'admin') === 'admin',
        ));
    }

    /**
     * A blank config for a widget: every admin-authored field at its declared
     * default (lists start empty). Seeds the form when a widget is added.
     *
     * @return array<string, mixed>
     */
    public function blankConfig(string $tag): array
    {
        $config = [];

        foreach ($this->adminSchema($tag) as $field) {
            $config[$field['name']] = match ($field['type']) {
                'list' => [],
                default => $field['default'] ?? null,
            };
        }

        return $config;
    }

    /**
     * Names of the admin fields a widget cannot be saved without.
     *
     * @return array<int, string>
     */
    public function requiredAdminFields(string $tag): array
    {
        return array_values(array_map(
            fn (array $f): string => $f['name'],
            array_filter($this->adminSchema($tag), fn (array $f): bool => ($f['required'] ?? false) === true),
        ));
    }

    /**
     * Fields the **app** owns: chrome, localised from its own ARB at paint time.
     * The composer must omit them, and `adminSchema()` already hides them from
     * the form.
     *
     * These are strings identical for every tenant — "Quick Access", "Read more",
     * "Renew membership". An admin typing them gains nothing, and a layout's
     * `config` is one monolingual JSON blob, so whatever they typed stayed English
     * for a Nepali reader even though `?lang=ne` localised the tenant data around
     * it. Where the string varies by kind rather than by tenant, the composer
     * sends the **keyword** (`content_rail.source`) and the app maps it.
     *
     * Legacy configs still carry these keys; stripping is driven from the manifest
     * so adding a new chrome field stays a one-line manifest change.
     *
     * @return array<int, string>
     */
    public function appOwnedFields(string $tag): array
    {
        $widget = $this->widget($tag);

        if ($widget === null) {
            return [];
        }

        return array_values(array_map(
            fn (array $f): string => $f['name'],
            array_filter(
                $widget['schema'] ?? [],
                fn (array $f): bool => ($f['filled_by'] ?? 'admin') === 'app',
            ),
        ));
    }

    /**
     * Strips every app-owned key from an outgoing widget payload.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function withoutAppOwnedFields(string $tag, array $data): array
    {
        return array_diff_key($data, array_flip($this->appOwnedFields($tag)));
    }
}
