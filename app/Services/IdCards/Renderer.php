<?php

namespace App\Services\IdCards;

use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Services\IdCards\Rendering\IdCardRendererDriver;
use App\Support\Calendar\BsDateFormatter;
use App\Support\Calendar\FiscalYearValidity;
use App\Support\Calendar\NepaliCalendar;
use App\Support\Settings\Settings;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class Renderer
{
    public function __construct(
        private readonly IdCardRendererDriver $driver,
        private readonly FilesystemFactory $filesystem,
        private readonly FiscalYearValidity $fiscalYear = new FiscalYearValidity,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{front: string, back: string|null}
     */
    public function render(IdCardTemplate $template, IdCardIssue $issue, array $payload): array
    {
        $template->loadMissing(['logoFile', 'presidentSignatureFile', 'secretarySignatureFile']);

        $sanitizedPayload = $this->sanitizePayload($payload);
        $width = max(1, $template->width ?? 1012);
        $height = max(1, $template->height ?? 638);

        $layoutKey = $this->resolveLayoutKey($template);
        if ($layoutKey === null) {
            throw new RuntimeException('No valid ID card layouts available — check config/id-cards.php');
        }

        $frontSvg = $this->loadLayout($layoutKey, 'front');
        if ($frontSvg === null) {
            // Key is valid (per config) but SVG file is missing on disk.
            throw new RuntimeException("ID card layout SVG missing on disk: {$layoutKey}/front.svg");
        }

        $frontBinary = $this->driver->render(
            $this->substitute($frontSvg, $template, $issue, $sanitizedPayload, $layoutKey),
            ['width' => $width, 'height' => $height]
        );

        $backBinary = null;
        if ($template->has_back) {
            $backSvg = $this->loadLayout($layoutKey, 'back');
            if ($backSvg !== null) {
                $backBinary = $this->driver->render(
                    $this->substitute($backSvg, $template, $issue, $sanitizedPayload, $layoutKey),
                    ['width' => $width, 'height' => $height]
                );
            }
        }

        return ['front' => $frontBinary, 'back' => $backBinary];
    }

    /**
     * Build the substituted SVG STRING for a template + issue + payload WITHOUT
     * rasterizing (never touches the driver). Powers the superadmin design
     * gallery, which shows a live inline demo of every available design.
     *
     * Mirrors render()'s loadLayout() + substitute() path but returns the SVG
     * markup for one side. Fonts are NOT inlined here (inlineFonts=false): the
     * heavy base64 @font-face block would otherwise repeat once per card. The
     * caller emits ONE shared font-face <style> for the page instead
     * (see App\Services\IdCards\DemoPayloadBuilder::fontFaceStyle()).
     *
     * Returns null when no layout key can be resolved or the SVG file is missing
     * on disk, so the gallery can render a graceful "cannot preview" placeholder
     * instead of throwing.
     *
     * @param  array<string, mixed>  $payload
     */
    public function renderPreviewSvg(IdCardTemplate $template, IdCardIssue $issue, array $payload, string $side = 'front'): ?string
    {
        $template->loadMissing(['logoFile', 'presidentSignatureFile', 'secretarySignatureFile']);

        if (! in_array($side, ['front', 'back'], true)) {
            return null;
        }

        $sanitizedPayload = $this->sanitizePayload($payload);

        $layoutKey = $this->resolveLayoutKey($template);
        if ($layoutKey === null) {
            return null;
        }

        $svg = $this->loadLayout($layoutKey, $side);
        if ($svg === null) {
            return null;
        }

        return $this->substitute($svg, $template, $issue, $sanitizedPayload, $layoutKey, false);
    }

    private function loadLayout(string $key, string $side): ?string
    {
        $allowed = array_keys(config('id-cards.presets', []));
        if (! in_array($key, $allowed, true)) {
            return null;  // unknown key → treated as missing layout
        }
        if (! in_array($side, ['front', 'back'], true)) {
            return null;
        }
        $path = resource_path("idcards/layouts/{$key}/{$side}.svg");

        return file_exists($path) ? file_get_contents($path) : null;
    }

    /**
     * Resolve a usable layout key for the template.
     *
     * If the template's layout_key/preset_key is missing or refers to a key
     * no longer in config/id-cards.php, fall back to the configured default
     * and log a warning so the drift is visible without breaking rendering.
     *
     * Returns null only when the config has no presets at all — a hard misconfiguration.
     */
    private function resolveLayoutKey(IdCardTemplate $template): ?string
    {
        $validKeys = array_keys(config('id-cards.presets', []));
        if (empty($validKeys)) {
            return null;
        }

        $candidate = $template->layout_key ?: $template->preset_key;

        if ($candidate && in_array($candidate, $validKeys, true)) {
            return $candidate;
        }

        $fallback = in_array('horizontal-photo-left', $validKeys, true)
            ? 'horizontal-photo-left'
            : $validKeys[0];

        Log::warning('idcards.layout_key.invalid_falling_back', [
            'template_id' => $template->id,
            'requested' => $candidate ?: '(empty)',
            'fallback' => $fallback,
        ]);

        return $fallback;
    }

    private function substitute(string $svg, IdCardTemplate $template, IdCardIssue $issue, array $payload, string $layoutKey, bool $inlineFonts = true): string
    {
        // Per-preset BS date style. Presets that opt IN to 'long_ne' (e.g.
        // institutional-portrait-v2) render {{issue_bs}}/{{valid_bs}} in the long
        // Nepali form ("२०८३ असार १७ गते"); 'slash_ne' (ncda-portrait only) renders
        // the compact Devanagari slash form ("२०८४/०१/०१"). Every other (shipped)
        // layout declares no style and keeps the original ISO BS "YYYY-MM-DD", so the
        // DATE STRINGS it prints — and long_ne's — are byte-identical to before
        // slash_ne existed.
        //
        // That statement is about the dates ONLY. It is deliberately not a claim
        // about the whole SVG: {{fonts_style}} appears in all 19 shipped layouts, so
        // anything added to fontStyleBlock() changes every layout's output. When the
        // NCDA serif faces were added they did exactly that — +2.22 MB of base64 per
        // side on 8 presets that name no serif family at all. fontStyleBlock() is now
        // gated on what the layout actually names (see below), which is what restores
        // the byte-identity for those presets.
        $bsStyle = config("id-cards.presets.{$layoutKey}.bs_date_style");
        $longBs = $bsStyle === 'long_ne';
        $slashBs = $bsStyle === 'slash_ne';

        // T8: the back QR slot is 180 SVG-units wide (back.svg:39) and the
        // vertical-standard card renders at a 2× device scale (config/id-cards.php:8),
        // so the QR occupies 360px in the final PNG. Generating at 240px meant the
        // module grid was UPSCALED (240 → 360) and blurred to the point of being
        // hard to scan. Generate at 512px so the QR is DOWNSCALED into the slot,
        // keeping crisp module edges. margin(1) is preserved for a scannable quiet zone.
        $qrDataUri = app(QrCodeGenerator::class)->generate($issue->verificationUrl(), 512);

        // {{validity}} is shared by the 6 pre-existing layouts. Keep its ORIGINAL
        // semantics — only an explicit is_lifetime flag prints "Lifetime"; a plain
        // missing valid_until (e.g. board/founding members) must stay blank so an
        // official card never falsely claims lifetime validity.
        $isLifetime = ! empty($payload['is_lifetime']);
        $validity = $isLifetime
            ? 'Lifetime'
            : ($issue->valid_until?->format('Y-m-d') ?? '');

        // The institutional-portrait BS/AD "Valid Until" field additionally treats
        // "no expiry date at all" as Lifetime for display purposes only.
        $showLifetimeBs = $isLifetime || $issue->valid_until === null;

        // BS (Bikram Sambat) dates. Opt-in presets (institutional-portrait-v2)
        // render the long Nepali form "‹year› ‹month› ‹day› गते" to match the
        // approved mockup; all other layouts keep the original ISO BS
        // "YYYY-MM-DD". AD dates stay ASCII inside parentheses. Issue date =
        // valid_from; Valid Until = valid_until (blank/"Lifetime" when absent).
        $issueBs = match (true) {
            $slashBs => $this->bsSlash($issue->valid_from),
            $longBs => $this->bsLong($issue->valid_from),
            default => $this->bsDate($issue->valid_from) ?? '',
        };
        $issueAd = $issue->valid_from ? '('.$issue->valid_from->format('Y-m-d').')' : '';
        // Plain (un-parenthesised) issue date — matches how {{validity}} renders,
        // for layouts that show a single AD date (e.g. vertical-standard).
        $issued = $issue->valid_from?->format('Y-m-d') ?? '';

        if ($showLifetimeBs) {
            $validBs = 'Lifetime';
            $validAd = '';
        } else {
            // Nepali fiscal-year end (Ashadh month-end) prints as "‹year› असार मसान्त" —
            // the FY-correct, day-count-stable label (Ashadh is 31 or 32 days by year) —
            // instead of a literal "असार ३१ गते" under long_ne. slash_ne renders the raw
            // slash date (no FY label — the NCDA card prints an exact YYYY/MM/DD); any
            // other date keeps the long-BS form; default layouts keep ISO BS.
            $validBs = match (true) {
                $slashBs => $this->bsSlash($issue->valid_until),
                $longBs => $this->fiscalYear->maybeLabel($issue->valid_until) ?? $this->bsLong($issue->valid_until),
                default => $this->bsDate($issue->valid_until) ?? '',
            };
            $validAd = $issue->valid_until ? '('.$issue->valid_until->format('Y-m-d').')' : '';
        }

        $options = is_array($template->options_json) ? $template->options_json : [];

        // Collapse internal whitespace (newlines/tabs/runs) to single spaces on the
        // header fields. These are free-text tenant settings, and a stray newline
        // would render as a one-line string by librsvg but be MIS-MEASURED by the
        // shrink-to-fit measurer (imagettfbbox treats "\n" as a line break and
        // returns only the widest line), so an un-normalised name could be sized to
        // fit its widest word and then overflow when librsvg lays it out on one
        // line. Normalising here means the value that gets MEASURED (textFitTokens)
        // and the value that gets DRAWN (fixedMap) are byte-identical single-line
        // strings. TextFitter collapses too, defensively, for direct callers.
        $collapse = static fn (string $v): string => trim((string) preg_replace('/\s+/u', ' ', $v));

        $orgName = $collapse((string) Settings::get('org.name_en', ''));
        $orgNameNe = $collapse((string) Settings::get('org.name_ne', ''));
        $orgTagline = $collapse((string) ($options['tagline'] ?? Settings::get('org.tagline', '')));

        $presidentName = (string) ($options['president_name'] ?? Settings::get('org.president_name', ''));
        $secretaryName = (string) ($options['secretary_name'] ?? Settings::get('org.secretary_name', ''));

        // Dynamic token map: every SCALAR payload key becomes a {{key}} token.
        // This is what lets IssueService's per-tenant field-slot map introduce
        // NEW tokens (position, citizenship_no, permanent_address, joined_bs, …)
        // with zero Renderer edits — the value is already resolved into $payload.
        // The fixed map below is merged AFTER so it always wins for the tokens
        // that need special handling (colors, images, dates, escaped org fields).
        $dynamicMap = $this->dynamicTokenMap($payload);

        $fixedMap = [
            // Preview callers (renderPreviewSvg) skip the heavy per-SVG font block
            // and provide ONE shared font-face <style> for the whole page instead.
            // $svg (the RAW layout, before substitution) is passed so the block can
            // be scoped to the faces this layout's own font stacks name.
            '{{fonts_style}}' => $inlineFonts ? $this->fontStyleBlock($svg) : '',
            '{{primary}}' => $template->primary_color ?? '#12284C',
            '{{secondary}}' => $template->secondary_color ?? '#C9A24B',
            '{{accent}}' => $template->accent_color ?? '#C9A24B',
            '{{name}}' => htmlspecialchars((string) ($payload['name'] ?? ''), ENT_XML1),
            '{{name_ne}}' => htmlspecialchars((string) ($payload['name_ne'] ?? ''), ENT_XML1),
            '{{member_code}}' => htmlspecialchars((string) ($payload['member_code'] ?? ''), ENT_XML1),
            '{{membership_type}}' => htmlspecialchars((string) ($payload['membership_type'] ?? ''), ENT_XML1),
            '{{membership_type_ne}}' => htmlspecialchars((string) ($payload['membership_type_ne'] ?? ''), ENT_XML1),
            '{{phone}}' => htmlspecialchars((string) ($payload['phone'] ?? ''), ENT_XML1),
            '{{email}}' => htmlspecialchars((string) ($payload['email'] ?? ''), ENT_XML1),
            '{{address}}' => htmlspecialchars((string) ($payload['address'] ?? ''), ENT_XML1),
            '{{province}}' => htmlspecialchars((string) ($payload['province'] ?? ''), ENT_XML1),
            '{{address_ne}}' => htmlspecialchars((string) ($payload['address_ne'] ?? ''), ENT_XML1),
            '{{validity}}' => htmlspecialchars($validity, ENT_XML1),
            '{{issue_bs}}' => htmlspecialchars($issueBs, ENT_XML1),
            '{{issue_ad}}' => htmlspecialchars($issueAd, ENT_XML1),
            '{{issued}}' => htmlspecialchars($issued, ENT_XML1),
            '{{valid_bs}}' => htmlspecialchars($validBs, ENT_XML1),
            '{{valid_ad}}' => htmlspecialchars($validAd, ENT_XML1),
            '{{org_name}}' => htmlspecialchars($orgName, ENT_XML1),
            '{{org_name_ne}}' => htmlspecialchars($orgNameNe, ENT_XML1),
            '{{org_tagline}}' => htmlspecialchars($orgTagline, ENT_XML1),
            '{{president_name}}' => htmlspecialchars($presidentName, ENT_XML1),
            '{{secretary_name}}' => htmlspecialchars($secretaryName, ENT_XML1),
            '{{photo}}' => $this->resolvePhoto($payload) ?? $this->blankPngDataUri(),
            '{{logo}}' => $this->assetFor($template->logoFile) ?? $this->blankPngDataUri(),
            '{{president_signature}}' => $this->assetFor($template->presidentSignatureFile) ?? $this->blankPngDataUri(),
            '{{secretary_signature}}' => $this->assetFor($template->secretarySignatureFile) ?? $this->blankPngDataUri(),
            '{{qr}}' => $qrDataUri ?: $this->blankPngDataUri(),
            // Token support is retained, but NO shipped layout draws it any more:
            // the human-readable verify URL was removed from every back.svg (it was
            // unreadable at card scale, went stale whenever a tenant changed domain,
            // and nobody ever typed it). The QR — which encodes this same URL — is
            // the verification affordance. Kept mapped so a custom/legacy layout that
            // still references {{verification_url}} resolves rather than rendering
            // blank via stripUnresolvedTokens(). See tests/Feature/IdCards/LayoutSvgContractTest.
            '{{verification_url}}' => htmlspecialchars($issue->verificationUrl(), ENT_XML1),
        ];

        // Shrink-to-fit font sizes for the header text ({{org_name_size}} & co).
        // Layout-scoped: only presets that declare `text_fit` in config/id-cards.php
        // get these tokens, and only the layouts that consume them are affected —
        // so a legacy layout's hard-coded font-size is untouched.
        $fitMap = $this->textFitTokens($layoutKey, array_merge($payload, [
            'org_name' => $orgName,
            'org_name_ne' => $orgNameNe,
            'org_tagline' => $orgTagline,
        ]));

        // Fixed map wins over dynamic on key collisions (name, phone, dates, …);
        // fitMap wins over both for the shrink-to-fit size tokens. strtr()'s
        // array form replaces the LONGEST matching key at each position
        // regardless of array order, so {{org_name_size}} is never shadowed by
        // {{org_name}}.
        $resolvedMap = array_merge($dynamicMap, $fixedMap, $fitMap);

        // Hide-if-blank field groups: a layout row wrapped in
        // <g data-field="token[,token2,...]">…</g> is removed WHOLESALE (label
        // included) when every token it wraps resolves to blank, instead of
        // leaving a bare "Label :" behind. Must run BEFORE strtr() below, against
        // the resolved-but-not-yet-substituted map, so it can tell blank from
        // populated. See stripBlankFieldGroups() for the mechanism.
        $svg = $this->stripBlankFieldGroups($svg, $resolvedMap);

        // Evenly re-space whichever `field_slot_N` rows survived the strip
        // above, so a tenant with fewer than six configured rows doesn't end
        // up with an uneven double-gap wherever a middle row was removed.
        // Must run AFTER stripBlankFieldGroups() (only surviving rows should
        // be redistributed) and BEFORE strtr() (it matches on the raw
        // `data-field="field_slot_N"` markup, not the substituted output).
        // See redistributeFieldRows() for the mechanism.
        $svg = $this->redistributeFieldRows($svg);

        $rendered = strtr($svg, $resolvedMap);

        // Blank-if-absent guarantee: any {{token}} a layout declares but that was
        // never provided (e.g. a NEW field a tenant's slot map omits, or an empty
        // optional field) must render blank — never leak the literal "{{token}}".
        // Mirrors the graceful validity/lifetime pattern for the fixed tokens.
        // Existing fully-mapped layouts have no leftovers, so this is a no-op there.
        return $this->stripUnresolvedTokens($rendered);
    }

    /**
     * Build the {{<field>_size}} font-size tokens for the resolved layout.
     *
     * The org name is a free-text tenant setting, so a long one used to run off
     * the edge of the card and get clipped by the card's rounded clip-path. Each
     * preset that wants shrink-to-fit declares its boxes under
     * `id-cards.presets.<key>.text_fit`; the size is resolved here (server-side,
     * against the real font metrics) and substituted into the SVG as a plain
     * font-size attribute, because librsvg has no JS and its textLength support is
     * unreliable. See TextFitter for the measurement contract.
     *
     * A spec's `source` names the token whose TEXT is being measured, letting the
     * front and back of one layout size the SAME string differently (the back
     * draws the org name smaller, so it needs its own base/box).
     *
     * Presets without a `text_fit` block get no tokens at all — their layouts keep
     * their hard-coded sizes and render byte-identically.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    private function textFitTokens(string $layoutKey, array $values): array
    {
        $specs = config("id-cards.presets.{$layoutKey}.text_fit", []);

        if (! is_array($specs) || $specs === []) {
            return [];
        }

        $fitter = app(TextFitter::class);
        $tokens = [];

        foreach ($specs as $field => $spec) {
            if (! is_array($spec)) {
                continue;
            }

            $source = $spec['source'] ?? $field;
            $text = $values[$source] ?? '';

            $tokens['{{'.$field.'_size}}'] = (string) $fitter->fit(
                is_scalar($text) ? (string) $text : '',
                $spec
            );
        }

        return $tokens;
    }

    /**
     * Build {{key}} => escaped-value replacements from every scalar payload key.
     *
     * Non-scalar values (arrays/objects such as a raw custom-field bag) are
     * skipped — they can't be printed onto the card. Values are XML-escaped to
     * match the fixed map so member data can never break the SVG markup.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function dynamicTokenMap(array $payload): array
    {
        $map = [];

        foreach ($payload as $key => $value) {
            if (! is_scalar($value)) {
                continue;
            }

            $map['{{'.$key.'}}'] = htmlspecialchars((string) $value, ENT_XML1);
        }

        return $map;
    }

    /**
     * Hide-if-blank field groups: the general "suppress this whole row when its
     * value is empty" primitive.
     *
     * A layout marks a label+value row with `<g data-field="token">…</g>` (or
     * `data-field="token1,token2"` for a row whose value is composed of more than
     * one token — hidden only when ALL of them are blank, so a partially-filled
     * composite value still renders as today). When every wrapped token resolves
     * to an empty string, the ENTIRE group — label, colon, value, whatever markup
     * it wraps — is dropped from the output, rather than leaving a bare
     * "Label :" behind. A group with at least one non-blank token is left
     * completely untouched (including its raw `{{token}}` placeholders), which
     * then get replaced normally by the strtr() pass that follows this call.
     *
     * This is intentionally generic — it inspects the `data-field` attribute
     * only, never a specific token name — so it powers today's Rolpali
     * `contact_no` fix and is ready for the planned per-tenant field-picker (up
     * to 9 configurable rows) to reuse without any Renderer changes: a new
     * wrapped row just needs `data-field="<its token>"` in the SVG.
     *
     * Matching constraint: a `data-field` group must NOT contain a nested `<g>` —
     * it wraps leaf markup (`<text>`, `<line>`, …), not sub-groups. The
     * non-greedy match stops at the first `</g>`, which is exactly this group's
     * own closing tag as long as that constraint holds.
     *
     * @param  array<string, string>  $resolvedMap  {{token}} => substituted value (absent key ⇒ blank)
     */
    private function stripBlankFieldGroups(string $svg, array $resolvedMap): string
    {
        return preg_replace_callback(
            '/<g\s+data-field="([a-zA-Z0-9_,]+)"[^>]*>.*?<\/g>/s',
            function (array $matches) use ($resolvedMap): string {
                foreach (explode(',', $matches[1]) as $token) {
                    $value = $resolvedMap['{{'.trim($token).'}}'] ?? '';
                    if (trim($value) !== '') {
                        return $matches[0]; // at least one wrapped token has content — keep the row
                    }
                }

                return ''; // every wrapped token is blank — hide the entire row
            },
            $svg
        ) ?? $svg;
    }

    /**
     * Evenly redistribute the y-positions of SURVIVING `field_slot_N` rows,
     * after stripBlankFieldGroups() has already removed the blank ones.
     *
     * Each field-slot row's original position is a fixed baseline (36px
     * apart in institutional-portrait-v2 today), so when a tenant configures
     * fewer than six rows the survivors used to keep their ORIGINAL y —
     * leaving an ugly uneven double-gap wherever a middle row was removed —
     * instead of closing up evenly. This spreads whatever N rows survived
     * across the SAME top-to-bottom span the full set already occupied, in
     * equal steps.
     *
     * नाम — the always-shown fixed row rendered just above this block — is
     * untouched: it is never wrapped in a `data-field` group, so it can never
     * match here; it stays the fixed anchor these rows are redistributed
     * beneath, not part of the redistribution itself.
     *
     * Purely geometry-derived from the SVG's OWN existing y-values (never a
     * hardcoded layout constant), so this generalises unchanged to any
     * current/future layout that adopts the same `field_slot_N` row
     * convention with different geometry — it will just read that layout's
     * own top/bottom instead.
     *
     * Algorithm: match every surviving `<g data-field="field_slot_<digits>">`
     * row (and ONLY that exact family — a composite `data-field="a,b"` group
     * or an unrelated single-element `data-field="contact_no"` attribute
     * elsewhere in the same file never matches), in document order. For the
     * i-th surviving row (0-indexed), read its existing y from its first
     * `<text>` child, then set:
     *
     *   new_y = round(top + i * (bottom - top) / (N - 1))
     *
     * where top/bottom are the min/max of the surviving rows' OWN existing y
     * values and N is the surviving count. Every `<text>` y attribute inside
     * that one row is rewritten to the same new_y, keeping the row's label,
     * colon and value baseline-aligned as before. Fewer than 2 surviving rows
     * is left unchanged — nothing meaningful to redistribute.
     *
     * Sanity check (also locked in by IdCardEqualFieldGapsTest): with all 6
     * rows present, top=682/bottom=862/N=6 reproduces the original
     * 682/718/754/790/826/862 exactly — the fully-populated case renders
     * byte-identical to before this method existed.
     */
    private function redistributeFieldRows(string $svg): string
    {
        if (! preg_match_all(
            '/<g\s+data-field="field_slot_\d+"[^>]*>.*?<\/g>/s',
            $svg,
            $matches,
            PREG_OFFSET_CAPTURE
        )) {
            return $svg;
        }

        $rows = [];
        foreach ($matches[0] as [$groupSvg, $offset]) {
            if (! preg_match('/<text\s[^>]*\by="(\d+)"/', $groupSvg, $yMatch)) {
                continue; // no measurable baseline on this row — nothing to redistribute for it
            }

            $rows[] = ['svg' => $groupSvg, 'offset' => $offset, 'y' => (int) $yMatch[1]];
        }

        $count = count($rows);
        if ($count < 2) {
            return $svg; // 0 or 1 surviving row — no gaps to even out
        }

        $ys = array_column($rows, 'y');
        $top = min($ys);
        $bottom = max($ys);

        // Rewrite the highest offset first so earlier (lower) offsets stay
        // valid even when a replacement's length differs from the original
        // (e.g. the new y has a different digit count).
        foreach (array_reverse(array_keys($rows)) as $i) {
            $row = $rows[$i];
            $newY = (int) round($top + $i * ($bottom - $top) / ($count - 1));

            $newGroupSvg = preg_replace_callback(
                '/(<text\s[^>]*\by=")\d+(")/',
                fn (array $m): string => $m[1].$newY.$m[2],
                $row['svg']
            ) ?? $row['svg'];

            $svg = substr_replace($svg, $newGroupSvg, $row['offset'], strlen($row['svg']));
        }

        return $svg;
    }

    /**
     * Remove any remaining unresolved snake_case tokens after substitution so a
     * declared-but-unprovided field renders blank instead of leaking "{{token}}".
     */
    private function stripUnresolvedTokens(string $svg): string
    {
        return preg_replace('/\{\{[a-zA-Z0-9_]+\}\}/', '', $svg) ?? $svg;
    }

    /**
     * Convert an AD date to a Bikram Sambat "YYYY-MM-DD" string in ASCII
     * numerals (the original/default form for shipped layouts). Returns null
     * when the date is missing or falls outside the supported BS range
     * (graceful degradation — the field renders blank).
     */
    private function bsDate(?CarbonInterface $date): ?string
    {
        if ($date === null) {
            return null;
        }

        try {
            $bs = app(NepaliCalendar::class)->toBs($date);
        } catch (\Throwable) {
            return null;
        }

        if (! $bs) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $bs['year'], $bs['month'], $bs['day']);
    }

    /**
     * Convert an AD date to the long Nepali BS string
     * "‹Devanagari year› ‹Nepali month name› ‹Devanagari day› गते" (opt-in
     * presets only). Returns '' when the date is missing or falls outside the
     * supported BS range (graceful degradation — the field renders blank).
     */
    private function bsLong(?CarbonInterface $date): string
    {
        if ($date === null) {
            return '';
        }

        try {
            $bs = app(NepaliCalendar::class)->toBs($date);
        } catch (\Throwable) {
            return '';
        }

        return $bs ? BsDateFormatter::long($bs) : '';
    }

    /**
     * Convert an AD date to the compact Devanagari slash BS string
     * "YYYY/MM/DD" (opt-in `slash_ne` presets only — ncda-portrait). Returns ''
     * when the date is missing or falls outside the supported BS range
     * (graceful degradation — the field renders blank).
     */
    private function bsSlash(?CarbonInterface $date): string
    {
        if ($date === null) {
            return '';
        }

        try {
            $bs = app(NepaliCalendar::class)->toBs($date);
        } catch (\Throwable) {
            return '';
        }

        return $bs ? BsDateFormatter::slash($bs) : '';
    }

    private function blankPngDataUri(): string
    {
        // 1×1 transparent PNG; prevents Imagick from emitting blank output
        // when href="" (which it silently does).
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkAAIAAAoAAv/lxKUAAAAASUVORK5CYII=';
    }

    /**
     * @return array<string, string>
     */
    private function sanitizePayload(array $payload): array
    {
        $clean = [];

        foreach ($payload as $key => $value) {
            if (is_array($value) || is_object($value)) {
                $clean[$key] = $value;

                continue;
            }

            $stringValue = (string) $value;
            $stringValue = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $stringValue) ?? $stringValue;
            $clean[$key] = trim($stringValue);
        }

        return $clean;
    }

    private function resolvePhoto(array $payload): ?string
    {
        $photoUrl = Arr::get($payload, 'photo_url');

        if (! $photoUrl || ! is_string($photoUrl)) {
            return null;
        }

        // If it's already a data URI, return as-is
        if (str_starts_with($photoUrl, 'data:')) {
            return $photoUrl;
        }

        // Try to fetch the image and convert to data URI for rendering
        try {
            $contents = file_get_contents($photoUrl);
            if ($contents !== false) {
                $mime = 'image/jpeg';
                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $detected = $finfo->buffer($contents);
                if ($detected) {
                    $mime = $detected;
                }

                return 'data:'.$mime.';base64,'.base64_encode($contents);
            }
        } catch (\Throwable) {
            // Failed to fetch photo, proceed without it
        }

        return null;
    }

    private function assetFor(?File $file): ?string
    {
        if (! $file) {
            return null;
        }

        $disk = $this->filesystem->disk($file->disk);

        if (! $disk->exists($file->path)) {
            return null;
        }

        $binary = $disk->get($file->path);
        if ($binary === false || $binary === null) {
            return null;
        }

        $mime = $file->mime_type ?: 'image/png';

        return sprintf('data:%s;base64,%s', $mime, base64_encode($binary));
    }

    /**
     * Faces embedded for EVERY layout: the sans stack all 19 layouts name, plus
     * the small (46 KB) Marcellus display serif.
     *
     * T7-007: mirror the cert renderer pattern — register Devanagari faces
     * alongside Latin so Nepali names/labels rasterise instead of falling back to
     * tofu in wkhtmltopdf/Imagick.
     *
     * @var array<string, string>
     */
    private const BASE_FONT_FILES = [
        'notoSansRegular' => 'NotoSans-Regular.ttf',
        'notoSansSemiBold' => 'NotoSans-SemiBold.ttf',
        'notoSansDevanagariRegular' => 'NotoSansDevanagari-Regular.ttf',
        'notoSansDevanagariBold' => 'NotoSansDevanagari-Bold.ttf',
        // Display serif for org + member names (institutional-portrait layout).
        'marcellus' => 'Marcellus-Regular.ttf',
    ];

    /**
     * Serif faces for the NCDA card (Latin headline + Devanagari), which reproduces
     * the physical card's traditional serif print type.
     *
     * These four are 2.22 MB of base64 — ~75% MORE than the whole base set — and
     * they are LOADED ONLY for a layout whose markup actually names 'Noto Serif'
     * (see fontStyleBlock()). Emitting them unconditionally took every preset's
     * font block from 2.83 MB to 5.05 MB per side, twice per card, for eight
     * presets that name no serif family at all — and librsvg (the production
     * rasteriser) ignores @font-face entirely, so it bought those presets nothing
     * even in principle.
     *
     * @var array<string, string>
     */
    private const SERIF_FONT_FILES = [
        'notoSerifRegular' => 'NotoSerif-Regular.ttf',
        'notoSerifBold' => 'NotoSerif-Bold.ttf',
        'notoSerifDevanagariRegular' => 'NotoSerifDevanagari-Regular.ttf',
        'notoSerifDevanagariBold' => 'NotoSerifDevanagari-Bold.ttf',
    ];

    /**
     * Memoised font data-URIs, keyed by variant ('base' | 'serif').
     *
     * STATIC on purpose. The map is a pure function of files that ship in the
     * image and cannot change while the process lives, and the cost of rebuilding
     * it is ~3 MB (base) / ~5 MB (serif) of file reads + base64 EACH TIME. A
     * bulk issue run resolves a fresh Renderer per card, so an instance-level
     * cache would still pay that per card; a static one pays it once per worker.
     *
     * @var array<string, array<string, string>>
     */
    private static array $fontSourceCache = [];

    /**
     * Memoised <style> blocks, keyed by the same variant.
     *
     * @var array<string, string>
     */
    private static array $fontStyleCache = [];

    /**
     * @return array<string, string>
     */
    private function fontSources(bool $includeSerif = true): array
    {
        $variant = $includeSerif ? 'serif' : 'base';

        if (isset(self::$fontSourceCache[$variant])) {
            return self::$fontSourceCache[$variant];
        }

        $fonts = [];
        $fontFiles = $includeSerif
            ? self::BASE_FONT_FILES + self::SERIF_FONT_FILES
            : self::BASE_FONT_FILES;

        foreach ($fontFiles as $key => $filename) {
            $path = resource_path('fonts/'.$filename);

            if (! file_exists($path)) {
                continue;
            }

            $binary = file_get_contents($path);
            if ($binary === false) {
                continue;
            }

            // T7-002: validate TTF/OTF magic bytes — prevents HTML-as-font silent fallback
            // (wkhtmltopdf will accept any base64 blob and silently substitute sans-serif).
            $magic = substr($binary, 0, 4);
            $validMagic = [
                "\x00\x01\x00\x00", // TTF
                'OTTO',             // OTF
                'true',             // TrueType (legacy)
                'typ1',             // PostScript Type 1
            ];
            if (! in_array($magic, $validMagic, true)) {
                throw new RuntimeException(sprintf(
                    'Invalid font binary at %s — first 4 bytes: %s (expected TTF/OTF magic)',
                    $path,
                    bin2hex($magic)
                ));
            }

            $fonts[$key] = sprintf('data:font/ttf;base64,%s', base64_encode($binary));
        }

        return self::$fontSourceCache[$variant] = $fonts;
    }

    /**
     * Emit a <style> block that base64-embeds the Devanagari + Latin faces as CSS
     * font-face rules.
     *
     * WHO ACTUALLY READS THIS
     * ───────────────────────
     * BROWSERS ONLY. This block is what makes the *inline SVG previews* correct —
     * the tenant-admin designer preview, the superadmin design gallery and the
     * member's /id-card page all drop the SVG straight into the DOM, where the
     * browser honours `src:url(data:font/ttf;base64,…)` and paints Nepali text
     * with the exact faces this repo ships.
     *
     * It is INERT for the production rasteriser. Cards are rendered by
     * Imagick → librsvg, and librsvg resolves fonts through fontconfig/Pango; it
     * ignores @font-face `src` data-URIs entirely. Rasterised glyph coverage
     * therefore comes ONLY from fonts installed in the container image — see the
     * "Fonts" block in the Dockerfile (repo TTFs → /usr/share/fonts/truetype/fewaoms
     * + `fc-cache -f`, with `font-noto-devanagari` as a system-wide safety net and
     * docker/fonts/local.conf adding a weak Devanagari fallback). Before that
     * install the image only carried DejaVu, `fc-list :lang=ne` returned 0, and
     * every Nepali glyph on every tenant's card rasterised as tofu (□□□) — while
     * these very previews looked perfect, which is exactly why the bug survived.
     *
     * KEEP BOTH. They serve different renderers: this block for the browser, the
     * fontconfig install for librsvg. Deleting either one silently breaks one half
     * of the pipeline. The layout SVGs additionally name 'Noto Sans Devanagari'
     * in every font-family stack, which is belt-and-braces for both paths.
     *
     * SCOPED TO WHAT THE LAYOUT NAMES, AND MEMOISED
     * ─────────────────────────────────────────────
     * Because the block only ever serves BROWSERS, a face no font-family stack in
     * this SVG names is dead weight in every renderer: the browser never matches
     * it and librsvg never reads it. The four Noto Serif faces are therefore
     * emitted only when the layout's markup names 'Noto Serif' (which covers
     * 'Noto Serif Devanagari' too, since that name contains it) — ncda-portrait
     * today, and automatically any future layout that adopts the serif stack. The
     * detection is on the FAMILY NAME rather than on a hardcoded layout key so a
     * new serif layout needs no edit here, and a layout that drops the serif stack
     * stops paying for it in the same commit.
     *
     * The result is cached per variant because the block is otherwise rebuilt from
     * scratch — file reads + base64 — on EVERY call, i.e. twice per card
     * (front + back) plus once more per preview.
     *
     * @param  string  $svg  the RAW layout markup, used to detect which families it names
     */
    private function fontStyleBlock(string $svg = ''): string
    {
        // 'Noto Serif' is a prefix of 'Noto Serif Devanagari', so one check covers
        // both serif families. An empty $svg (defensive default for any direct
        // caller) asks for the full set rather than silently dropping faces.
        $includeSerif = $svg === '' || str_contains($svg, 'Noto Serif');
        $variant = $includeSerif ? 'serif' : 'base';

        if (isset(self::$fontStyleCache[$variant])) {
            return self::$fontStyleCache[$variant];
        }

        $sources = $this->fontSources($includeSerif);
        if (empty($sources)) {
            return '';
        }
        $faces = '';
        if (! empty($sources['notoSansRegular'])) {
            $faces .= "@font-face{font-family:'Noto Sans';src:url({$sources['notoSansRegular']}) format('truetype');font-weight:normal;}";
        }
        if (! empty($sources['notoSansSemiBold'])) {
            $faces .= "@font-face{font-family:'Noto Sans';src:url({$sources['notoSansSemiBold']}) format('truetype');font-weight:bold;}";
        }
        // T7-007: emit Devanagari @font-face under the same family name so SVG
        // layouts that only specify font-family:'Noto Sans' transparently get
        // glyph coverage for Nepali text (browser/wkhtmltopdf font matching
        // falls back across @font-face entries with the same family name).
        if (! empty($sources['notoSansDevanagariRegular'])) {
            $faces .= "@font-face{font-family:'Noto Sans';src:url({$sources['notoSansDevanagariRegular']}) format('truetype');font-weight:normal;unicode-range:U+0900-097F,U+1CD0-1CFF,U+A8E0-A8FF;}";
            $faces .= "@font-face{font-family:'Noto Sans Devanagari';src:url({$sources['notoSansDevanagariRegular']}) format('truetype');font-weight:normal;}";
        }
        if (! empty($sources['notoSansDevanagariBold'])) {
            $faces .= "@font-face{font-family:'Noto Sans';src:url({$sources['notoSansDevanagariBold']}) format('truetype');font-weight:bold;unicode-range:U+0900-097F,U+1CD0-1CFF,U+A8E0-A8FF;}";
            $faces .= "@font-face{font-family:'Noto Sans Devanagari';src:url({$sources['notoSansDevanagariBold']}) format('truetype');font-weight:bold;}";
        }
        // Serif faces for the NCDA card. Latin 'Noto Serif' (headline + lines) and
        // 'Noto Serif Devanagari' (Nepali) under their own family names, so the
        // browser previews match the serif print type. Inert for librsvg (which
        // resolves these same TTFs through fontconfig), like the sans block above.
        // Absent entirely unless the layout names them — see the gate above.
        if (! empty($sources['notoSerifRegular'])) {
            $faces .= "@font-face{font-family:'Noto Serif';src:url({$sources['notoSerifRegular']}) format('truetype');font-weight:normal;}";
        }
        if (! empty($sources['notoSerifBold'])) {
            $faces .= "@font-face{font-family:'Noto Serif';src:url({$sources['notoSerifBold']}) format('truetype');font-weight:bold;}";
        }
        if (! empty($sources['notoSerifDevanagariRegular'])) {
            $faces .= "@font-face{font-family:'Noto Serif Devanagari';src:url({$sources['notoSerifDevanagariRegular']}) format('truetype');font-weight:normal;}";
        }
        if (! empty($sources['notoSerifDevanagariBold'])) {
            $faces .= "@font-face{font-family:'Noto Serif Devanagari';src:url({$sources['notoSerifDevanagariBold']}) format('truetype');font-weight:bold;}";
        }
        // Display serif (Marcellus) for org + member names on the
        // institutional-portrait layout. Latin-only face; Devanagari names keep
        // their own 'Noto Sans Devanagari' family so both scripts render.
        if (! empty($sources['marcellus'])) {
            $faces .= "@font-face{font-family:'Marcellus';src:url({$sources['marcellus']}) format('truetype');font-weight:normal;}";
        }

        return self::$fontStyleCache[$variant] = '<style type="text/css"><![CDATA['.$faces.']]></style>';
    }
}
