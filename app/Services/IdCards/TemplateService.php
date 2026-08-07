<?php

namespace App\Services\IdCards;

use App\Models\AdminUser;
use App\Models\File;
use App\Models\IdCardTemplate;
use App\Support\Settings\Settings;
use App\Support\Theme\ColorPalette;
use App\Support\Theme\Theme;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TemplateService
{
    public function __construct(private readonly string $disk = 'private') {}

    /**
     * @return Collection<int, IdCardTemplate>
     */
    public function list(): Collection
    {
        return IdCardTemplate::query()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    public function find(int $id): IdCardTemplate
    {
        return IdCardTemplate::query()->findOrFail($id);
    }

    public function getPresets(): array
    {
        return config('id-cards.presets', []);
    }

    /**
     * Presets offered in the tenant-admin designer picker.
     *
     * The platform standardised on a single ID-card design, so only presets
     * flagged `selectable => true` in config/id-cards.php are surfaced. Legacy
     * presets remain in getPresets() for rendering already-issued cards.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getSelectablePresets(): array
    {
        return array_filter(
            $this->getPresets(),
            static fn (array $preset): bool => (bool) ($preset['selectable'] ?? false)
        );
    }

    /**
     * @param  array{name: string, primary_color?: string|null, secondary_color?: string|null, accent_color?: string|null}  $customization
     */
    public function createFromPreset(string $presetKey, array $customization, AdminUser $actor): IdCardTemplate
    {
        $presets = $this->getPresets();
        $preset = $presets[$presetKey] ?? null;

        if (! $preset) {
            throw new \InvalidArgumentException("Unknown preset key: {$presetKey}");
        }

        return DB::transaction(function () use ($presetKey, $preset, $customization, $actor): IdCardTemplate {
            $template = IdCardTemplate::query()->create([
                'name' => $customization['name'],
                'slug' => Str::slug($customization['name']).'-'.Str::random(4),
                'preset_key' => $presetKey,
                'is_default' => false,
                'has_back' => $preset['has_back'] ?? false,
                'primary_color' => $customization['primary_color'] ?? $preset['colors']['primary'] ?? null,
                'secondary_color' => $customization['secondary_color'] ?? $preset['colors']['secondary'] ?? null,
                'accent_color' => $customization['accent_color'] ?? $preset['colors']['accent'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            return $template;
        });
    }

    /**
     * Apply a design/branding change by CREATING A NEW immutable template
     * version and flipping it to default — never mutating an existing row.
     *
     * D2 (immutable versions): `IdCardIssue.template_id` links each already
     * issued card to the exact template row it was rendered from. Because the
     * Renderer reads live template attributes (colours/logo/options) on every
     * re-render, mutating an in-use template retro-changes old cards. Minting a
     * fresh row instead guarantees "old stays old": existing issues keep their
     * template_id → the untouched old row → their original look, while new
     * memberships pick this new default (IssueService::autoIssueForMembership
     * orders by is_default desc, id asc).
     *
     * @param  array{
     *     name?: string,
     *     primary_color?: string|null,
     *     secondary_color?: string|null,
     *     accent_color?: string|null,
     *     logo_file_id?: int|null,
     *     options?: array<string, mixed>|null
     * }  $branding
     */
    public function assignDesignForTenant(string $presetKey, array $branding, ?AdminUser $actor): IdCardTemplate
    {
        return $this->createVersion($presetKey, $branding, $actor);
    }

    /**
     * Create a new immutable template version from a preset with the given
     * branding and make it the tenant default. Alias-target of
     * assignDesignForTenant(); kept as an explicit name for callers that think
     * in terms of "cut a new version".
     *
     * @param  array{
     *     name?: string,
     *     primary_color?: string|null,
     *     secondary_color?: string|null,
     *     accent_color?: string|null,
     *     logo_file_id?: int|null,
     *     options?: array<string, mixed>|null
     * }  $branding
     */
    public function createVersion(string $presetKey, array $branding, ?AdminUser $actor): IdCardTemplate
    {
        $presets = $this->getPresets();
        $preset = $presets[$presetKey] ?? null;

        if (! $preset) {
            throw new \InvalidArgumentException("Unknown preset key: {$presetKey}");
        }

        return DB::transaction(function () use ($presetKey, $preset, $branding, $actor): IdCardTemplate {
            $name = $branding['name'] ?? ($preset['name'] ?? 'ID Card');

            $template = IdCardTemplate::query()->create([
                'name' => $name,
                'slug' => Str::slug($name).'-'.Str::random(6),
                'preset_key' => $presetKey,
                'source' => 'svg',
                'layout_key' => $preset['layout'] ?? $presetKey,
                'is_default' => false,
                'width' => $preset['width'] ?? 638,
                'height' => $preset['height'] ?? 1012,
                'has_back' => $preset['has_back'] ?? false,
                'logo_file_id' => $branding['logo_file_id'] ?? null,
                'primary_color' => $branding['primary_color'] ?? $preset['colors']['primary'] ?? null,
                'secondary_color' => $branding['secondary_color'] ?? $preset['colors']['secondary'] ?? null,
                'accent_color' => $branding['accent_color'] ?? $preset['colors']['accent'] ?? null,
                'options_json' => $branding['options'] ?? null,
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ]);

            // Flip default to the freshly minted row (demotes the previous one).
            $this->setDefault($template);

            return $template->refresh();
        });
    }

    /**
     * Idempotently ensure the CURRENT tenant has exactly one default
     * `vertical-standard` template. No-op (returns null) when any template
     * already exists — so a tenant's real/customised designs are never touched.
     *
     * Branding is auto-filled from the tenant theme (primary/secondary/accent)
     * and org settings (name). Reused by the backfill migration and by
     * new-tenant provisioning; must run inside tenant context (Theme/Settings
     * read the tenant DB).
     */
    public function seedDefaultForTenant(?AdminUser $actor = null): ?IdCardTemplate
    {
        if (IdCardTemplate::query()->exists()) {
            return null;
        }

        return $this->createVersion('vertical-standard', $this->defaultBrandingFromTenant(), $actor);
    }

    /**
     * Build default ID-card branding from the current tenant's theme colours
     * and org settings. Colours fall back to the preset defaults (null here)
     * when the theme value is not a valid hex.
     *
     * @return array{name: string, primary_color: string|null, secondary_color: string|null, accent_color: string|null}
     */
    public function defaultBrandingFromTenant(): array
    {
        $colors = Theme::colors();

        return [
            'name' => (string) (Settings::get('org.name_en') ?: 'Vertical Standard'),
            'primary_color' => $this->hexOrNull($colors['primary'] ?? null),
            'secondary_color' => $this->hexOrNull($colors['secondary'] ?? null),
            'accent_color' => $this->hexOrNull($colors['accent'] ?? null),
        ];
    }

    private function hexOrNull(mixed $value): ?string
    {
        return ColorPalette::isValidHex($value) ? (string) $value : null;
    }

    /**
     * @deprecated for design/branding ASSIGNMENT — mutates the row in place,
     * which retro-changes every already-issued card on re-render (the D2
     * versioning hazard, since the Renderer reads live template attributes).
     * Use assignDesignForTenant()/createVersion() to apply a design change.
     * Retained only for non-versioned metadata tweaks (e.g. renaming a draft).
     *
     * @param  array{name?: string, primary_color?: string|null, secondary_color?: string|null, accent_color?: string|null, has_back?: bool}  $customization
     */
    public function updateCustomization(IdCardTemplate $template, array $customization, AdminUser $actor): IdCardTemplate
    {
        return DB::transaction(function () use ($template, $customization, $actor): IdCardTemplate {
            $attributes = array_filter([
                'name' => $customization['name'] ?? null,
                'primary_color' => $customization['primary_color'] ?? null,
                'secondary_color' => $customization['secondary_color'] ?? null,
                'accent_color' => $customization['accent_color'] ?? null,
                'updated_by' => $actor->id,
            ], fn ($v) => $v !== null);

            if (isset($customization['has_back'])) {
                $attributes['has_back'] = (bool) $customization['has_back'];
            }

            $template->fill($attributes);
            $template->save();

            if ($template->is_default) {
                IdCardTemplate::query()
                    ->where('id', '!=', $template->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            return $template->refresh();
        });
    }

    public function setDefault(IdCardTemplate $template): void
    {
        DB::transaction(function () use ($template): void {
            IdCardTemplate::query()->where('is_default', true)->update(['is_default' => false]);
            $template->forceFill(['is_default' => true])->save();
        });
    }

    public function storeLogoAsset(IdCardTemplate $template, UploadedFile $file): ?File
    {
        return $this->storeImageAsset($template, $file, 'logo', 'id_card_template_logo');
    }

    public function storeSignatureAsset(IdCardTemplate $template, UploadedFile $file, string $role): ?File
    {
        // $role is 'president' or 'secretary'
        return $this->storeImageAsset($template, $file, $role.'_signature', 'id_card_template_signature');
    }

    private function storeImageAsset(IdCardTemplate $template, UploadedFile $file, string $subdir, string $collection): ?File
    {
        $disk = Storage::disk($this->disk);

        $directory = sprintf('id-cards/templates/%d/%s', $template->id, $subdir);
        $disk->makeDirectory($directory);

        $extension = $file->getClientOriginalExtension() ?: $file->extension();
        $filename = uniqid($subdir.'_', true).'.'.$extension;

        $path = $disk->putFileAs($directory, $file, $filename);

        if (! $path) {
            return null;
        }

        return File::query()->create([
            'disk' => $this->disk,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'scope' => 'private',
            'collection' => $collection,
        ]);
    }

    public function deleteExistingFile(?int $fileId): void
    {
        if (! $fileId) {
            return;
        }

        $file = File::query()->find($fileId);

        if (! $file) {
            return;
        }

        Storage::disk($file->disk)->delete($file->path);
        $file->delete();
    }

    public function deleteTemplate(IdCardTemplate $template): void
    {
        $this->deleteExistingFile($template->logo_file_id);
        $this->deleteExistingFile($template->president_signature_file_id);
        $this->deleteExistingFile($template->secretary_signature_file_id);
        $template->delete();
    }
}
