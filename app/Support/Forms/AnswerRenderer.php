<?php

namespace App\Support\Forms;

use App\Models\District;
use App\Models\File;
use App\Models\FormField;
use App\Models\LocalLevel;
use App\Models\Province;
use Illuminate\Support\Facades\URL;

/**
 * The single per-type display layer for form answers, shared by the admin
 * SubmissionsTable AND the CSV/XLSX export — so per-type rendering lives in
 * exactly one place (DRY).
 *
 * It consumes the EXACT value shapes Phase 3's FormSubmissionService persists
 * into `answers.<key>`:
 *   - scalars (text/textarea/number/email/phone/url/date): raw string
 *   - select/radio: a single option `value` string (resolved to its label)
 *   - checkbox: an array of option `value` strings (each resolved, joined)
 *   - location: {province_id, district_id?, local_level_id?} (ids → localized names)
 *   - file: int files.id (single) or array of ids (multiple)
 *
 * Two surfaces:
 *   - toText(): a flat display/export string (file → original filename(s)).
 *   - fileLinks(): for HTML rendering only, the
 *     [{name, kind, preview_url, download_url}] needed to drive the admin
 *     submissions preview modal per uploaded file (a spreadsheet cell can't hold
 *     a live signed link, so the export uses toText()). `kind` (image|pdf|other)
 *     tells the modal how to render; `preview_url` opens the bytes inline,
 *     `download_url` forces a download. Both URLs are the same time-boxed signed
 *     route, so the existing `files.private` authorization is unchanged.
 *
 * Localized name/label resolution honors the current request locale, falling
 * back to English (mirrors FormField::label() / FormLocationController).
 */
class AnswerRenderer
{
    private const EMPTY = '—';

    /** @var array<int, File> in-request file cache to avoid N+1 across a table */
    private array $fileCache = [];

    /** @var array<string, ?string> "model:id" → localized name cache (location N+1 guard) */
    private array $locationCache = [];

    /**
     * Render a field's answer to a single flat string for display or export.
     */
    public function toText(FormField $field, mixed $value, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        if ($this->isBlank($value)) {
            return self::EMPTY;
        }

        return match ($field->type) {
            FieldType::SELECT, FieldType::RADIO => $this->optionLabel($field, (string) $value, $locale),
            FieldType::CHECKBOX => $this->checkboxText($field, $value, $locale),
            FieldType::LOCATION => $this->locationText($value, $locale),
            FieldType::DATE => $this->dateText($field, $value, $locale),
            FieldType::FILE, FieldType::IMAGE => $this->fileNames($value),
            default => $this->scalarText($value),
        };
    }

    /**
     * For HTML rendering only: the signed links + preview metadata for a file
     * field, used by the admin submissions preview modal. Returns [] for
     * non-file fields or blank values.
     *
     * Each entry:
     *   - name:         the original filename
     *   - kind:         image | pdf | other (how the modal should render it)
     *   - preview_url:  signed `files.private` URL with preview=1 → served inline
     *   - download_url: signed `files.private` URL → forces a download
     *
     * @return array<int, array{name: string, kind: string, preview_url: string, download_url: string}>
     */
    public function fileLinks(FormField $field, mixed $value): array
    {
        // IMAGE answers store a file id exactly like FILE, so they render through
        // the same signed-link/preview path (fileKind() resolves image mimes to
        // the inline-previewable 'image' kind).
        if (! in_array($field->type, [FieldType::FILE, FieldType::IMAGE], true) || $this->isBlank($value)) {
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
                // Inline preview: the SAME signed route, just flagged preview=1 so
                // PrivateFileDownloadController serves Content-Disposition: inline.
                // The `preview` param is signed into the URL (it must be, or the
                // signature breaks) and does NOT relax authorization — the same
                // form_generator.submissions.view admin gate still applies.
                'preview_url' => $this->signedFileUrl($file->path, ['preview' => 1]),
                // Download: the existing signed route (no preview flag) → the
                // controller serves Content-Disposition: attachment.
                //
                // Time-boxed signature: form uploads are public-supplied and may
                // be sensitive, so the link must expire (the signed.or.sanctum
                // middleware validates the temporary signature exactly like a
                // permanent one — see PrivateFileDownloadTest).
                'download_url' => $this->signedFileUrl($file->path),
            ];
        }

        return $links;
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

    /**
     * Classify a file as image | pdf | other for the preview modal. Prefer the
     * stored mime type; fall back to the path extension for legacy rows that
     * lack a usable mime (e.g. application/octet-stream or empty).
     *
     * SECURITY: SVG is deliberately NOT an inline-preview "image". An SVG can
     * embed <script>; rendered inline same-origin in <img>/iframe it could run
     * in the admin session (stored XSS). SVGs are forced to `other` so the modal
     * only ever offers a download — for both the mime and the extension paths.
     */
    private function fileKind(File $file): string
    {
        $mime = strtolower((string) $file->mime_type);
        $extension = strtolower(pathinfo((string) $file->path, PATHINFO_EXTENSION));

        // Carve out SVG first, before any image/* matching, so neither the mime
        // signal nor the extension fallback can route an SVG to inline preview.
        if ($mime === 'image/svg+xml' || $mime === 'image/svg' || $extension === 'svg') {
            return 'other';
        }

        if (str_starts_with($mime, 'image/')) {
            return 'image';
        }
        if ($mime === 'application/pdf') {
            return 'pdf';
        }

        // Mime missing/generic: derive from the extension so older uploads still
        // preview correctly (svg already excluded above).
        if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'avif'], true)) {
            return 'image';
        }
        if ($extension === 'pdf') {
            return 'pdf';
        }

        return 'other';
    }

    private function scalarText(mixed $value): string
    {
        if (is_array($value)) {
            return implode(', ', array_map(static fn ($v): string => (string) $v, $value));
        }

        return trim((string) $value);
    }

    private function optionLabel(FormField $field, string $optionValue, string $locale): string
    {
        foreach ($field->options_json ?? [] as $option) {
            if ((string) ($option['value'] ?? null) === $optionValue) {
                $en = $option['label_en'] ?? null;
                $ne = $option['label_ne'] ?? null;

                return (string) (($locale === 'ne' ? $ne : null) ?: $en ?: $optionValue);
            }
        }

        // Unknown/removed option: fall back to the raw stored value.
        return $optionValue;
    }

    private function checkboxText(FormField $field, mixed $value, string $locale): string
    {
        $values = is_array($value) ? $value : [$value];
        $labels = array_map(
            fn ($v): string => $this->optionLabel($field, (string) $v, $locale),
            $values,
        );

        return implode(', ', array_filter($labels, static fn (string $l): bool => $l !== ''));
    }

    private function dateText(FormField $field, mixed $value, string $locale): string
    {
        return $this->isBlank($value) ? self::EMPTY : (string) $value;
    }

    private function locationText(mixed $value, string $locale): string
    {
        if (! is_array($value)) {
            return self::EMPTY;
        }

        // Deepest → shallowest reads most naturally (e.g. "Ward, District, Province").
        $parts = [
            $this->localizedName(LocalLevel::class, $value['local_level_id'] ?? null, $locale),
            $this->localizedName(District::class, $value['district_id'] ?? null, $locale),
            $this->localizedName(Province::class, $value['province_id'] ?? null, $locale),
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

        // Cache per (model, id, locale) so a table of N location rows resolves
        // each distinct province/district/local-level once instead of per row.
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
     * @return array<int, int>
     */
    private function fileIds(mixed $value): array
    {
        $raw = is_array($value) ? $value : [$value];

        return array_values(array_filter(
            array_map(static fn ($v): int => (int) $v, $raw),
            static fn (int $id): bool => $id > 0,
        ));
    }

    private function file(int $id): ?File
    {
        return $this->fileCache[$id] ??= File::query()->find($id);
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
