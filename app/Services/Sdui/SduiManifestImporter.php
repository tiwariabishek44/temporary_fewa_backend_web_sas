<?php

namespace App\Services\Sdui;

use App\Models\SduiLayout;
use App\Models\SduiLayoutNav;
use App\Models\SduiLayoutSection;
use App\Models\SduiManifestImport;
use App\Support\Sdui\SduiManifest;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Imports a generated app manifest.
 *
 * The upload is the ONLY moment anything can check the manifest against reality,
 * and one check is the reason this screen exists at all:
 *
 *   **Reject a manifest that removes a keyword some live layout still uses.**
 *
 * The backend is the only component that knows what is in use. Without it, a
 * developer deletes a widget, regenerates, an admin imports, and every layout
 * referencing that widget silently blanks — the app skips unknown keywords to
 * `SizedBox.shrink()` and says nothing.
 *
 * The other two checks are warnings, not refusals: a raised `min_app_version`
 * silently drops a keyword for users who saw it yesterday, and new keywords are
 * the signal that a new layout is now possible.
 */
class SduiManifestImporter
{
    /**
     * Parses and validates a manifest without persisting it.
     *
     * @return array{
     *     manifest: array<string, mixed>,
     *     added: array<int, string>,
     *     removed_in_use: array<string, int>,
     *     removed_unused: array<int, string>,
     *     raised: array<int, string>,
     * }
     *
     * @throws InvalidArgumentException when the payload is not a manifest, or
     *                                  when it deletes a keyword still in use.
     */
    public function inspect(string $json): array
    {
        $next = json_decode($json, true);

        if (! is_array($next)) {
            throw new InvalidArgumentException('That is not valid JSON.');
        }

        foreach (['manifest_version', 'app_version', 'nav', 'widgets'] as $key) {
            if (! array_key_exists($key, $next)) {
                throw new InvalidArgumentException("Not a manifest: missing \"{$key}\". Upload the output of `dart run tool/gen_sdui_manifest.dart` — never a hand-edited file.");
            }
        }

        $current = new SduiManifest;

        $currentKeywords = $this->keywords([
            'nav' => $current->navTags(),
            'widgets' => $current->homeWidgets(),
        ]);
        $nextKeywords = $this->keywords($next);

        $added = array_values(array_diff($nextKeywords, $currentKeywords));
        $removed = array_values(array_diff($currentKeywords, $nextKeywords));

        $inUse = [];
        $unused = [];

        foreach ($removed as $keyword) {
            $uses = $this->layoutsUsing($keyword);
            if ($uses > 0) {
                $inUse[$keyword] = $uses;
            } else {
                $unused[] = $keyword;
            }
        }

        if ($inUse !== []) {
            $detail = implode(', ', array_map(
                fn (string $k, int $n): string => "{$k} ({$n} layout(s))",
                array_keys($inUse),
                $inUse,
            ));

            throw new InvalidArgumentException(
                "This manifest removes keywords that live layouts still use: {$detail}. ".
                'Importing it would silently blank those sections. Reassign them first.'
            );
        }

        return [
            'manifest' => $next,
            'added' => $added,
            'removed_in_use' => $inUse,
            'removed_unused' => $unused,
            'raised' => $this->raisedFloors($current, $next),
        ];
    }

    /** Validates, then makes the manifest live. */
    public function import(string $json, ?int $superadminId = null): SduiManifestImport
    {
        $result = $this->inspect($json);
        $manifest = $result['manifest'];

        return DB::connection('central')->transaction(function () use ($manifest, $superadminId): SduiManifestImport {
            // History is kept; only one row is live.
            SduiManifestImport::where('is_active', true)->update(['is_active' => false]);

            return SduiManifestImport::create([
                'app_version' => $manifest['app_version'],
                'manifest_version' => $manifest['manifest_version'],
                'payload' => $manifest,
                'is_active' => true,
                'imported_by' => $superadminId,
            ]);
        });
    }

    /**
     * How many published-or-draft layouts reference a keyword, as a nav tab or a
     * home widget. The column that makes the manifest screen an operations tool.
     */
    public function layoutsUsing(string $keyword): int
    {
        $navLayouts = SduiLayoutNav::where('tab_id', $keyword)->distinct()->count('layout_id');
        $widgetLayouts = SduiLayoutSection::where('widget_tag', $keyword)->distinct()->count('layout_id');

        return $navLayouts + $widgetLayouts;
    }

    /** @return array<string, int> keyword → number of layouts using it */
    public function usageMap(): array
    {
        $usage = [];

        foreach (SduiLayoutNav::query()->pluck('tab_id') as $tag) {
            $usage[$tag] = ($usage[$tag] ?? 0) + 1;
        }
        foreach (SduiLayoutSection::query()->pluck('widget_tag') as $tag) {
            $usage[$tag] = ($usage[$tag] ?? 0) + 1;
        }

        return $usage;
    }

    /** Layout keys that reference a keyword — shown when a delete is refused. */
    public function layoutKeysUsing(string $keyword): array
    {
        $ids = SduiLayoutNav::where('tab_id', $keyword)->pluck('layout_id')
            ->merge(SduiLayoutSection::where('widget_tag', $keyword)->pluck('layout_id'))
            ->unique();

        return SduiLayout::whereIn('id', $ids)->pluck('key')->all();
    }

    /** @param array<string, mixed> $manifest */
    private function keywords(array $manifest): array
    {
        return array_merge(
            array_column($manifest['nav'] ?? [], 'tag'),
            array_column($manifest['widgets'] ?? [], 'tag'),
        );
    }

    /**
     * Keywords whose floor went up. They silently disappear for users who could
     * see them yesterday, so an admin should know before accepting.
     *
     * @return array<int, string>
     */
    private function raisedFloors(SduiManifest $current, array $next): array
    {
        $raised = [];

        foreach ($next['nav'] ?? [] as $nav) {
            $before = $current->navFloor($nav['tag']);
            if (version_compare($nav['min_app_version'] ?? '1.0.0', $before, '>')) {
                $raised[] = "{$nav['tag']} ({$before} → {$nav['min_app_version']})";
            }
        }

        foreach ($next['widgets'] ?? [] as $widget) {
            $before = $current->widgetFloor($widget['tag']);
            if (version_compare($widget['min_app_version'] ?? '1.0.0', $before, '>')) {
                $raised[] = "{$widget['tag']} ({$before} → {$widget['min_app_version']})";
            }
        }

        return $raised;
    }
}
