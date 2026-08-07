<?php

namespace App\Services\IdCards;

use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use Illuminate\Support\Carbon;

/**
 * Builds the synthetic, UNSAVED inputs the superadmin design gallery needs to
 * render a live demo of an ID-card preset via Renderer::renderPreviewSvg():
 *
 *   - an UNSAVED IdCardTemplate seeded from a preset's config (layout_key /
 *     width / height / has_back / native colours), overlaid with the caller's
 *     branding (name + colours) and the tenant's REAL logo + signature File ids
 *     (so the demo looks like this tenant's actual card, not a generic one);
 *   - an UNSAVED IdCardIssue with serial 'DEMO' and a one-year validity window
 *     (nothing is persisted, and verificationUrl() resolves to /verify/id-card/DEMO);
 *   - a demo payload of sample member fields. For slot-map presets, one demo
 *     string is injected per declared `token` (from options_json.fields) — we do
 *     NOT call IssueService::applyFieldSlotMap(), which needs a real Member.
 *
 * Must run inside tenant scope ($tenant->run(...)) so File lookups + the org
 * settings the Renderer reads resolve against the tenant database.
 */
class DemoPayloadBuilder
{
    /**
     * Cached shared font-face <style> for the page (base64 is read once).
     */
    private static ?string $fontFaceCache = null;

    /**
     * Sample values for the institutional-portrait-v2 slot-map tokens. `text:`
     * sources print their literal on a real card, so those are honoured verbatim
     * in demoSlotValue() and never come from this table.
     *
     * @var array<string, string>
     */
    private const DEMO_SLOT_SAMPLES = [
        'position' => 'सदस्य',
        'permanent_address' => 'काठमाडौं–१०',
        'temporary_address' => 'ललितपुर–५',
        'citizenship_no' => '१२–०१–७७–१२३४५',
        'joined_bs' => '२०७५ असार १५',
        'contact_no' => '९८४१२३४५६७',
    ];

    /**
     * A tiny gray silhouette PNG used as the demo portrait so the photo slot
     * reads as a real photo box in the preview (member data is synthetic).
     */
    private const DEMO_PHOTO_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAHgAAACWCAIAAACaSNt3AAAACXBIWXMAAA7EAAAOxAGVKw4bAAACNElEQVR42u3dwU3EQBAEQBgRFAnwJVi+JEAcvHgSAhGAkO88096t/iLh3VIzZw6z9/j59f0g56cQgAYtoEGDFtCgBTRo0AIatIAGDVpAgxbQoEELaNACGjRoAQ1aQIMGLaAXydNVFvr2/vHbl15fnvPX/5j8xP8fuJdDD4U+QBzOHQd9I3Esd62qfPfvtkijT0VJqHYtrxxS7VpeOcS6dlBOsK5NlMetax/l2et6r2Np6NlxOXL12k15ag1Gx6LQOb8WN69Eo1eEjnqXp3k9Gg0atERDpw3o5lVptNEBWkCDBo0ANGhJhs58/LBtVRptdICWdOi0Md25Ho1eFDqn1M0r0eh1oRNK3b+G2mSf41c3OlaHnir11HVrqx/hwZE1PDo6dz77wjA/o3v2P36rE/FieLZCwg1l1r8o3/1xlpxfRLNu7+7rEvUeltMN9oY+zO28jhPRnUAjqS+GoAU0aAENGrSABi2gQYMW0KAFNGjQAhq0gAYNWkCDFtDNucCHkv3zCbzwB8MSHwm7y1PSae4+WWgb6LZDK2e5x6AHjyodER+ADjkNtpm7FTrwwN0FD6/a/FjjjkZnEjdXuyj3rLMo96z2rNFxLeKGMVKUe9ZflHt2UZR79lKUe3ZUlHv25S8sTSl17tldUe7ZY1Hu2akZfYUZvU+db9+vRsc3erc637hrjc5u9J51vmXvGh3c6J3rfFhAo69wHy0nQpsbxxw02ugALadDG9CHNTTa6AAtoHPzA2+G9T0fGD3WAAAAAElFTkSuQmCC';

    /**
     * Build the {template, issue, payload} triple for previewing one preset.
     *
     * @param  string  $presetKey  a config/id-cards.php preset key
     * @param  array<string, mixed>  $preset  the matching preset config entry
     * @param  array{name?: string|null, primary_color?: string|null, secondary_color?: string|null, accent_color?: string|null}  $branding
     * @param  array{logo_file_id?: int|null, president_signature_file_id?: int|null, secretary_signature_file_id?: int|null, options_json?: array<string, mixed>|null}  $assets
     * @return array{template: IdCardTemplate, issue: IdCardIssue, payload: array<string, mixed>}
     */
    public function forPreset(string $presetKey, array $preset, array $branding = [], array $assets = []): array
    {
        $template = $this->buildTemplate($presetKey, $preset, $branding, $assets);

        return [
            'template' => $template,
            'issue' => $this->buildIssue(),
            'payload' => $this->buildPayload($template),
        ];
    }

    /**
     * @param  array<string, mixed>  $preset
     * @param  array{name?: string|null, primary_color?: string|null, secondary_color?: string|null, accent_color?: string|null}  $branding
     * @param  array{logo_file_id?: int|null, president_signature_file_id?: int|null, secretary_signature_file_id?: int|null, options_json?: array<string, mixed>|null}  $assets
     */
    private function buildTemplate(string $presetKey, array $preset, array $branding, array $assets): IdCardTemplate
    {
        $colors = is_array($preset['colors'] ?? null) ? $preset['colors'] : [];

        $template = new IdCardTemplate([
            'name' => $branding['name'] ?? ($preset['name'] ?? 'ID Card'),
            'preset_key' => $presetKey,
            'source' => 'svg',
            'layout_key' => $preset['layout'] ?? $presetKey,
            'is_default' => false,
            'width' => $preset['width'] ?? 638,
            'height' => $preset['height'] ?? 1012,
            'has_back' => $preset['has_back'] ?? false,
            'logo_file_id' => $assets['logo_file_id'] ?? null,
            'president_signature_file_id' => $assets['president_signature_file_id'] ?? null,
            'secretary_signature_file_id' => $assets['secretary_signature_file_id'] ?? null,
            'primary_color' => $this->nonEmpty($branding['primary_color'] ?? null) ?? ($colors['primary'] ?? null),
            'secondary_color' => $this->nonEmpty($branding['secondary_color'] ?? null) ?? ($colors['secondary'] ?? null),
            'accent_color' => $this->nonEmpty($branding['accent_color'] ?? null) ?? ($colors['accent'] ?? null),
            'options_json' => $assets['options_json'] ?? null,
        ]);

        // Pre-resolve the File relations in the caller's (tenant) scope so the
        // Renderer's loadMissing() is a no-op and never queries the wrong DB. A
        // null id resolves to null → the Renderer falls back to a blank asset.
        $template->setRelation('logoFile', $this->resolveFile($assets['logo_file_id'] ?? null));
        $template->setRelation('presidentSignatureFile', $this->resolveFile($assets['president_signature_file_id'] ?? null));
        $template->setRelation('secretarySignatureFile', $this->resolveFile($assets['secretary_signature_file_id'] ?? null));

        return $template;
    }

    private function buildIssue(): IdCardIssue
    {
        // Unsaved: serial 'DEMO' → verificationUrl() = /verify/id-card/DEMO. The
        // one-year window gives the BS/AD date + "Valid Until" fields real values
        // to render (real fiscal-year validity is Track B's concern, not preview).
        return new IdCardIssue([
            'serial' => 'DEMO',
            'status' => IdCardIssue::STATUS_GENERATED,
            'valid_from' => Carbon::now()->startOfDay(),
            'valid_until' => Carbon::now()->addYear()->startOfDay(),
            'visible_to_member' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(IdCardTemplate $template): array
    {
        $payload = [
            'name' => 'Ram Bahadur Shrestha',
            'name_ne' => 'राम बहादुर श्रेष्ठ',
            'member_code' => 'DEMO-2082-0001',
            'membership_type' => 'General Member',
            'membership_type_ne' => 'साधारण सदस्य',
            'phone' => '+977 9800000000',
            'email' => 'member@example.org',
            'address' => 'Kathmandu Metropolitan City, Bagmati',
            'address_ne' => 'काठमाडौं महानगरपालिका, बागमती',
            'province' => 'Bagmati',
            'photo_url' => 'data:image/png;base64,'.self::DEMO_PHOTO_BASE64,
            'is_lifetime' => false,
        ];

        // Slot-map presets: write one demo string per declared token so the extra
        // card fields (position / citizenship / addresses / dates / reg numbers)
        // render. Every declared token is set so nothing leaks as "{{token}}".
        $options = is_array($template->options_json) ? $template->options_json : [];
        $fields = $options['fields'] ?? [];

        if (is_array($fields)) {
            foreach ($fields as $field) {
                if (! is_array($field)) {
                    continue;
                }

                $token = $field['token'] ?? null;
                if (! is_string($token) || trim($token) === '') {
                    continue;
                }

                $source = is_string($field['source'] ?? null) ? $field['source'] : '';
                $payload[$token] = $this->demoSlotValue($token, $source);
            }
        }

        return $payload;
    }

    private function demoSlotValue(string $token, string $source): string
    {
        // `text:` literals are printed verbatim on a real card — honour them so
        // the estd year + registration numbers show the operator's actual values.
        if (str_starts_with($source, 'text:')) {
            return trim(substr($source, 5));
        }

        return self::DEMO_SLOT_SAMPLES[$token] ?? 'नमूना';
    }

    /**
     * ONE shared font-face <style> for the whole gallery page. Emitting fonts
     * once here (instead of inlining the ~2.3 MB base64 block into all nine demo
     * SVGs) is why renderPreviewSvg() strips its per-SVG font block.
     *
     * We base64 only the Devanagari faces (essential — the layouts carry baked-in
     * Nepali labels that would otherwise render as tofu) and Marcellus (the
     * institutional serif). Latin 'Noto Sans' maps to a system sans via local()
     * — the superadmin layout already loads Open Sans — so no heavy Latin base64.
     */
    public function fontFaceStyle(): string
    {
        if (self::$fontFaceCache !== null) {
            return self::$fontFaceCache;
        }

        $faces = '';

        $devRegular = $this->fontDataUri('NotoSansDevanagari-Regular.ttf');
        $devBold = $this->fontDataUri('NotoSansDevanagari-Bold.ttf');
        $devSerifRegular = $this->fontDataUri('NotoSerifDevanagari-Regular.ttf');
        $devSerifBold = $this->fontDataUri('NotoSerifDevanagari-Bold.ttf');
        $marcellus = $this->fontDataUri('Marcellus-Regular.ttf');

        // Devanagari under BOTH families the layouts declare ('Noto Sans' with a
        // Devanagari unicode-range, and the explicit 'Noto Sans Devanagari').
        if ($devRegular !== null) {
            $faces .= "@font-face{font-family:'Noto Sans';src:url({$devRegular}) format('truetype');font-weight:normal;unicode-range:U+0900-097F,U+1CD0-1CFF,U+A8E0-A8FF;}";
            $faces .= "@font-face{font-family:'Noto Sans Devanagari';src:url({$devRegular}) format('truetype');font-weight:normal;}";
        }
        if ($devBold !== null) {
            $faces .= "@font-face{font-family:'Noto Sans';src:url({$devBold}) format('truetype');font-weight:bold;unicode-range:U+0900-097F,U+1CD0-1CFF,U+A8E0-A8FF;}";
            $faces .= "@font-face{font-family:'Noto Sans Devanagari';src:url({$devBold}) format('truetype');font-weight:bold;}";
        }

        // Latin 'Noto Sans' → a system sans (no base64). Open Sans is already
        // loaded by the superadmin layout; the rest are common OS fallbacks.
        $faces .= "@font-face{font-family:'Noto Sans';src:local('Open Sans'),local('Segoe UI'),local('Helvetica Neue'),local('Arial'),local('sans-serif');unicode-range:U+0000-024F;}";

        // Serif faces for the NCDA card preview: base64 the Devanagari serif
        // (baked-in Nepali labels would otherwise render tofu) and map the Latin
        // 'Noto Serif' to a system serif via local() — matching the light-weight
        // pattern used for 'Noto Sans' above. The printed card resolves the real
        // Noto Serif TTFs through librsvg/fontconfig regardless.
        if ($devSerifRegular !== null) {
            $faces .= "@font-face{font-family:'Noto Serif Devanagari';src:url({$devSerifRegular}) format('truetype');font-weight:normal;}";
        }
        if ($devSerifBold !== null) {
            $faces .= "@font-face{font-family:'Noto Serif Devanagari';src:url({$devSerifBold}) format('truetype');font-weight:bold;}";
        }
        $faces .= "@font-face{font-family:'Noto Serif';src:local('Noto Serif'),local('Georgia'),local('Times New Roman'),local('Times'),local('serif');unicode-range:U+0000-024F;}";

        if ($marcellus !== null) {
            $faces .= "@font-face{font-family:'Marcellus';src:url({$marcellus}) format('truetype');font-weight:normal;}";
        }

        return self::$fontFaceCache = '<style type="text/css">'.$faces.'</style>';
    }

    private function fontDataUri(string $filename): ?string
    {
        $path = resource_path('fonts/'.$filename);

        if (! is_file($path)) {
            return null;
        }

        $binary = @file_get_contents($path);
        if ($binary === false || $binary === '') {
            return null;
        }

        return 'data:font/ttf;base64,'.base64_encode($binary);
    }

    private function resolveFile(?int $fileId): ?File
    {
        if ($fileId === null) {
            return null;
        }

        return File::query()->find($fileId);
    }

    private function nonEmpty(?string $value): ?string
    {
        return ($value === null || $value === '') ? null : $value;
    }
}
