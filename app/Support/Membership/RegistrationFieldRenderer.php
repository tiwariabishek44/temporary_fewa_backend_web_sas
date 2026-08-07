<?php

namespace App\Support\Membership;

use App\Models\District;
use App\Models\File;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Models\RegistrationField;
use Illuminate\Support\Facades\URL;

/**
 * Display layer for a member's submitted registration-field answers, mirroring
 * the form-builder's App\Support\Forms\AnswerRenderer but for the membership
 * registration domain (registration_fields + membership_request_field_values).
 *
 * A MembershipRequestFieldValue stores everything in a single text column,
 * exactly as MembershipApplicationService persists it:
 *   - scalars (text/number/email/phone/date): the raw string
 *   - select/radio: a single option `value` string  (resolved → its label)
 *   - checkbox: a JSON-encoded array of option `value` strings (each resolved, joined)
 *   - location: a JSON-encoded {province_id, district_id?, local_level_id?}
 *               (ids → localized place names, deepest → shallowest)
 *
 * RegistrationField::$options is cast to array; for select/radio/checkbox it is
 * a list of {value, label_en, label_ne}. Localized resolution honors the
 * current locale and falls back to English (then to the raw value).
 *
 * Shared so the member dashboard/profile and any future surface render answers
 * identically — never a raw code or JSON blob.
 */
class RegistrationFieldRenderer
{
    public const EMPTY = '—';

    /** @var array<string, ?string> "model:id:locale" → localized name cache (N+1 guard) */
    private array $locationCache = [];

    /** @var array<int, ?File> in-request file cache to avoid N+1 across a list */
    private array $fileCache = [];

    /**
     * Render a stored field value (the raw `value` column string) to a single,
     * human-readable display string for the given field. Bilingual; falls back
     * to English then to the raw value.
     */
    public function toText(RegistrationField $field, mixed $value, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        if ($this->isBlank($value)) {
            return self::EMPTY;
        }

        return match ($field->field_type) {
            RegistrationField::TYPE_SELECT,
            RegistrationField::TYPE_RADIO => $this->optionLabel($field, (string) $value, $locale),
            RegistrationField::TYPE_CHECKBOX => $this->checkboxText($field, $value, $locale),
            RegistrationField::TYPE_LOCATION => $this->locationText($value, $locale),
            RegistrationField::TYPE_FILE => $this->fileNames($value),
            default => $this->scalarText($value),
        };
    }

    /**
     * For HTML rendering only: the signed links + preview metadata for a `file`
     * field answer, used by the admin RequestDetail and the you-page
     * SubmissionSummary to render a file as an inline preview / download. Returns
     * [] for non-file fields or blank values.
     *
     * Mirrors App\Support\Forms\AnswerRenderer::fileLinks so file answers render
     * identically across the form-builder and the membership-registration
     * domains. Each entry:
     *   - name:         the original filename
     *   - kind:         image | pdf | other (how the surface should render it)
     *   - preview_url:  signed `files.private` URL with preview=1 → served inline
     *   - download_url: signed `files.private` URL → forces a download
     *
     * @return array<int, array{name: string, kind: string, preview_url: string, download_url: string}>
     */
    public function fileLinks(RegistrationField $field, mixed $value): array
    {
        if ($field->field_type !== RegistrationField::TYPE_FILE || $this->isBlank($value)) {
            return [];
        }

        $links = [];
        foreach ($this->fileIds($value) as $id) {
            $file = $this->file($id);
            if ($file === null) {
                continue;
            }

            $links[] = [
                'name' => $file->original_name ?: ('file-'.$file->id),
                'kind' => $this->fileKind($file),
                // Inline preview: the SAME signed route, flagged preview=1 so the
                // PrivateFileDownloadController serves Content-Disposition: inline.
                // The preview param is signed into the URL and does NOT relax the
                // file's authorization (collection-based dispatch still applies).
                'preview_url' => $this->signedFileUrl($file->path, ['preview' => 1]),
                // Download: existing signed route (no preview flag) → the
                // controller serves Content-Disposition: attachment. Time-boxed.
                'download_url' => $this->signedFileUrl($file->path),
            ];
        }

        return $links;
    }

    private function scalarText(mixed $value): string
    {
        if (is_array($value)) {
            return implode(', ', array_map(static fn ($v): string => (string) $v, $value));
        }

        return trim((string) $value);
    }

    /**
     * Resolve a single select/radio option `value` to its localized label.
     * Unknown/removed option → the raw stored value (so nothing is lost).
     */
    private function optionLabel(RegistrationField $field, string $optionValue, string $locale): string
    {
        foreach ($field->options ?? [] as $option) {
            if (! is_array($option)) {
                continue;
            }

            if ((string) ($option['value'] ?? null) === $optionValue) {
                $en = $option['label_en'] ?? null;
                $ne = $option['label_ne'] ?? null;

                return (string) (($locale === 'ne' ? $ne : null) ?: $en ?: $optionValue);
            }
        }

        return $optionValue;
    }

    /**
     * Checkbox values are stored JSON-encoded; resolve each to its label and
     * join. Tolerates a non-JSON scalar (legacy single value).
     */
    private function checkboxText(RegistrationField $field, mixed $value, string $locale): string
    {
        $values = $this->decodeList($value);

        $labels = array_map(
            fn ($v): string => $this->optionLabel($field, (string) $v, $locale),
            $values,
        );

        $labels = array_filter($labels, static fn (string $l): bool => $l !== '');

        return $labels === [] ? self::EMPTY : implode(', ', $labels);
    }

    /**
     * Location values are stored JSON-encoded as {province_id, district_id?,
     * local_level_id?}. Resolve to localized place names, deepest → shallowest
     * (e.g. "Kathmandu Metropolitan, Kathmandu, Bagmati").
     */
    private function locationText(mixed $value, string $locale): string
    {
        $decoded = is_array($value) ? $value : json_decode((string) $value, true);

        if (! is_array($decoded)) {
            return self::EMPTY;
        }

        $parts = [
            $this->localizedName(LocalLevel::class, $decoded['local_level_id'] ?? null, $locale),
            $this->localizedName(District::class, $decoded['district_id'] ?? null, $locale),
            $this->localizedName(Province::class, $decoded['province_id'] ?? null, $locale),
        ];

        $parts = array_values(array_filter($parts, static fn (?string $p): bool => $p !== null && $p !== ''));

        return $parts === [] ? self::EMPTY : implode(', ', $parts);
    }

    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     */
    private function localizedName(string $model, mixed $id, string $locale): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }

        $cacheKey = $model.':'.$id.':'.$locale;
        if (array_key_exists($cacheKey, $this->locationCache)) {
            return $this->locationCache[$cacheKey];
        }

        /** @var \Illuminate\Database\Eloquent\Model|null $row */
        $row = $model::query()->find($id);
        if ($row === null) {
            return $this->locationCache[$cacheKey] = null;
        }

        return $this->locationCache[$cacheKey] = (string) (($locale === 'ne' ? $row->name_ne : null) ?: $row->name_en);
    }

    /**
     * Decode a stored value into a flat list of scalar values. Handles a
     * JSON-encoded array (checkbox), an already-decoded array, or a single
     * scalar.
     *
     * @return array<int, mixed>
     */
    private function decodeList(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }

        $decoded = json_decode((string) $value, true);
        if (is_array($decoded)) {
            return array_values($decoded);
        }

        return [$value];
    }

    /**
     * Resolve a file answer (a files.id, or a JSON-encoded / array of ids) to a
     * flat, comma-joined list of original filenames for display/export. Unknown
     * ids fall back to "file-<id>" so nothing is silently lost.
     */
    private function fileNames(mixed $value): string
    {
        $names = [];
        foreach ($this->fileIds($value) as $id) {
            $file = $this->file($id);
            $names[] = $file?->original_name ?: ('file-'.$id);
        }

        return $names === [] ? self::EMPTY : implode(', ', $names);
    }

    /**
     * Normalize a stored file answer into a flat list of positive int ids.
     * Accepts a scalar id, an already-decoded array, or a JSON-encoded array
     * (multiple). Mirrors AnswerRenderer::fileIds.
     *
     * @return array<int, int>
     */
    private function fileIds(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $raw = is_array($decoded) ? $decoded : [$value];
        } else {
            $raw = is_array($value) ? $value : [$value];
        }

        return array_values(array_filter(
            array_map(static fn ($v): int => (int) $v, $raw),
            static fn (int $id): bool => $id > 0,
        ));
    }

    private function file(int $id): ?File
    {
        return $this->fileCache[$id] ??= File::query()->find($id);
    }

    /**
     * Classify a file as image | pdf | other for the preview surface. Prefer the
     * stored mime type; fall back to the extension. SVG is forced to `other`
     * (never inline-previewed) since it can embed script (stored-XSS guard) —
     * identical to AnswerRenderer::fileKind.
     */
    private function fileKind(File $file): string
    {
        $mime = strtolower((string) $file->mime_type);
        $extension = strtolower(pathinfo((string) $file->path, PATHINFO_EXTENSION));

        if ($mime === 'image/svg+xml' || $mime === 'image/svg' || $extension === 'svg') {
            return 'other';
        }

        if (str_starts_with($mime, 'image/')) {
            return 'image';
        }
        if ($mime === 'application/pdf') {
            return 'pdf';
        }

        if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'avif'], true)) {
            return 'image';
        }
        if ($extension === 'pdf') {
            return 'pdf';
        }

        return 'other';
    }

    /**
     * Build a time-boxed signed `files.private` URL for a stored path.
     *
     * @param  array<string, scalar>  $extra  extra query params signed into the URL
     */
    private function signedFileUrl(string $path, array $extra = []): string
    {
        return URL::temporarySignedRoute(
            'files.private',
            now()->addMinutes(60),
            array_merge(['path' => $path], $extra),
        );
    }

    private function isBlank(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_string($value)) {
            return trim($value) === '';
        }
        if (is_array($value)) {
            return array_filter($value, static fn ($v): bool => $v !== null && $v !== '') === [];
        }

        return false;
    }
}
