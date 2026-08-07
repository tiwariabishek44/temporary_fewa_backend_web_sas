<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\RegistrationField;
use App\Models\Tenant;
use App\Services\IdCards\DemoPayloadBuilder;
use App\Services\IdCards\Renderer;
use App\Services\IdCards\TemplateService;
use App\Support\Theme\ColorPalette;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Superadmin per-tenant ID-card design manager (child tab of TenantDetail).
 *
 * Mirrors the TenantColors structure: `mount()` is cheap; `loadIdCardTab()`
 * does the cross-DB read inside `$this->tenant->run()` (called via wire:init).
 * EVERY id-card read/write touches the TENANT database, so every one is wrapped
 * in `$this->tenant->run(...)` with a try/catch(\Throwable) that flashes
 * `id_card_error` on failure (same shape as TenantDetail::loadThemeTab).
 *
 * Assignment is IMMUTABLE (D2): reassigning branding calls
 * TemplateService::assignDesignForTenant(), which MINTS A NEW IdCardTemplate
 * version and flips `is_default` — it never mutates an in-use row. Because
 * IssueService selects the default (is_default desc, id asc) only when a NEW
 * membership is issued a card, reassigning affects FUTURE members only (D3):
 * already-issued cards keep their template_id → their original row → their
 * original look. There is deliberately NO bulk-regenerate action here.
 *
 * A superadmin has no AdminUser row in the tenant DB, so the design actor is
 * passed as null (createVersion stores created_by/updated_by = null), exactly
 * like TenantColors passes updated_by = null for tenant theme writes.
 */
class TenantIdCard extends Component
{
    use WithFileUploads;

    public Tenant $tenant;

    public bool $loaded = false;

    /** True when the tenant DB read failed (drives a Retry affordance). */
    public bool $loadFailed = false;

    // --- Current default design (read from the tenant DB) -------------------

    public bool $hasTemplate = false;

    public ?int $currentTemplateId = null;

    public string $currentPresetKey = '';

    public string $currentLayoutKey = '';

    public string $currentName = '';

    public ?string $currentPrimary = null;

    public ?string $currentSecondary = null;

    public ?string $currentAccent = null;

    public ?string $currentLogoUrl = null;

    public ?string $currentPresidentSignatureUrl = null;

    public ?string $currentSecretarySignatureUrl = null;

    /**
     * The president/approver name currently persisted in the default
     * template's options_json['president_name'] — the SAME source
     * Renderer::substitute() reads FIRST (ahead of the
     * Settings::get('org.president_name') fallback). Shown read-only in the
     * "current design" panel next to the signature previews.
     */
    public string $currentPresidentName = '';

    /**
     * The current default template's slot-map (options_json['fields']) shown
     * read-only in the "current design" panel.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $currentFields = [];

    /** How many cards have already been issued (context for the D3 warning). */
    public int $issuedCount = 0;

    // --- Reassign / branding form ------------------------------------------

    public string $presetKey = 'vertical-standard';

    public string $name = '';

    public string $primaryColor = '';

    public string $secondaryColor = '';

    public string $accentColor = '';

    /** Optional new logo upload (Livewire temporary file). */
    public $logoUpload;

    /** Optional new president / secretary signature uploads (Livewire temp files). */
    public $presidentSignatureUpload;

    public $secretarySignatureUpload;

    /**
     * President / approver name printed under the "प्रमाणित गर्ने" (Certified
     * by) label beside the president's signature (institutional-portrait-v2
     * and the legacy institutional-portrait layout both read this token).
     * Persisted to IdCardTemplate.options_json['president_name'] — the SAME
     * storage location Renderer::substitute() checks FIRST, ahead of the
     * Settings::get('org.president_name') fallback — so no other write path
     * is needed. Blank clears the name (the card then renders the label with
     * a blank name rather than a leftover/fake placeholder).
     */
    public string $presidentName = '';

    /**
     * Field-slot map JSON (advanced) for presets that bind extra card tokens to
     * a member's custom fields (institutional-portrait-v2). Persisted to
     * IdCardTemplate.options_json['fields']. Prefilled with a sensible default
     * when a slot-map preset is selected; editable so each tenant can tune the
     * bindings and the `text:` literals (estd year, registration numbers).
     */
    public string $fieldsJson = '';

    /**
     * Whether the currently-selected preset drives a slot map (controls the
     * advanced JSON editor's visibility). Kept in sync with $presetKey.
     */
    public bool $supportsSlotMap = false;

    /**
     * The PRIMARY field picker: the operator's picks for institutional-portrait-v2's
     * six configurable "member info" row slots, keyed '1'..'6' (string keys for a
     * stable wire:model="rowFieldChoices.N" binding). Each value is a catalog key
     * (== the picked field's `source` string, e.g. "custom:permanent_address") or
     * '' for an unused slot. Name / issue date / end date are NOT here — they are
     * always-on, non-removable, and need no plumbing: they render from Renderer's
     * own fixed {{name}}/{{issue_bs}}/{{valid_bs}} tokens regardless of this map.
     *
     * $fieldsJson (the advanced JSON textarea) remains the single value
     * assignDesign() actually validates/persists — this picker is a friendlier
     * front end that keeps it in sync (see syncFieldsJsonFromRowChoices()), so
     * NO changes were needed to the persistence path itself.
     *
     * @var array<string, string>
     */
    public array $rowFieldChoices = ['1' => '', '2' => '', '3' => '', '4' => '', '5' => '', '6' => ''];

    /**
     * Every field the picker can offer for a row slot: a handful of built-in
     * member columns (self::builtinRowFields()) plus this TENANT's own active
     * RegistrationField custom fields (queried inside tenant scope by
     * loadIdCardTab() — includes permanent_address/temporary_address when this
     * tenant collects them). Keyed by `source`, the exact string persisted into
     * options_json['fields'][]['source'] — one id scheme, no translation layer.
     * deriveRowFieldChoices() additionally injects a synthetic "existing" entry
     * for any already-bound source the curated catalog doesn't otherwise cover
     * (e.g. a hand-edited binding), so the picker never silently drops it.
     *
     * @var array<string, array{token: string, source: string, label_ne: string, label_en: string, group: string}>
     */
    public array $rowFieldCatalog = [];

    /**
     * ALL ID-card designs the superadmin can pick from — every config preset that
     * has a layout directory on disk (not just the two flagged `selectable`). The
     * owner wants to SEE the full catalogue and choose which to allow per tenant;
     * legacy/frozen presets are shown labelled but remain pickable. Keyed by
     * preset key, value is the config/id-cards.php entry.
     *
     * @var array<string, array<string, mixed>>
     */
    public array $presets = [];

    /**
     * Visual gallery: one entry per available design, each carrying the inline
     * demo SVG rendered ONCE on load (font base64 is heavy — never rebuilt per
     * Livewire round-trip). Shape:
     *   ['key','name','layout_key','selectable'(bool),'svg'(?string),'error'(?string)].
     *
     * @var array<int, array<string, mixed>>
     */
    public array $galleryPreviews = [];

    /**
     * Inline demo SVG of the tenant's CURRENTLY-ASSIGNED design (real colours +
     * logo/signatures + slot map), shown in the "Current ID-Card Design" panel in
     * place of the old flat colour swatches. Null when there is no template yet or
     * the current design cannot be previewed.
     */
    public ?string $currentPreviewSvg = null;

    protected TemplateService $templateService;

    public function boot(TemplateService $templateService): void
    {
        $this->templateService = $templateService;
    }

    public function mount(): void
    {
        // Cheap, tenant-agnostic: presets come from config, no tenant DB hit.
        // Show the FULL catalogue (every preset with a layout dir), not just the
        // two `selectable` ones — the owner wants to see & pick from all designs.
        $this->presets = $this->availablePresets();

        // Default the picker to the standard design when present, else the first
        // selectable, else the first available.
        $this->presetKey = $this->defaultPresetKey();
        $this->syncSlotMapSupport();
    }

    /**
     * Every config preset that has a renderable layout directory on disk. A
     * preset without `resources/idcards/layouts/<layout>/front.svg` can't be
     * previewed or issued, so it is excluded from the catalogue.
     *
     * @return array<string, array<string, mixed>>
     */
    private function availablePresets(): array
    {
        return array_filter(
            $this->templateService->getPresets(),
            static function (array $preset, string $key): bool {
                $layout = is_string($preset['layout'] ?? null) ? $preset['layout'] : $key;

                return is_file(resource_path("idcards/layouts/{$layout}/front.svg"));
            },
            ARRAY_FILTER_USE_BOTH
        );
    }

    private function defaultPresetKey(): string
    {
        if (array_key_exists('vertical-standard', $this->presets)) {
            return 'vertical-standard';
        }

        foreach ($this->presets as $key => $preset) {
            if (($preset['selectable'] ?? false) === true) {
                return (string) $key;
            }
        }

        return (string) (array_key_first($this->presets) ?: 'vertical-standard');
    }

    /**
     * Live-bound preset changes: keep the slot-map affordance in sync and, when
     * switching to a slot-map preset with no map yet, prefill the sensible
     * default so the extra tokens render out of the box (still editable).
     */
    public function updatedPresetKey(): void
    {
        $this->syncSlotMapSupport();

        if ($this->supportsSlotMap && trim($this->fieldsJson) === '') {
            $this->fieldsJson = $this->encodeFields(self::defaultFieldSlotMap($this->presetKey));
            $this->rowFieldChoices = $this->deriveRowFieldChoices(self::defaultFieldSlotMap($this->presetKey));
        }
    }

    /**
     * Livewire 3 generic property-updated hook. Only `rowFieldChoices.N` changes
     * are acted on here: every time the operator picks/clears a row-slot in the
     * picker, rebuild $fieldsJson so it stays the single, always-current value
     * assignDesign() validates and persists (see syncFieldsJsonFromRowChoices()).
     */
    public function updated(string $property): void
    {
        if (str_starts_with($property, 'rowFieldChoices.')) {
            $this->syncFieldsJsonFromRowChoices();
        }
    }

    /**
     * Read the tenant's current default template + branding defaults from the
     * TENANT database. Prefills the reassign form from the current design (or,
     * when none exists yet, from the tenant theme via defaultBrandingFromTenant).
     */
    public function loadIdCardTab(): void
    {
        try {
            $data = $this->tenant->run(function (): array {
                $template = IdCardTemplate::query()
                    ->orderByDesc('is_default')
                    ->orderBy('id')
                    ->first();

                $logoUrl = null;
                if ($template && $template->logo_file_id) {
                    $logo = File::query()->find($template->logo_file_id);
                    $logoUrl = $logo?->url();
                }

                $presidentSigUrl = null;
                $secretarySigUrl = null;
                if ($template && $template->president_signature_file_id) {
                    $presidentSigUrl = File::query()->find($template->president_signature_file_id)?->url();
                }
                if ($template && $template->secretary_signature_file_id) {
                    $secretarySigUrl = File::query()->find($template->secretary_signature_file_id)?->url();
                }

                // This TENANT's own registration fields — the picker's "custom
                // fields" catalog group. Deliberately NOT filtered to is_active:
                // permanent_address/temporary_address are commonly deactivated
                // (is_active=false) once a tenant migrates address capture to the
                // newer structured Address model (App\Livewire\Concerns\
                // WithAddressCapture) — is_active only gates whether a field still
                // renders on the intake FORM, not whether its stored answers are
                // still readable. IssueService::resolveCustomField() reads by code
                // with NO is_active check at all, so a deactivated field's already
                // -collected values (and AddressService::dualWriteLegacy()'s
                // ongoing writes into it) remain perfectly valid ID-card sources —
                // hiding them from the picker would silently make the exact fields
                // this feature exists for (permanent/temporary address) unpickable.
                // Active fields sort first (the common case); inactive ones are
                // still offered, labelled so the operator knows their form status.
                $customFields = RegistrationField::query()
                    ->orderByDesc('is_active')
                    ->orderBy('order_index')
                    ->get(['code', 'label_en', 'label_ne', 'is_active']);

                return [
                    'template' => $template,
                    'logoUrl' => $logoUrl,
                    'presidentSigUrl' => $presidentSigUrl,
                    'secretarySigUrl' => $secretarySigUrl,
                    'issuedCount' => IdCardIssue::query()->count(),
                    // Theme/org defaults — used to prefill the form when there is
                    // no template yet, so the operator starts from sane branding.
                    'defaults' => $this->templateService->defaultBrandingFromTenant(),
                    'customFields' => $customFields,
                ];
            });
        } catch (\Throwable $e) {
            $this->loaded = false;
            $this->loadFailed = true;
            session()->flash('id_card_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        /** @var IdCardTemplate|null $template */
        $template = $data['template'];
        $this->issuedCount = (int) $data['issuedCount'];

        if ($template) {
            $this->hasTemplate = true;
            $this->currentTemplateId = $template->id;
            $this->currentPresetKey = (string) $template->preset_key;
            $this->currentLayoutKey = (string) $template->layout_key;
            $this->currentName = (string) $template->name;
            $this->currentPrimary = $template->primary_color;
            $this->currentSecondary = $template->secondary_color;
            $this->currentAccent = $template->accent_color;
            $this->currentLogoUrl = $data['logoUrl'];
            $this->currentPresidentSignatureUrl = $data['presidentSigUrl'];
            $this->currentSecretarySignatureUrl = $data['secretarySigUrl'];

            $options = is_array($template->options_json) ? $template->options_json : [];
            $fields = $options['fields'] ?? [];
            $this->currentFields = is_array($fields) ? $fields : [];
            $this->currentPresidentName = (string) ($options['president_name'] ?? '');

            // Prefill the reassign form from the current design.
            $this->presetKey = array_key_exists($template->preset_key, $this->presets)
                ? (string) $template->preset_key
                : $this->presetKey;
            $this->name = (string) $template->name;
            $this->primaryColor = (string) ($template->primary_color ?? '');
            $this->secondaryColor = (string) ($template->secondary_color ?? '');
            $this->accentColor = (string) ($template->accent_color ?? '');
            $this->presidentName = $this->currentPresidentName;
        } else {
            $this->hasTemplate = false;
            $this->currentFields = [];
            $this->currentPresidentName = '';
            $this->presidentName = '';
            $defaults = $data['defaults'];
            $this->name = (string) ($defaults['name'] ?? '');
            $this->primaryColor = (string) ($defaults['primary_color'] ?? '');
            $this->secondaryColor = (string) ($defaults['secondary_color'] ?? '');
            $this->accentColor = (string) ($defaults['accent_color'] ?? '');
        }

        // Keep the slot-map affordance in sync with the (possibly prefilled)
        // preset, then seed the JSON editor: current template map first, else the
        // sensible default. Prefilled even for non-slot-map defaults so that when
        // the operator picks the slot-map design in the gallery (a client-side
        // Alpine toggle, no round-trip), the editor already has a usable map.
        // assignDesign() only parses fieldsJson for slot-map presets, so a
        // populated map on a non-slot preset is harmless.
        $this->syncSlotMapSupport();
        $fieldsForPicker = $this->currentFields !== [] ? $this->currentFields : self::defaultFieldSlotMap($this->presetKey);
        $this->fieldsJson = $this->encodeFields($fieldsForPicker);

        // Build the picker's catalog (built-ins + this tenant's own active
        // RegistrationFields) BEFORE deriving choices, since a persisted binding
        // that doesn't match the catalog gets added to it as an "existing" entry.
        $this->rowFieldCatalog = $this->buildRowFieldCatalog($data['customFields']);
        $this->rowFieldChoices = $this->deriveRowFieldChoices($fieldsForPicker);

        $this->loaded = true;
        $this->loadFailed = false;

        // Build every design's inline demo SVG ONCE, in tenant scope (the demo
        // embeds the tenant's real logo/signatures + org name via Settings/File).
        $this->buildPreviews();
    }

    /**
     * Render the inline demo SVG for every available design + the current one,
     * ONCE per load. Runs inside tenant scope so the Renderer's Settings::get()
     * (org name/tagline) and the File lookups resolve against the tenant DB, and
     * so each demo shows this tenant's actual branding. Non-fatal: a preview
     * failure leaves an `error` note on that card and never breaks the tab.
     */
    private function buildPreviews(): void
    {
        try {
            [$gallery, $currentSvg] = $this->tenant->run(function (): array {
                $renderer = app(Renderer::class);
                $builder = app(DemoPayloadBuilder::class);

                // The tenant's real assets, embedded into every demo card.
                $current = IdCardTemplate::query()
                    ->orderByDesc('is_default')
                    ->orderBy('id')
                    ->first();

                $sharedAssets = [
                    'logo_file_id' => $current?->logo_file_id,
                    'president_signature_file_id' => $current?->president_signature_file_id,
                    'secretary_signature_file_id' => $current?->secretary_signature_file_id,
                ];

                $gallery = [];
                foreach ($this->presets as $key => $preset) {
                    $assets = $sharedAssets;

                    // Slot-map presets need a field map so their extra tokens
                    // render — use the current template's map if set, else the
                    // sensible default.
                    if ($this->presetSupportsSlotMap((string) $key)) {
                        // Each slot-map preset's OWN default (v2 vs NCDA) when this
                        // tenant has no persisted map yet, so every gallery card
                        // previews with fields appropriate to its design.
                        $assets['options_json'] = [
                            'fields' => $this->currentFields !== []
                                ? $this->currentFields
                                : self::defaultFieldSlotMap((string) $key),
                        ];
                    }

                    $svg = null;
                    $error = null;

                    try {
                        $demo = $builder->forPreset((string) $key, $preset, [
                            'name' => (string) ($preset['name'] ?? $key),
                        ], $assets);

                        $svg = $renderer->renderPreviewSvg($demo['template'], $demo['issue'], $demo['payload'], 'front');

                        if ($svg === null) {
                            $error = 'No front layout on disk for this design.';
                        } else {
                            // Namespace internal SVG ids so nine inline SVGs on
                            // one page don't cross-reference each other's
                            // gradients/clip-paths (duplicate ids resolve to the
                            // first definition document-wide otherwise).
                            $svg = $this->namespaceSvgIds($svg, 'idc-'.Str::slug((string) $key));
                        }
                    } catch (\Throwable $e) {
                        $error = $e->getMessage();
                    }

                    $gallery[] = [
                        'key' => (string) $key,
                        'name' => (string) ($preset['name'] ?? $key),
                        'layout_key' => (string) ($preset['layout'] ?? $key),
                        'selectable' => (bool) ($preset['selectable'] ?? false),
                        'svg' => $svg,
                        'error' => $error,
                    ];
                }

                // The tenant's CURRENTLY-ASSIGNED design, rendered with its real
                // colours + logo/signatures + slot map for the "Current" panel.
                $currentSvg = null;
                if ($this->hasTemplate && $current) {
                    $preset = $this->presets[$this->currentPresetKey]
                        ?? $this->templateService->getPresets()[$this->currentPresetKey]
                        ?? null;

                    if (is_array($preset)) {
                        try {
                            $demo = $builder->forPreset($this->currentPresetKey, $preset, [
                                'name' => $this->currentName,
                                'primary_color' => $this->currentPrimary,
                                'secondary_color' => $this->currentSecondary,
                                'accent_color' => $this->currentAccent,
                            ], [
                                'logo_file_id' => $current->logo_file_id,
                                'president_signature_file_id' => $current->president_signature_file_id,
                                'secretary_signature_file_id' => $current->secretary_signature_file_id,
                                'options_json' => is_array($current->options_json) ? $current->options_json : null,
                            ]);

                            $svg = $renderer->renderPreviewSvg($demo['template'], $demo['issue'], $demo['payload'], 'front');
                            if ($svg !== null) {
                                $currentSvg = $this->namespaceSvgIds($svg, 'idc-current');
                            }
                        } catch (\Throwable) {
                            $currentSvg = null;
                        }
                    }
                }

                return [$gallery, $currentSvg];
            });

            $this->galleryPreviews = $gallery;
            $this->currentPreviewSvg = $currentSvg;
        } catch (\Throwable $e) {
            // Non-fatal: the tab (assign/seed) still works without previews.
            $this->galleryPreviews = [];
            $this->currentPreviewSvg = null;
        }
    }

    /**
     * Prefix every internal id in a standalone SVG (and its url(#..)/href="#.."
     * references) so multiple inline demo SVGs on one page keep their own
     * gradients, clip-paths and filters instead of all resolving to the first
     * card's definitions.
     */
    private function namespaceSvgIds(string $svg, string $prefix): string
    {
        if (! preg_match_all('/\bid="([^"]+)"/', $svg, $matches)) {
            return $svg;
        }

        $map = [];
        foreach (array_unique($matches[1]) as $id) {
            $new = $prefix.'-'.$id;
            $map['id="'.$id.'"'] = 'id="'.$new.'"';
            $map['url(#'.$id.')'] = 'url(#'.$new.')';
            // Covers both href="#id" and xlink:href="#id" (substring match).
            $map['href="#'.$id.'"'] = 'href="#'.$new.'"';
        }

        return strtr($svg, $map);
    }

    /**
     * Seed the idempotent default template for a tenant that has none.
     * No-op-safe: seedDefaultForTenant() returns null when a template already
     * exists, so a double-click never clobbers a real design.
     */
    public function seedDefault(): void
    {
        try {
            $created = $this->tenant->run(fn () => $this->templateService->seedDefaultForTenant(null));
        } catch (\Throwable $e) {
            session()->flash('id_card_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        $this->loadIdCardTab();

        session()->flash('id_card_status', $created
            ? 'Default ID-card design seeded.'
            : 'This tenant already has an ID-card design.');
    }

    /**
     * Reassign the tenant's ID-card branding by minting a NEW default template
     * version (D2 immutable versioning). Existing issued cards are untouched;
     * only FUTURE members receive the new design (D3).
     */
    public function assignDesign(): void
    {
        $validated = $this->validate([
            'presetKey' => ['required', 'string'],
            'name' => ['required', 'string', 'max:150'],
            'primaryColor' => ['nullable', 'string'],
            'secondaryColor' => ['nullable', 'string'],
            'accentColor' => ['nullable', 'string'],
            'logoUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'presidentSignatureUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'secretarySignatureUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'fieldsJson' => ['nullable', 'string'],
            'presidentName' => ['nullable', 'string', 'max:150'],
        ]);

        if (! array_key_exists($validated['presetKey'], $this->presets)) {
            $this->addError('presetKey', 'Unknown ID-card preset.');

            return;
        }

        foreach (['primaryColor', 'secondaryColor', 'accentColor'] as $field) {
            if ($validated[$field] !== null && $validated[$field] !== '' && ! ColorPalette::isValidHex($validated[$field])) {
                $this->addError($field, 'Must be a valid hex colour (e.g. #12284C).');

                return;
            }
        }

        // Parse the optional slot map — only meaningful for slot-map presets.
        // false = invalid (error already flashed); [] = "no explicit map";
        // non-empty = validated bindings.
        $slotFields = null;
        if ($this->presetSupportsSlotMap($validated['presetKey'])) {
            $slotFields = $this->parseFieldsJson((string) ($validated['fieldsJson'] ?? ''));
            if ($slotFields === false) {
                return;
            }

            // Server-side enforcement of the picker's "up to 6 configurable rows"
            // rule (defence in depth — the picker UI structurally offers only 6
            // slots, but $fieldsJson is a plain textarea an operator can also
            // hand-edit). Row-eligible = carries a label_ne, the same rule
            // IssueService uses to alias entries onto {{field_slot_N}}; the three
            // `text:` branding literals (estd, reg numbers) are NOT rows and don't
            // count against the cap. Name / issue date / end date are never part
            // of this array at all, so there is nothing here that could "remove"
            // them — they always render from Renderer's own fixed tokens.
            $rowCount = count(array_filter(
                $slotFields,
                fn ($f): bool => is_array($f) && is_string($f['label_ne'] ?? null) && trim($f['label_ne']) !== ''
            ));

            if ($rowCount > 6) {
                $this->addError(
                    'fieldsJson',
                    "A card can show at most 6 configurable fields (plus the fixed name, issue date and end date) — this has {$rowCount}."
                );

                return;
            }
        }

        $branding = [
            'name' => $validated['name'],
            'primary_color' => $this->hexOrNull($validated['primaryColor']),
            'secondary_color' => $this->hexOrNull($validated['secondaryColor']),
            'accent_color' => $this->hexOrNull($validated['accentColor']),
        ];

        // Carry the current logo / signatures / slot-map forward unless the
        // operator overrides them, so a colour-only reassignment never silently
        // drops branding on the new immutable version.
        $carry = $this->currentTemplateId ? $this->currentDefaultAssets() : [
            'logo_file_id' => null,
            'president_signature_file_id' => null,
            'secretary_signature_file_id' => null,
            'options_json' => null,
        ];

        if ($carry['logo_file_id'] !== null) {
            $branding['logo_file_id'] = $carry['logo_file_id'];
        }

        // Resolve the final options_json: start from the carried-forward options
        // (preserves any non-fields keys), then apply the textarea's map. A blank
        // textarea on a slot-map preset drops the map explicitly.
        $options = is_array($carry['options_json']) ? $carry['options_json'] : [];
        if ($slotFields !== null) {
            if ($slotFields === []) {
                unset($options['fields']);
            } else {
                $options['fields'] = $slotFields;
            }
        }

        // President/approver name — same options_json bag, always applied
        // (not preset-gated) so it round-trips exactly like the signature
        // uploads. A blank field clears the name; Renderer's
        // Settings::get('org.president_name') fallback remains untouched.
        $presidentName = trim((string) ($validated['presidentName'] ?? ''));
        if ($presidentName === '') {
            unset($options['president_name']);
        } else {
            $options['president_name'] = $presidentName;
        }

        if ($options !== []) {
            $branding['options'] = $options;
        }

        $logoUpload = $this->logoUpload;
        $presidentUpload = $this->presidentSignatureUpload;
        $secretaryUpload = $this->secretarySignatureUpload;

        try {
            $this->tenant->run(function () use ($validated, $branding, $carry, $logoUpload, $presidentUpload, $secretaryUpload): void {
                // Immutable: mints a NEW row + flips is_default. Actor is null —
                // a superadmin has no tenant AdminUser (as with theme writes).
                $template = $this->templateService->assignDesignForTenant(
                    $validated['presetKey'],
                    $branding,
                    null,
                );

                // Freshly-uploaded assets are stored against the NEW version only
                // (the row has no issues yet, so attaching them is still immutable
                // w.r.t. already-issued cards).
                if ($logoUpload) {
                    $file = $this->templateService->storeLogoAsset($template, $logoUpload);
                    if ($file) {
                        $template->forceFill(['logo_file_id' => $file->id])->save();
                    }
                }

                // President / secretary signatures: fresh upload wins, else carry
                // the current version's signature file id forward.
                $presidentId = $carry['president_signature_file_id'];
                if ($presidentUpload) {
                    $file = $this->templateService->storeSignatureAsset($template, $presidentUpload, 'president');
                    if ($file) {
                        $presidentId = $file->id;
                    }
                }

                $secretaryId = $carry['secretary_signature_file_id'];
                if ($secretaryUpload) {
                    $file = $this->templateService->storeSignatureAsset($template, $secretaryUpload, 'secretary');
                    if ($file) {
                        $secretaryId = $file->id;
                    }
                }

                if ($presidentId !== null || $secretaryId !== null) {
                    $template->forceFill([
                        'president_signature_file_id' => $presidentId,
                        'secretary_signature_file_id' => $secretaryId,
                    ])->save();
                }
            });
        } catch (\Throwable $e) {
            session()->flash('id_card_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        $this->logoUpload = null;
        $this->presidentSignatureUpload = null;
        $this->secretarySignatureUpload = null;
        $this->loadIdCardTab();

        session()->flash('id_card_status', 'ID-card design updated. New members will receive this design; existing cards are unchanged.');
    }

    /**
     * Read the current default template's carry-forward assets (logo, signatures,
     * options_json) inside tenant scope so a reassignment can preserve them on
     * the new immutable version.
     *
     * @return array{logo_file_id: int|null, president_signature_file_id: int|null, secretary_signature_file_id: int|null, options_json: array<string, mixed>|null}
     */
    private function currentDefaultAssets(): array
    {
        return $this->tenant->run(function (): array {
            $template = IdCardTemplate::query()
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first();

            return [
                'logo_file_id' => $template?->logo_file_id,
                'president_signature_file_id' => $template?->president_signature_file_id,
                'secretary_signature_file_id' => $template?->secretary_signature_file_id,
                'options_json' => is_array($template?->options_json) ? $template->options_json : null,
            ];
        });
    }

    /**
     * Presets that drive a per-tenant custom-field slot map (options_json.fields).
     * `institutional-portrait-v2` carries the पद / citizenship / dual-address /
     * join-date / contact tokens; `ncda-portrait` reuses the SAME six-row field-slot
     * mechanic (plus a firm row) for the bespoke NCDA card. Both surface the field
     * picker and prefill from their own defaultFieldSlotMap() when a tenant has none.
     */
    private function presetSupportsSlotMap(string $presetKey): bool
    {
        return in_array($presetKey, ['institutional-portrait-v2', 'ncda-portrait'], true);
    }

    private function syncSlotMapSupport(): void
    {
        $this->supportsSlotMap = $this->presetSupportsSlotMap($this->presetKey);
    }

    /**
     * The default slot map for a slot-map preset, keyed by preset. Prefilled into
     * the field picker when a tenant has no persisted map yet, so the extra tokens
     * render out of the box (still fully editable). Bindings are cross-tenant
     * generic; `custom:<code>` reads a registration field; `column:<path>` a member
     * column/relation; `|bs` renders a date in Bikram Sambat Devanagari numerals;
     * `text:<literal>` prints a verbatim constant (no label_ne ⇒ not a row).
     *
     * `institutional-portrait-v2` returns the Rolpali baseline; `ncda-portrait`
     * returns the NCDA six-row map (+ firm_name/firm_address, which carry NO label_ne
     * so they feed the dedicated firm row rather than one of the six field slots).
     *
     * @return array<int, array<string, string>>
     */
    public static function defaultFieldSlotMap(?string $presetKey = null): array
    {
        if ($presetKey === 'ncda-portrait') {
            return self::ncdaDefaultFieldSlotMap();
        }

        return [
            ['token' => 'position', 'source' => 'custom:position', 'label_ne' => 'पद'],
            ['token' => 'permanent_address', 'source' => 'custom:permanent_address', 'label_ne' => 'स्था.ठेगाना'],
            ['token' => 'temporary_address', 'source' => 'custom:temporary_address', 'label_ne' => 'अ.ठेगाना'],
            ['token' => 'citizenship_no', 'source' => 'custom:citizenship_number', 'label_ne' => 'ना.प्र.नं'],
            ['token' => 'joined_bs', 'source' => 'column:member.created_at|bs', 'label_ne' => 'सदस्यता मिति'],
            ['token' => 'contact_no', 'source' => 'column:phone', 'label_ne' => 'सम्पर्क नं'],
            ['token' => 'estd', 'source' => 'text:२०७५'],
            ['token' => 'reg_no_primary', 'source' => 'text:३२१/०७४/०७५'],
            ['token' => 'reg_no_secondary', 'source' => 'text:५८०९२'],
        ];
    }

    /**
     * Default field-slot map for the `ncda-portrait` card. The six labelled entries
     * alias positionally onto {{field_slot_1..6}} (label-left / value-right) — matching
     * the physical NCDA परिचय पत्र rows. The firm_name / firm_address entries carry NO
     * label_ne, so IssueService writes them to the payload as plain {{firm_name}} /
     * {{firm_address}} tokens (feeding the front's dedicated firm row) WITHOUT consuming
     * a numbered slot; likewise `estd` is a branding literal.
     *
     * Source codes are BEST-GUESS conveniences: NCDA's real registration-field codes are
     * discovered by the superadmin picker at assign time (it lists this tenant's own
     * fields), so an operator rebinds any slot whose custom:<code> here doesn't match.
     * `column:member_code` and `column:phone` always resolve; the citizenship / drug-reg
     * / blood-group / business-type / firm rows assume custom fields of those codes.
     *
     * @return array<int, array<string, string>>
     */
    public static function ncdaDefaultFieldSlotMap(): array
    {
        return [
            // Labels transcribed exactly off the physical NCDA card: the "…नं."
            // rows carry a trailing full-stop; रक्त समूह / कारोबार किसिम do not.
            ['token' => 'citizenship_no', 'source' => 'custom:citizenship_number', 'label_ne' => 'नागरिकता नं.'],
            ['token' => 'drug_reg_no', 'source' => 'custom:drug_registration_no', 'label_ne' => 'औ.व्य.वि. द.नं.'],
            ['token' => 'assoc_membership_no', 'source' => 'column:member_code', 'label_ne' => 'ने.औ.व्य.संघ स. नं.'],
            ['token' => 'contact_no', 'source' => 'column:phone', 'label_ne' => 'सम्पर्क नं.'],
            ['token' => 'blood_group', 'source' => 'custom:blood_group', 'label_ne' => 'रक्त समूह'],
            ['token' => 'business_type', 'source' => 'custom:business_type', 'label_ne' => 'कारोबार किसिम'],
            ['token' => 'firm_name', 'source' => 'custom:firm_name'],
            ['token' => 'firm_address', 'source' => 'custom:firm_address'],
            ['token' => 'estd', 'source' => 'text:२०७६'],
        ];
    }

    /**
     * Built-in "column:" sources the picker always offers, independent of the
     * tenant's own registration fields — a small, curated set of common member
     * attributes. A tenant's own RegistrationField-backed custom fields (see
     * buildRowFieldCatalog()) are appended after these, dynamically per tenant.
     *
     * @return array<int, array{token: string, source: string, label_ne: string, label_en: string}>
     */
    private static function builtinRowFields(): array
    {
        return [
            ['token' => 'contact_no', 'source' => 'column:phone', 'label_ne' => 'सम्पर्क नं', 'label_en' => 'Phone'],
            ['token' => 'email', 'source' => 'column:email', 'label_ne' => 'इमेल', 'label_en' => 'Email'],
            ['token' => 'address', 'source' => 'column:address', 'label_ne' => 'ठेगाना', 'label_en' => 'Address (composed)'],
            ['token' => 'province', 'source' => 'column:province', 'label_ne' => 'प्रदेश', 'label_en' => 'Province'],
            ['token' => 'district', 'source' => 'column:district', 'label_ne' => 'जिल्ला', 'label_en' => 'District'],
            ['token' => 'local_level', 'source' => 'column:local_level', 'label_ne' => 'स्थानीय तह', 'label_en' => 'Local level'],
            ['token' => 'joined_bs', 'source' => 'column:member.created_at|bs', 'label_ne' => 'सदस्यता मिति', 'label_en' => 'Membership date (BS)'],
        ];
    }

    /**
     * Build the picker's field catalogue: the built-ins above, plus one entry
     * per this TENANT's own registration_fields row (queried by loadIdCardTab()
     * inside tenant scope, ALL rows regardless of is_active — see that query's
     * docblock for why) — includes permanent_address/temporary_address whenever
     * this tenant has ever collected them, even if the field is now deactivated
     * on the intake form in favour of the newer structured Address model.
     * Keyed by `source`, the exact string persisted into
     * options_json['fields'][]['source'].
     *
     * @param  \Illuminate\Support\Collection<int, RegistrationField>  $customFields
     * @return array<string, array{token: string, source: string, label_ne: string, label_en: string, group: string}>
     */
    private function buildRowFieldCatalog(Collection $customFields): array
    {
        $catalog = [];

        foreach (self::builtinRowFields() as $entry) {
            $catalog[$entry['source']] = $entry + ['group' => 'standard'];
        }

        foreach ($customFields as $field) {
            $source = 'custom:'.$field->code;
            $labelNe = trim((string) $field->label_ne) !== '' ? (string) $field->label_ne : (string) ($field->label_en ?: $field->code);
            $labelEn = (string) ($field->label_en ?: $field->code);

            // Flag a deactivated field in its English label so the operator
            // understands it no longer appears on the intake form — its stored
            // answers (and AddressService's ongoing dual-write, for the two
            // address fields) remain perfectly valid to bind here regardless.
            if (! $field->is_active) {
                $labelEn .= ' (not on intake form)';
            }

            $catalog[$source] = [
                'token' => $field->code,
                'source' => $source,
                'label_ne' => $labelNe,
                'label_en' => $labelEn,
                'group' => 'custom',
            ];
        }

        return $catalog;
    }

    /**
     * Reverse-derive the picker's 6 row-slot selections from a persisted
     * `fields` array (currentFields, or the sensible default for a tenant with
     * none yet). An entry counts as a "row" IFF it carries a non-blank
     * `label_ne` — the same rule App\Services\IdCards\IssueService uses to
     * alias entries onto {{field_slot_N}}; the three `text:` branding literals
     * (estd, reg numbers) have no label_ne and are correctly skipped here too.
     *
     * Any already-bound source that $this->rowFieldCatalog doesn't cover (an
     * exotic hand-edited binding, or a custom field since deactivated) is added
     * to the catalogue as an "existing" entry so the picker shows and preserves
     * it rather than silently discarding it on the next save.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<string, string>
     */
    private function deriveRowFieldChoices(array $fields): array
    {
        $choices = ['1' => '', '2' => '', '3' => '', '4' => '', '5' => '', '6' => ''];
        $slot = 0;

        foreach ($fields as $field) {
            if (! is_array($field)) {
                continue;
            }

            $label = $field['label_ne'] ?? null;
            if (! is_string($label) || trim($label) === '') {
                continue; // a branding literal (estd, reg numbers) — not a row.
            }

            $slot++;
            if ($slot > 6) {
                break;
            }

            $source = $field['source'] ?? null;
            if (! is_string($source) || $source === '') {
                continue;
            }

            if (! isset($this->rowFieldCatalog[$source])) {
                $token = $field['token'] ?? null;
                $this->rowFieldCatalog[$source] = [
                    'token' => is_string($token) && $token !== '' ? $token : $source,
                    'source' => $source,
                    'label_ne' => $label,
                    'label_en' => is_string($token) && $token !== '' ? $token : $source,
                    'group' => 'existing',
                ];
            }

            $choices[(string) $slot] = $source;
        }

        return $choices;
    }

    /**
     * Rebuild $fieldsJson from the picker's current selections, preserving any
     * OTHER entries already in it (branding literals — estd, registration
     * numbers — or anything the advanced textarea holds that isn't one of the
     * picker's row slots). Called by updated() whenever a rowFieldChoices.N
     * control changes, so $fieldsJson — the single value assignDesign()
     * actually validates and persists — is always the live merge of "picker
     * rows" + "advanced extras". This is why assignDesign() itself needed NO
     * changes: the picker is a friendlier front end to the same textarea value.
     */
    private function syncFieldsJsonFromRowChoices(): void
    {
        $decoded = json_decode($this->fieldsJson, true);
        $existing = is_array($decoded) ? $decoded : [];

        $otherEntries = array_values(array_filter($existing, function ($entry): bool {
            return ! (is_array($entry) && is_string($entry['label_ne'] ?? null) && trim($entry['label_ne']) !== '');
        }));

        $rowEntries = [];
        foreach (range(1, 6) as $slot) {
            $source = $this->rowFieldChoices[(string) $slot] ?? '';
            if ($source === '' || ! isset($this->rowFieldCatalog[$source])) {
                continue;
            }

            $entry = $this->rowFieldCatalog[$source];
            $rowEntries[] = [
                'token' => $entry['token'],
                'source' => $entry['source'],
                'label_ne' => $entry['label_ne'],
            ];
        }

        $this->fieldsJson = $this->encodeFields([...$rowEntries, ...$otherEntries]);
    }

    /**
     * Pretty-print a slot map as JSON for the textarea, keeping Devanagari and
     * slashes readable (so labels and `३२१/०७४/०७५` show verbatim).
     *
     * @param  array<int, array<string, mixed>>  $fields
     */
    private function encodeFields(array $fields): string
    {
        return (string) json_encode(
            $fields,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    /**
     * Decode + shallow-validate the slot-map JSON. Returns the fields array on
     * success, [] when blank ("no explicit map"), or false when invalid (an
     * error is flashed onto the fieldsJson field).
     *
     * @return array<int, array<string, mixed>>|false
     */
    private function parseFieldsJson(string $json): array|false
    {
        $json = trim($json);
        if ($json === '') {
            return [];
        }

        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            $this->addError('fieldsJson', 'Field slot map must be a valid JSON array.');

            return false;
        }

        $clean = [];
        foreach ($decoded as $entry) {
            if (! is_array($entry)
                || ! isset($entry['token'], $entry['source'])
                || ! is_string($entry['token']) || ! is_string($entry['source'])
                || trim($entry['token']) === '' || trim($entry['source']) === '') {
                $this->addError('fieldsJson', 'Each slot-map entry needs a non-empty "token" and "source".');

                return false;
            }

            $clean[] = $entry;
        }

        return $clean;
    }

    private function hexOrNull(?string $value): ?string
    {
        return ($value === null || $value === '') ? null : $value;
    }

    /**
     * Preset keys that drive a slot map — used by the gallery's Alpine toggle to
     * show/hide the advanced field-map editor without a server round-trip.
     *
     * @return array<int, string>
     */
    public function slotMapPresetKeys(): array
    {
        return array_values(array_filter(
            array_keys($this->presets),
            fn (string $key): bool => $this->presetSupportsSlotMap($key)
        ));
    }

    public function render(): View
    {
        return view('livewire.superadmin.tenants.tenant-id-card', [
            // ONE shared font-face <style> for all inline demo SVGs on the page
            // (renderPreviewSvg strips the heavy per-SVG font block). Only needed
            // once the gallery is rendered.
            'fontFaceStyle' => $this->loaded ? app(DemoPayloadBuilder::class)->fontFaceStyle() : '',
        ]);
    }
}
