<?php

namespace App\Livewire\Admin\Certificates;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateField;
use App\Models\File;
use App\Services\Certificates\TemplateService;
use GdImage;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

class CertificateDesignerForm extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public ?int $templateId = null;

    /** @var array<string, mixed> */
    public array $templateForm = [];

    /** @var array<int, array<string, mixed>> */
    public array $fieldForm = [];

    /** @var array<string, mixed> */
    public array $newField = [];

    public $logoUpload;

    public $backgroundUpload;

    public $sealUpload;

    public $chiefSignatureUpload;

    public $presidentSignatureUpload;

    /**
     * @var array<string, string|null>
     */
    public array $assetPreview = [
        'logo' => null,
        'background' => null,
        'seal' => null,
        'chief_signature' => null,
        'president_signature' => null,
    ];

    protected TemplateService $templateService;

    public function boot(TemplateService $templateService): void
    {
        $this->templateService = $templateService;
    }

    public function mount(?CertificateTemplate $template = null): void
    {
        if ($template && $template->exists) {
            $this->loadTemplate($template);
        } else {
            $this->templateForm = $this->defaultTemplateForm();
            $this->newField = $this->blankField();
        }
    }

    public function render(): View
    {
        return view('livewire.admin.certificates.certificate-designer-form')
            ->layout('layouts.dashboard', [
                'title' => $this->templateId
                    ? __('certificates.designer.page_title_edit', ['name' => Arr::get($this->templateForm, 'name', '')])
                    : __('certificates.designer.page_title_create'),
            ]);
    }

    public function saveTemplate(): void
    {
        $this->validateTemplate();

        $template = $this->templateId
            ? CertificateTemplate::query()->findOrFail($this->templateId)
            : null;

        $payload = $this->templatePayload();

        $uploads = [
            'logo' => $this->logoUpload,
            'background' => $this->backgroundUpload,
            'seal' => $this->sealUpload,
            'chief_signature' => $this->chiefSignatureUpload,
            'president_signature' => $this->presidentSignatureUpload,
        ];

        $actor = auth('admin')->user();

        if (! $actor) {
            $this->toastError(__('certificates.designer.messages.session_expired'));

            return;
        }

        $template = $this->templateService->saveTemplate($payload, $actor, $template, $uploads);

        $this->resetUploads();
        $this->loadTemplate($template);

        $this->toastSuccess(__('certificates.designer.messages.template_saved'));

        if (! $this->templateId || $this->templateId !== $template->id) {
            $this->redirect(route('admin.certificates.templates.edit', $template), navigate: true);
        }
    }

    public function saveFields(): void
    {
        $this->validateFields();

        if (! $this->templateId) {
            $this->toastError(__('certificates.designer.messages.save_template_first'));

            return;
        }

        $template = CertificateTemplate::query()->findOrFail($this->templateId);

        $this->templateService->syncFields($template, $this->fieldForm);
        $this->loadTemplate($template->fresh());

        $this->toastSuccess(__('certificates.designer.messages.fields_saved'));
    }

    public function addField(): void
    {
        $this->validate([
            'newField.key' => ['required', 'string', 'max:120'],
            'newField.label_ne' => ['required', 'string', 'max:180'],
            'newField.type' => ['required', Rule::in([
                CertificateTemplateField::TYPE_TEXT_LINE,
                CertificateTemplateField::TYPE_PARAGRAPH,
                CertificateTemplateField::TYPE_DATE,
            ])],
        ]);

        $this->fieldForm[] = array_merge($this->newField, [
            'order_index' => count($this->fieldForm) + 1,
            'is_required' => $this->newField['is_required'] ?? true,
        ]);

        $this->newField = $this->blankField();
    }

    public function removeField(int $index): void
    {
        if (! isset($this->fieldForm[$index])) {
            return;
        }

        unset($this->fieldForm[$index]);
        $this->fieldForm = array_values($this->fieldForm);
    }

    public function updatedLogoUpload(): void
    {
        $this->assetPreview['logo'] = $this->logoUpload?->temporaryUrl();
    }

    public function updatedBackgroundUpload(): void
    {
        $this->assetPreview['background'] = $this->backgroundUpload?->temporaryUrl();
    }

    public function updatedSealUpload(): void
    {
        $this->assetPreview['seal'] = $this->sealUpload?->temporaryUrl();
    }

    public function updatedChiefSignatureUpload(): void
    {
        $this->assetPreview['chief_signature'] = $this->chiefSignatureUpload?->temporaryUrl();
    }

    public function updatedPresidentSignatureUpload(): void
    {
        $this->assetPreview['president_signature'] = $this->presidentSignatureUpload?->temporaryUrl();
    }

    protected function loadTemplate(CertificateTemplate $template): void
    {
        $template->load([
            'logoFile',
            'backgroundFile',
            'sealFile',
            'chiefSecretaryFile',
            'presidentFile',
            'fields',
        ]);

        $this->templateId = $template->id;
        $this->templateForm = $this->mapTemplateToForm($template);
        $this->fieldForm = $template->fields->map(fn (CertificateTemplateField $field) => [
            'key' => $field->key,
            'label_en' => $field->label_en,
            'label_ne' => $field->label_ne,
            'placeholder_en' => $field->placeholder_en,
            'placeholder_ne' => $field->placeholder_ne,
            'type' => $field->type,
            'is_required' => $field->is_required,
            'order_index' => $field->order_index,
        ])->values()->all();
        $this->newField = $this->blankField();
        $this->assetPreview = [
            'logo' => $this->fileInlineData($template->logoFile),
            'background' => $this->fileInlineData($template->backgroundFile),
            'seal' => $this->fileInlineData($template->sealFile, opacity: 0.7),
            'chief_signature' => $this->fileInlineData($template->chiefSecretaryFile),
            'president_signature' => $this->fileInlineData($template->presidentFile),
        ];
        $this->resetUploads();
    }

    protected function validateTemplate(): void
    {
        $rules = [
            'templateForm.name' => ['required', 'string', 'max:120'],

            'templateForm.is_default' => ['boolean'],
            'templateForm.title.gradient' => ['array', 'min:1', 'max:4'],
            'templateForm.title.gradient.*' => ['regex:/^#([A-Fa-f0-9]{6})$/'],
            'templateForm.footer.divider_color' => ['required', 'regex:/^#([A-Fa-f0-9]{6})$/'],
            'templateForm.options.background_color' => ['required', 'regex:/^#([A-Fa-f0-9]{6})$/'],
            'templateForm.options.border_color' => ['nullable', 'regex:/^#([A-Fa-f0-9]{6})$/'],
            'templateForm.options.statement_alignment' => ['nullable', Rule::in(['left', 'center', 'right'])],
            'logoUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'backgroundUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'sealUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'chiefSignatureUpload' => ['nullable', 'image', 'mimes:png,webp', 'max:1024'],
            'presidentSignatureUpload' => ['nullable', 'image', 'mimes:png,webp', 'max:1024'],
        ];

        $this->validate($rules);
    }

    protected function validateFields(): void
    {
        $rules = [
            'fieldForm' => ['array'],
            'fieldForm.*.key' => ['required', 'string', 'max:120'],
            'fieldForm.*.label_ne' => ['required', 'string', 'max:180'],
            'fieldForm.*.label_en' => ['nullable', 'string', 'max:180'],
            'fieldForm.*.placeholder_ne' => ['nullable', 'string', 'max:255'],
            'fieldForm.*.placeholder_en' => ['nullable', 'string', 'max:255'],
            'fieldForm.*.order_index' => ['nullable', 'integer', 'min:0'],
            'fieldForm.*.type' => ['required', Rule::in([
                CertificateTemplateField::TYPE_TEXT_LINE,
                CertificateTemplateField::TYPE_PARAGRAPH,
                CertificateTemplateField::TYPE_DATE,
            ])],
            'fieldForm.*.is_required' => ['boolean'],
        ];

        $this->validate($rules);

        $keys = collect($this->fieldForm)->pluck('key');
        if ($keys->duplicates()->isNotEmpty()) {
            $this->addError('fieldForm', __('certificates.designer.messages.field_keys_unique'));
        }
    }

    protected function mapTemplateToForm(CertificateTemplate $template): array
    {
        return [
            'name' => $template->name,
            'is_default' => $template->is_default,
            'header' => $template->header_config ?? $this->defaultTemplateForm()['header'],
            'title' => $template->title_config ?? $this->defaultTemplateForm()['title'],
            'body' => $template->body_config ?? $this->defaultTemplateForm()['body'],
            'footer' => $template->footer_config ?? $this->defaultTemplateForm()['footer'],
            'options' => $template->options_json ?? $this->defaultTemplateForm()['options'],
            'width' => $template->width,
            'height' => $template->height,
        ];
    }

    protected function templatePayload(): array
    {
        return [
            'name' => Arr::get($this->templateForm, 'name'),
            'is_default' => Arr::get($this->templateForm, 'is_default', false),
            'header' => Arr::get($this->templateForm, 'header'),
            'title' => Arr::get($this->templateForm, 'title'),
            'body' => Arr::get($this->templateForm, 'body'),
            'footer' => Arr::get($this->templateForm, 'footer'),
            'options' => Arr::get($this->templateForm, 'options'),
            'width' => Arr::get($this->templateForm, 'width', 1600),
            'height' => Arr::get($this->templateForm, 'height', 1200),
        ];
    }

    protected function defaultTemplateForm(): array
    {
        return [
            'name' => '',
            'is_default' => false,
            'header' => [
                'zones' => [
                    'left' => [
                        'title_ne' => '',
                        'subtitle_ne' => '',
                    ],
                    'center' => [
                        'heading_ne' => '',
                        'heading_en' => '',
                        'tagline_ne' => '',
                    ],
                    'right' => [
                        'watermark' => false,
                    ],
                ],
            ],
            'title' => [
                'text_ne' => '',
                'text_en' => null,
                'font_family' => 'NotoSansDevanagari',
                'size' => 96,
                'weight' => 700,
                'gradient' => ['#2E7D32', '#C49B2A', '#795548'],
            ],
            'body' => [
                'statement_en' => null,
                'statement_ne' => '',
                'line_style' => 'dotted',
            ],
            'footer' => [
                'signatures' => [
                    'left' => [
                        'label_ne' => '',
                        'label_en' => null,
                    ],
                    'center' => [
                        'label_ne' => '',
                        'label_en' => null,
                    ],
                    'right' => [
                        'label_ne' => '',
                        'label_en' => null,
                    ],
                ],
                'divider_color' => '#B08968',
            ],
            'options' => [
                'background_color' => '#FFFFFF',
                'border_color' => '#B08968',
                'statement_alignment' => 'center',
                'pattern_variant' => 'ribbon-crest',
            ],
            'width' => 1600,
            'height' => 1200,
        ];
    }

    protected function blankField(): array
    {
        return [
            'key' => '',
            'label_en' => null,
            'label_ne' => '',
            'placeholder_en' => null,
            'placeholder_ne' => '.........................',
            'type' => CertificateTemplateField::TYPE_TEXT_LINE,
            'is_required' => true,
            'order_index' => count($this->fieldForm) + 1,
        ];
    }

    protected function resetUploads(): void
    {
        $this->logoUpload = null;
        $this->backgroundUpload = null;
        $this->sealUpload = null;
        $this->chiefSignatureUpload = null;
        $this->presidentSignatureUpload = null;
    }

    protected function fileInlineData(?File $file, float $opacity = 1.0): ?string
    {
        if (! $file) {
            return null;
        }

        try {
            $disk = Storage::disk($file->disk);
            if (! $disk->exists($file->path)) {
                return null;
            }

            $contents = $disk->get($file->path);

            if ($opacity < 1.0) {
                $image = @imagecreatefromstring($contents);
                if ($image instanceof GdImage) {
                    imagealphablending($image, true);
                    imagesavealpha($image, true);
                    $strength = max(0, min(120, (int) round((1 - $opacity) * 120)));
                    imagefilter($image, IMG_FILTER_COLORIZE, 255, 255, 255, $strength);
                    ob_start();
                    imagepng($image);
                    $contents = (string) ob_get_clean();
                    imagedestroy($image);
                }
            }

            $mime = $file->mime_type ?: 'image/png';

            return 'data:'.$mime.';base64,'.base64_encode($contents);
        } catch (\Throwable) {
            return null;
        }
    }
}
