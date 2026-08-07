<?php

namespace App\Livewire\Admin\Training;

use App\Livewire\Concerns\GeneratesUniqueSlugs;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\CertificateTemplate;
use App\Models\Training;
use App\Models\TrainingCategory;
use App\Models\TrainingMaterial;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

class TrainingForm extends Component
{
    use GeneratesUniqueSlugs;
    use InteractsWithToasts;
    use WithFileUploads;

    public ?int $trainingId = null;

    #[Validate('required|exists:training_categories,id')]
    public ?int $training_category_id = null;

    #[Validate('required|string|max:200')]
    public string $title_en = '';

    #[Validate('nullable|string|max:200')]
    public ?string $title_ne = null;

    #[Validate('nullable|string|max:500')]
    public ?string $summary_en = null;

    #[Validate('nullable|string|max:500')]
    public ?string $summary_ne = null;

    #[Validate('nullable|string')]
    public ?string $description_en = null;

    #[Validate('nullable|string')]
    public ?string $description_ne = null;

    // Layer B/C (dynamic i18n): the third language slot. The KO inputs only
    // render + validate when 'ko' is an ACTIVE language in the registry
    // (Settings::supportedLocales()); values persist into the canonical
    // `title`/`summary`/`description` JSON columns and surface via `*_ko`
    // generated columns. KO is always optional (only `title_en` required).
    public ?string $title_ko = null;

    public ?string $summary_ko = null;

    public ?string $description_ko = null;

    public bool $koActive = false;

    #[Validate('nullable|image|max:5120')]
    public $cover_image = null;

    public ?string $cover_image_path = null;

    #[Validate('required|in:public,registered,member')]
    public string $access_tier = 'member';

    #[Validate('nullable|exists:certificate_templates,id')]
    public ?int $certificate_template_id = null;

    public bool $is_published = false;

    /** @var array<int, array<string, mixed>> */
    public array $materials = [];

    public function mount(?int $id = null): void
    {
        if ($id) {
            $t = Training::query()->with('materials')->findOrFail($id);
            $this->trainingId = $t->id;
            $this->fill($t->only([
                'training_category_id', 'title_en', 'title_ne',
                'summary_en', 'summary_ne', 'description_en', 'description_ne',
                'cover_image_path', 'access_tier', 'certificate_template_id', 'is_published',
            ]));
            $this->title_ko = $t->title_ko;
            $this->summary_ko = $t->summary_ko;
            $this->description_ko = $t->description_ko;
            $this->materials = $t->materials->map(fn ($m) => [
                'id' => $m->id,
                'type' => $m->type,
                'label_en' => $m->label_en,
                'label_ne' => $m->label_ne,
                'url' => $m->url,
                'file_path' => $m->file_path,
                'file_upload' => null,
                'order_index' => $m->order_index,
            ])->all();
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    public function addLinkRow(): void
    {
        $this->materials[] = [
            'type' => 'link',
            'label_en' => '',
            'label_ne' => null,
            'url' => '',
            'file_path' => null,
            'file_upload' => null,
            'order_index' => count($this->materials) + 1,
        ];
    }

    public function addFileRow(): void
    {
        $this->materials[] = [
            'type' => 'file',
            'label_en' => '',
            'label_ne' => null,
            'url' => null,
            'file_path' => null,
            'file_upload' => null,
            'order_index' => count($this->materials) + 1,
        ];
    }

    public function removeMaterial(int $index): void
    {
        array_splice($this->materials, $index, 1);
    }

    public function save(): void
    {
        $validated = $this->validate();

        // KO is always optional; only validated when the language is active so
        // an inactive KO input can never fail validation.
        if ($this->koActive) {
            $validated += $this->validate([
                'title_ko' => ['nullable', 'string', 'max:200'],
                'summary_ko' => ['nullable', 'string', 'max:500'],
                'description_ko' => ['nullable', 'string'],
            ]);
        }

        DB::transaction(function () use ($validated): void {
            if ($this->cover_image) {
                $this->cover_image_path = $this->cover_image->store('tenant/training', 'public');
            }

            $existing = $this->trainingId
                ? Training::query()->findOrFail($this->trainingId)
                : null;

            // Layer B (dynamic i18n): write the canonical `{base}` JSON maps —
            // the `_en`/`_ne`/`_ko` columns are now read-only generated columns.
            // KO is collected only when active; otherwise the existing KO value
            // is preserved so toggling KO off never wipes translated content.
            $titleKo = $this->koActive ? ($validated['title_ko'] ?? null) : ($existing?->translations('title')['ko'] ?? null);
            $summaryKo = $this->koActive ? ($validated['summary_ko'] ?? null) : ($existing?->translations('summary')['ko'] ?? null);
            $descriptionKo = $this->koActive ? ($validated['description_ko'] ?? null) : ($existing?->translations('description')['ko'] ?? null);

            $payload = collect($validated)
                ->except([
                    'materials', 'cover_image',
                    'title_en', 'title_ne', 'title_ko',
                    'summary_en', 'summary_ne', 'summary_ko',
                    'description_en', 'description_ne', 'description_ko',
                ])
                ->all();

            $payload['title'] = ['en' => $validated['title_en'], 'ne' => $validated['title_ne'], 'ko' => $titleKo];
            $payload['summary'] = ['en' => $validated['summary_en'], 'ne' => $validated['summary_ne'], 'ko' => $summaryKo];
            $payload['description'] = ['en' => $validated['description_en'], 'ne' => $validated['description_ne'], 'ko' => $descriptionKo];

            $payload['slug'] = $this->generateUniqueSlug($this->title_en, Training::class, $this->trainingId);
            $payload['cover_image_path'] = $this->cover_image_path;
            $payload['published_at'] = $this->is_published ? now() : null;
            $payload['is_published'] = $this->is_published;

            $training = $existing
                ? tap($existing)->update($payload)
                : Training::query()->create($payload);

            $this->trainingId = $training->id;

            $training->materials()->delete();
            foreach ($this->materials as $i => $row) {
                $filePath = $row['file_path'] ?? null;
                if (($row['type'] ?? null) === 'file' && ! empty($row['file_upload'])) {
                    $filePath = $row['file_upload']->store('tenant/training/materials', 'public');
                }

                TrainingMaterial::query()->create([
                    'training_id' => $training->id,
                    'type' => $row['type'],
                    'label_en' => $row['label_en'] ?? '',
                    'label_ne' => $row['label_ne'] ?? null,
                    'url' => $row['type'] === 'link' ? ($row['url'] ?? null) : null,
                    'file_path' => $row['type'] === 'file' ? $filePath : null,
                    'order_index' => $row['order_index'] ?? $i + 1,
                ]);
            }
        });

        $this->toastSuccess('Training saved.');

        $this->redirect(route('admin.training.index', ['tab' => 'programs']), navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.training.training-form', [
            'categories' => TrainingCategory::query()->orderBy('name_en')->get(),
            'certificateTemplates' => CertificateTemplate::query()->orderBy('name')->get(),
        ])->layout('layouts.dashboard', ['title' => __('training.title_training_form')]);
    }
}
