<?php

namespace App\Services\Certificates;

use App\Models\CertificateIssue;
use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateField;
use App\Models\File;
use App\Services\Certificates\Rendering\CertificateRendererDriver;
use App\Support\Settings\Settings;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use RuntimeException;

class Renderer
{
    private array $fontCache = [];

    public function __construct(
        private readonly CertificateRendererDriver $driver,
        private readonly ViewFactory $viewFactory,
        private readonly FilesystemFactory $filesystem
    ) {
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function render(CertificateTemplate $template, CertificateIssue $issue, array $payload): string
    {
        $template->loadMissing([
            'fields' => fn ($query) => $query->orderBy('order_index'),
            'backgroundFile',
            'logoFile',
            'sealFile',
            'chiefSecretaryFile',
            'presidentFile',
        ]);

        $sanitizedPayload = $this->sanitizePayload($payload);

        $width = max(1, $template->width ?? 1200);
        $height = max(1, $template->height ?? 1600);

        $context = $this->buildContext($template, $sanitizedPayload, $width, $height);

        $html = $this->viewFactory->make('certificates.render', $context)->render();

        return $this->driver->render($html, [
            'width' => $width,
            'height' => $height,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{png: string, pdf: string}
     */
    public function renderWithPdf(\App\Models\CertificateTemplate $template, \App\Models\CertificateIssue $issue, array $payload): array
    {
        $template->loadMissing([
            'fields' => fn ($query) => $query->orderBy('order_index'),
            'backgroundFile',
            'logoFile',
            'sealFile',
            'chiefSecretaryFile',
            'presidentFile',
        ]);
        $sanitizedPayload = $this->sanitizePayload($payload);
        $width = max(1, $template->width ?? 1200);
        $height = max(1, $template->height ?? 1600);
        $context = $this->buildContext($template, $sanitizedPayload, $width, $height);

        // Presets use named layout views; custom templates use the legacy certificates.render view.
        $allowedLayouts = ['membership-certificate', 'training-completion', 'appreciation', 'award-of-excellence', 'renewal-confirmation'];
        $layoutKey = $template->layout_key;
        $view = $template->source === 'preset' && in_array($layoutKey, $allowedLayouts, true)
            ? 'certificates.layouts.'.$layoutKey
            : 'certificates.render';

        $html = $this->viewFactory->make($view, $context)->render();

        return [
            'png' => $this->driver->render($html, ['width' => $width, 'height' => $height]),
            'pdf' => $this->driver->renderPdf($html, ['width' => $width, 'height' => $height]),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function sanitizePayload(array $payload): array
    {
        $clean = [];

        foreach ($payload as $key => $value) {
            if (is_array($value) || is_object($value)) {
                continue;
            }

            $stringValue = (string) $value;
            $stringValue = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $stringValue) ?? $stringValue;
            $clean[$key] = trim($stringValue);
        }

        return $clean;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildContext(CertificateTemplate $template, array $payload, int $width, int $height): array
    {
        $options = $template->options_json ?? [];
        $bodyConfig = $template->body_config ?? [];
        $footerConfig = $template->footer_config ?? [];

        $fields = $template->fields instanceof Collection ? $template->fields : collect($template->fields);

        return [
            'dimensions' => [
                'width' => $width,
                'height' => $height,
            ],
            'background_color' => $this->normalizeColor(Arr::get($options, 'background_color'), '#FFFFFF'),
            'border_color' => $this->normalizeColor(Arr::get($options, 'border_color'), '#B08968'),
            'header' => $this->buildHeaderContext($template),
            'title' => $this->buildTitleContext($template),
            'fields' => $fields->map(fn (CertificateTemplateField $field) => $this->mapFieldContext($field, $payload))->values()->all(),
            'statement' => [
                'text' => $this->sanitizeText(Arr::get($bodyConfig, 'statement_ne', '')),
                'alignment' => Arr::get($bodyConfig, 'statement_alignment', 'center'),
            ],
            'footer' => $this->buildFooterContext($footerConfig, $template),
            'pattern' => $this->buildPatternContext($options),
            'fonts' => $this->fontSources(),
            'assets' => $this->assetSources($template),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildHeaderContext(CertificateTemplate $template): array
    {
        $zones = $template->header_config['zones'] ?? [];

        // The centre zone is the certificate's ORG IDENTITY line. A template that
        // leaves it blank must still print the issuing tenant's own name — never a
        // hardcoded one. CertificateSeeder used to bake the founding client's brand
        // ("मदिरा व्यवसायी संघ, काठमाडौं") into `left.title_ne` and the SaaS vendor's
        // name into `center.heading_*`, and it seeds EVERY tenant DB, so all 28
        // tenants issued certificates carrying a stranger's name. The seeder now
        // ships those slots empty and they resolve here, per-tenant, at render time.
        $headingNe = $this->sanitizeText(Arr::get($zones, 'center.heading_ne', ''));
        $headingEn = $this->sanitizeText(Arr::get($zones, 'center.heading_en', ''));

        return [
            'left' => [
                'title' => $this->sanitizeText(Arr::get($zones, 'left.title_ne', '')),
                'subtitle' => $this->sanitizeText(Arr::get($zones, 'left.subtitle_ne', '')),
            ],
            'center' => [
                'heading_ne' => $headingNe !== '' ? $headingNe : Settings::orgName('ne'),
                'heading_en' => $headingEn !== '' ? $headingEn : Settings::orgName('en'),
                'tagline' => $this->sanitizeText(Arr::get($zones, 'center.tagline_ne', '')),
            ],
            'right' => [
                'watermark' => (bool) Arr::get($zones, 'right.watermark', false),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTitleContext(CertificateTemplate $template): array
    {
        $config = $template->title_config ?? [];

        return [
            'text' => $this->sanitizeText(Arr::get($config, 'text_ne', '')),
            'fallback' => $this->sanitizeText(Arr::get($config, 'text_en', 'Membership Certificate')),
            'size' => (int) Arr::get($config, 'size', 90),
            'gradient' => Arr::get($config, 'gradient', ['#2E7D32', '#C49B2A', '#795548']),
        ];
    }

    /**
     * @param  array<string, mixed>  $footerConfig
     * @return array<string, mixed>
     */
    private function buildFooterContext(array $footerConfig, CertificateTemplate $template): array
    {
        $labels = Arr::get($footerConfig, 'signatures', []);

        $signatories = [
            [
                'key' => 'left',
                'label' => $this->sanitizeText(Arr::get($labels, 'left.label_ne') ?? Arr::get($labels, 'left.label_en', '')),
                'asset' => $this->assetFor($template->chiefSecretaryFile),
                'variant' => 'signature',
            ],
            [
                'key' => 'center',
                'label' => $this->sanitizeText(Arr::get($labels, 'center.label_ne') ?? Arr::get($labels, 'center.label_en', '')),
                'asset' => $this->assetFor($template->sealFile),
                'variant' => 'seal',
            ],
            [
                'key' => 'right',
                'label' => $this->sanitizeText(Arr::get($labels, 'right.label_ne') ?? Arr::get($labels, 'right.label_en', '')),
                'asset' => $this->assetFor($template->presidentFile),
                'variant' => 'signature',
            ],
        ];

        return [
            'divider_color' => $this->normalizeColor(Arr::get($footerConfig, 'divider_color'), '#B08968'),
            'signatories' => $signatories,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapFieldContext(CertificateTemplateField $field, array $payload): array
    {
        $label = $field->label_ne ?: $field->label_en ?: $field->key;
        $placeholder = $field->placeholder_ne ?: $field->placeholder_en ?: '';
        $value = $payload[$field->key] ?? '';

        $display = $value !== '' ? $value : $placeholder;

        return [
            'key' => $field->key,
            'label' => $this->sanitizeText($label),
            'value' => $this->sanitizeText($value),
            'display' => $this->formatFieldDisplay($display, $field->type),
            'type' => $field->type,
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, string>
     */
    private function buildPatternContext(array $options): array
    {
        $accent = $this->normalizeColor(Arr::get($options, 'border_color'), '#B08968');

        return [
            'variant' => $this->sanitizePatternVariant(Arr::get($options, 'pattern_variant')),
            'accent' => $accent,
            'accent_soft' => $this->lightenColor($accent, 0.55),
        ];
    }

    private function sanitizePatternVariant(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            return 'ribbon-crest';
        }

        $slug = Str::slug($value);

        return $slug !== '' ? $slug : 'ribbon-crest';
    }

    private function normalizeColor(?string $value, string $fallback): string
    {
        if (is_string($value) && preg_match('/^#([A-Fa-f0-9]{6})$/', $value)) {
            return strtoupper($value);
        }

        if (! preg_match('/^#([A-Fa-f0-9]{6})$/', $fallback)) {
            return '#B08968';
        }

        return strtoupper($fallback);
    }

    private function lightenColor(string $hex, float $factor): string
    {
        $normalized = $this->normalizeColor($hex, '#B08968');
        $factor = max(0.0, min(1.0, $factor));

        $normalized = ltrim($normalized, '#');
        if (strlen($normalized) !== 6) {
            return '#E2D4C7';
        }

        $r = hexdec(substr($normalized, 0, 2));
        $g = hexdec(substr($normalized, 2, 2));
        $b = hexdec(substr($normalized, 4, 2));

        $r = (int) round($r + (255 - $r) * $factor);
        $g = (int) round($g + (255 - $g) * $factor);
        $b = (int) round($b + (255 - $b) * $factor);

        return sprintf('#%02X%02X%02X', $r, $g, $b);
    }

    private function sanitizeText(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $clean = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $value) ?? $value;

        return trim($clean);
    }

    private function formatFieldDisplay(string $value, string $type): HtmlString
    {
        $escaped = e($value);

        if ($type === CertificateTemplateField::TYPE_PARAGRAPH) {
            $escaped = nl2br($escaped);
        }

        return new HtmlString($escaped);
    }

    /**
     * @return array<string, string|null>
     */
    private function assetSources(CertificateTemplate $template): array
    {
        return [
            'background' => $this->assetFor($template->backgroundFile),
            'logo' => $this->assetFor($template->logoFile),
        ];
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

        $mime = $file->mime_type ?: $this->guessMimeFromExtension($file->path);

        return sprintf('data:%s;base64,%s', $mime ?: 'image/png', base64_encode($binary));
    }

    private function guessMimeFromExtension(string $path): ?string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => null,
        };
    }

    /**
     * @return array<string, string>
     */
    private function fontSources(): array
    {
        return [
            'notoSansDevanagariRegular' => $this->fontDataUri('NotoSansDevanagari-Regular.ttf'),
            'notoSansDevanagariSemiBold' => $this->fontDataUri('NotoSansDevanagari-SemiBold.ttf'),
            'notoSansRegular' => $this->fontDataUri('NotoSans-Regular.ttf'),
            'notoSansSemiBold' => $this->fontDataUri('NotoSans-SemiBold.ttf'),
        ];
    }

    private function fontDataUri(string $filename): string
    {
        if (isset($this->fontCache[$filename])) {
            return $this->fontCache[$filename];
        }

        $path = resource_path('fonts/'.$filename);

        if (! file_exists($path)) {
            throw new RuntimeException("Certificate font missing: {$filename}");
        }

        $binary = file_get_contents($path);

        if ($binary === false) {
            throw new RuntimeException("Unable to read certificate font: {$filename}");
        }

        // T5-002: validate TTF/OTF magic bytes — prevents HTML-as-font silent fallback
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

        $this->fontCache[$filename] = sprintf('data:font/ttf;base64,%s', base64_encode($binary));

        return $this->fontCache[$filename];
    }
}
