<?php

namespace App\Livewire\Admin\Forms;

use App\Models\File;
use App\Models\Form;
use App\Models\FormField;
use App\Rules\ApproximateAspectRatio;
use App\Support\Forms\CalendarSystem;
use App\Support\Forms\FieldType;
use App\Support\Media\FileUploader;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Mews\Purifier\Facades\Purifier;

/**
 * Task 6 — admin builder for a single form.
 *
 * Two modes: create (no form bound) and edit (a Form bound by slug). Edits the
 * form meta (bilingual titles, description, success message, schedule, cap,
 * notify emails, member-match phone field) and the field list via a modal CRUD
 * + SortableJS drag-drop reorder. Mirrors BusinessDirectory\FieldsConfig for the
 * reorder/modal pattern and re-checks form_generator.* on every mutation.
 *
 * The public `/forms/{slug}` slug is server-derived from the English title: set
 * on create and RE-derived whenever the title changes on edit (self-excluding
 * uniqueness), matching FundraiserCampaignService::update(). It is never
 * directly client-writable — the admin only edits the title, not the slug.
 */
class FormBuilder extends Component
{
    use WithFileUploads;

    // Locked so a malicious admin cannot tamper the Livewire snapshot to
    // retarget another form in the tenant — formId is set once in mount() from
    // the slug-bound model and is never client-writable thereafter.
    #[Locked]
    public ?int $formId = null;

    /** Freshly-cropped 3:2 cover banner awaiting persistence (Livewire temp upload). */
    public ?TemporaryUploadedFile $bannerUpload = null;

    /** The already-saved banner File id, so the preview/keep logic survives morphs. */
    #[Locked]
    public ?int $existingBannerFileId = null;

    /** @var array<string, mixed> */
    public array $meta = [
        'title_en' => '',
        'title_ne' => '',
        'title_ko' => '',
        'description_en' => '',
        'description_ne' => '',
        'description_ko' => '',
        'success_message_en' => '',
        'success_message_ne' => '',
        'success_message_ko' => '',
        'opens_at' => '',
        'closes_at' => '',
        'max_submissions' => null,
        'notify_emails_text' => '',
        'member_match_field_id' => null,
        'status' => 'draft',
    ];

    /**
     * Layer B (dynamic i18n): whether 'ko' is an active registry language
     * (Settings::supportedLocales()). The KO inputs for the form meta + each
     * field render/validate only when true; values persist into the canonical
     * `title`/`description`/`success_message` (form) and `label`/`placeholder`/
     * `help` (field) JSON columns and surface via the `*_ko` generated columns.
     * Behaviour is unchanged for en/ne-only tenants.
     */
    public bool $koActive = false;

    /** Field-modal state. */
    public bool $showFieldModal = false;

    public ?int $editingFieldId = null;

    /** @var array<string, mixed> */
    public array $field = [];

    public function mount(?string $form = null): void
    {
        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        if ($form === null) {
            $this->authorizeAbility('form_generator.create');
            $this->resetFieldBuffer();

            return;
        }

        $this->authorizeAbility('form_generator.update');

        $model = Form::where('slug', $form)->firstOrFail();
        $this->formId = $model->id;
        $this->loadMetaFrom($model);
        $this->resetFieldBuffer();
    }

    public function isEditing(): bool
    {
        return $this->formId !== null;
    }

    // ── Form meta ────────────────────────────────────────────────────────

    public function save(): void
    {
        // create vs update permission depends on whether a form is bound.
        $this->authorizeAbility($this->isEditing() ? 'form_generator.update' : 'form_generator.create');

        $this->validate($this->metaRules());

        $form = $this->isEditing() ? Form::findOrFail($this->formId) : new Form;

        if (! $this->isEditing()) {
            $form->slug = $this->uniqueSlug($this->meta['title_en']);
            $form->status = 'draft';
            $form->created_by = auth('admin')->id();
        } elseif ($this->meta['title_en'] !== $form->title_en) {
            // Keep the public /forms/{slug} URL in sync with the title, matching
            // FundraiserCampaignService::update(). Self-excluding so a form never
            // collides with its own current slug. Runs here — before $form->fill()
            // below — while $form->title_en still holds the STORED title.
            $form->slug = $this->uniqueSlug($this->meta['title_en'], $form->id);
        }

        // Layer B (dynamic i18n): write the canonical `{base}` JSON maps. The
        // `{base}_en`/`{base}_ne`/`{base}_ko` columns are STORED generated
        // (read-only). KO is collected only when active; otherwise the existing
        // KO value is preserved so toggling KO off never wipes translated content.
        $titleKo = $this->koActive ? $this->nullable($this->meta['title_ko']) : ($form->translations('title')['ko'] ?? null);
        $descriptionKo = $this->koActive ? $this->cleanRichText($this->meta['description_ko']) : ($form->translations('description')['ko'] ?? null);
        $successKo = $this->koActive ? $this->nullable($this->meta['success_message_ko']) : ($form->translations('success_message')['ko'] ?? null);

        $form->fill([
            'title' => [
                'en' => $this->meta['title_en'],
                'ne' => $this->nullable($this->meta['title_ne']),
                'ko' => $titleKo,
            ],
            // Descriptions are rich text (Trix). Clean-on-write through the
            // Purifier `richtext` profile so script/style/on* are stripped while
            // headings/lists/links/<img> survive — exactly like LegalDocumentForm.
            'description' => [
                'en' => $this->cleanRichText($this->meta['description_en']),
                'ne' => $this->cleanRichText($this->meta['description_ne']),
                'ko' => $descriptionKo,
            ],
            'success_message' => [
                'en' => $this->nullable($this->meta['success_message_en']),
                'ne' => $this->nullable($this->meta['success_message_ne']),
                'ko' => $successKo,
            ],
            'opens_at' => $this->scheduleToUtc($this->meta['opens_at']),
            'closes_at' => $this->scheduleToUtc($this->meta['closes_at']),
            'max_submissions' => $this->meta['max_submissions'] !== null && $this->meta['max_submissions'] !== ''
                ? (int) $this->meta['max_submissions']
                : null,
            'notify_emails' => $this->parseEmails($this->meta['notify_emails_text']),
            'member_match_field_id' => $this->meta['member_match_field_id'] ?: null,
        ]);

        // A freshly-cropped banner is stored to the public disk and replaces any
        // prior one; with no new upload, the existing reference is left intact.
        // Persist-then-cleanup (mirrors AdBannerManagerPage): set the new id, save
        // FIRST, and only delete the previous file once the save has succeeded —
        // so a failed save never orphans the new File nor strands the old banner.
        $previousBannerFileId = null;
        $newBannerFile = null;

        if ($this->bannerUpload instanceof TemporaryUploadedFile) {
            $previousBannerFileId = $this->existingBannerFileId;

            /** @var File $newBannerFile */
            $newBannerFile = app(FileUploader::class)->store($this->bannerUpload, collection: 'form-banners');
            $form->banner_file_id = $newBannerFile->id;
        }

        $form->save();

        // Save succeeded: advance the tracked id and drop the pending upload, then
        // reap the now-unreferenced previous banner file (bytes + row).
        if ($newBannerFile !== null) {
            $this->existingBannerFileId = $newBannerFile->id;
            $this->bannerUpload = null;

            if ($previousBannerFileId && $previousBannerFileId !== $newBannerFile->id) {
                $this->deleteBannerFile($previousBannerFileId);
            }
        }

        $this->formId = $form->id;

        session()->flash('ok', __('Form saved.'));

        // After the first save of a new form, drop into edit so the builder has
        // a persisted form to attach fields to.
        if (Route::has('admin.forms.edit')) {
            $this->redirectRoute('admin.forms.edit', ['form' => $form->slug], navigate: true);
        }
    }

    /**
     * Clear the cover banner: drop a pending upload, and (when a form is bound)
     * detach + delete the persisted file. Re-checks the mutation permission.
     */
    public function removeBanner(): void
    {
        $this->authorizeAbility($this->isEditing() ? 'form_generator.update' : 'form_generator.create');

        $this->bannerUpload = null;

        $previousFileId = $this->existingBannerFileId;
        $this->existingBannerFileId = null;

        if ($this->isEditing()) {
            $form = Form::findOrFail($this->formId);
            $form->update(['banner_file_id' => null]);
        }

        if ($previousFileId) {
            $this->deleteBannerFile($previousFileId);
        }

        session()->flash('ok', __('Banner removed.'));
    }

    // ── Field modal CRUD ─────────────────────────────────────────────────

    public function startField(): void
    {
        $this->authorizeAbility('form_generator.update');
        $this->requireBoundForm();

        $this->editingFieldId = null;
        $this->resetFieldBuffer();
        $this->showFieldModal = true;
    }

    public function editField(int $id): void
    {
        $this->authorizeAbility('form_generator.update');

        $field = $this->boundForm()->fields()->findOrFail($id);

        $this->editingFieldId = $field->id;
        $this->field = [
            'type' => $field->type,
            'label_en' => $field->label_en,
            'label_ne' => (string) $field->label_ne,
            'label_ko' => (string) ($field->translations('label')['ko'] ?? ''),
            'placeholder_en' => (string) $field->placeholder_en,
            'placeholder_ne' => (string) $field->placeholder_ne,
            'placeholder_ko' => (string) ($field->translations('placeholder')['ko'] ?? ''),
            'help_en' => (string) $field->help_en,
            'help_ne' => (string) $field->help_ne,
            'help_ko' => (string) ($field->translations('help')['ko'] ?? ''),
            'is_required' => (bool) $field->is_required,
            'options_json' => $field->options_json ?? [],
            'validation_json' => array_merge($this->blankValidation(), $field->validation_json ?? []),
            'settings_json' => array_merge($this->blankSettings(), $field->settings_json ?? []),
            'conditional_json' => array_merge($this->blankConditional(), $field->conditional_json ?? []),
        ];
        $this->showFieldModal = true;
    }

    public function cancelField(): void
    {
        $this->editingFieldId = null;
        $this->resetFieldBuffer();
        $this->showFieldModal = false;
    }

    public function addOption(): void
    {
        $this->field['options_json'][] = ['value' => '', 'label_en' => '', 'label_ne' => ''];
    }

    public function removeOption(int $index): void
    {
        unset($this->field['options_json'][$index]);
        $this->field['options_json'] = array_values($this->field['options_json']);
    }

    public function saveField(): void
    {
        $this->authorizeAbility('form_generator.update');
        $form = $this->boundForm();

        $this->validate($this->fieldRules());

        $isChoice = FieldType::hasOptions($this->field['type']);

        // Normalize options for choice types; null them otherwise.
        $options = null;
        if ($isChoice) {
            $options = array_values(array_filter(
                $this->field['options_json'],
                fn ($opt) => trim((string) ($opt['value'] ?? '')) !== '',
            ));
        }

        $settings = $this->compactSettings($this->field['type'], $this->field['settings_json']);
        $validation = $this->compactValidation($this->field['validation_json']);
        $conditional = $this->compactConditional($this->field['conditional_json'] ?? []);

        // When editing, load the field first so KO values on the translatable
        // bases are preserved while 'ko' is inactive (never wiped by toggling off).
        $existingField = $this->editingFieldId !== null
            ? $form->fields()->findOrFail($this->editingFieldId)
            : null;

        $payload = [
            'type' => $this->field['type'],
            // Layer B (dynamic i18n): write the canonical `{base}` JSON maps; the
            // `{base}_en`/`{base}_ne`/`{base}_ko` columns are read-only STORED
            // generated columns.
            'label' => $this->fieldTranslationMap('label', $existingField),
            'placeholder' => $this->fieldTranslationMap('placeholder', $existingField),
            'help' => $this->fieldTranslationMap('help', $existingField),
            'is_required' => (bool) ($this->field['is_required'] ?? false),
            'options_json' => $options,
            'validation_json' => $validation ?: null,
            'settings_json' => $settings ?: null,
            'conditional_json' => $conditional,
        ];

        if ($existingField !== null) {
            $field = $existingField;
            // Key is stable on edit — never regenerate from a changed label.
            $field->update($payload);

            // If this field drove member-matching but was retyped away from
            // phone, the pointer is now invalid — clear it (removeField handles
            // the deletion case; this handles the retype case).
            if ($form->member_match_field_id === $field->id && $field->type !== FieldType::PHONE) {
                $form->update(['member_match_field_id' => null]);
                $this->meta['member_match_field_id'] = null;
            }
        } else {
            $payload['key'] = $this->uniqueFieldKey($form, $this->field['label_en']);
            $payload['sort_order'] = $this->nextSortOrder($form);
            $form->fields()->create($payload);
        }

        $this->cancelField();
        session()->flash('ok', __('Field saved.'));
    }

    public function removeField(int $id): void
    {
        $this->authorizeAbility('form_generator.update');

        $form = $this->boundForm();
        $field = $form->fields()->findOrFail($id);

        // If this field drove member-matching, clear the pointer first.
        if ($form->member_match_field_id === $field->id) {
            $form->update(['member_match_field_id' => null]);
            $this->meta['member_match_field_id'] = null;
        }

        // Any sibling whose conditional points at this field's key would become
        // permanently hidden once the source is gone (the server condition can
        // never be met — a required dependent could then never be submitted).
        // Clear those dangling conditionals and surface which fields were freed.
        $dependents = $form->fields()
            ->where('id', '!=', $field->id)
            ->get()
            ->filter(fn (FormField $f) => ($f->conditional_json['source_key'] ?? null) === $field->key);

        foreach ($dependents as $dependent) {
            $dependent->update(['conditional_json' => null]);
        }

        $field->delete();

        if ($dependents->isNotEmpty()) {
            session()->flash('ok', __(
                'Field removed. Cleared the visibility condition on: :fields (they referenced the removed field and now always show).',
                ['fields' => $dependents->pluck('label_en')->implode(', ')],
            ));
        } else {
            session()->flash('ok', __('Field removed.'));
        }
    }

    /**
     * Persist a drag-drop ordering. Re-spreads sort_order in gaps of 10 over
     * the supplied id order (mirrors FieldsConfig::reorder).
     *
     * @param  array<int, int|string>  $orderedIds
     */
    public function reorder(array $orderedIds): void
    {
        $this->authorizeAbility('form_generator.update');

        $form = $this->boundForm();
        $known = $form->fields()->pluck('id')->all();
        $position = 0;

        foreach ($orderedIds as $id) {
            $id = (int) $id;
            if (! in_array($id, $known, true)) {
                continue;
            }
            $form->fields()->whereKey($id)->update(['sort_order' => $position * 10]);
            $position++;
        }

        session()->flash('ok', __('Fields reordered.'));
    }

    public function render(): View
    {
        $form = $this->formId ? Form::find($this->formId) : null;
        $fields = $form ? $form->fields()->get() : collect();
        $phoneFields = $fields->where('type', FieldType::PHONE)->values();

        return view('livewire.admin.forms.form-builder', [
            'form' => $form,
            'fields' => $fields,
            'phoneFields' => $phoneFields,
            'fieldTypes' => FieldType::ALL,
            'choiceTypes' => FieldType::CHOICE,
            'aspectRatios' => FieldType::ASPECT_RATIOS,
            'locationLevels' => ['province', 'district', 'local_level'],
            'bannerPreviewUrl' => $this->bannerPreviewUrl(),
        ])->layout('layouts.dashboard');
    }

    // ── Validation rule sets ─────────────────────────────────────────────

    /** @return array<string, array<int, mixed>> */
    protected function metaRules(): array
    {
        $phoneFieldIds = $this->formId
            ? FormField::query()
                ->where('form_id', $this->formId)
                ->where('type', FieldType::PHONE)
                ->pluck('id')
                ->all()
            : [];

        $koRules = $this->koActive ? [
            'meta.title_ko' => ['nullable', 'string', 'max:200'],
            'meta.description_ko' => ['nullable', 'string', 'max:20000'],
            'meta.success_message_ko' => ['nullable', 'string', 'max:2000'],
        ] : [];

        return $koRules + [
            'meta.title_en' => ['required', 'string', 'max:200'],
            'meta.title_ne' => ['nullable', 'string', 'max:200'],
            // Rich-text (HTML) descriptions: the raw HTML + any URL-referenced
            // inline images stay small, so 20000 chars is comfortable headroom
            // over the old 2000 plain-text cap.
            'meta.description_en' => ['nullable', 'string', 'max:20000'],
            'meta.description_ne' => ['nullable', 'string', 'max:20000'],
            'meta.success_message_en' => ['nullable', 'string', 'max:2000'],
            'meta.success_message_ne' => ['nullable', 'string', 'max:2000'],
            'meta.opens_at' => ['nullable', 'date'],
            'meta.closes_at' => ['nullable', 'date', 'after_or_equal:meta.opens_at'],
            'meta.max_submissions' => ['nullable', 'integer', 'min:1'],
            'meta.notify_emails_text' => [
                'nullable',
                'string',
                'max:2000',
                // Each comma/newline/semicolon-separated entry must be a valid
                // address — a bad one would silently break new-submission alerts.
                function (string $attribute, mixed $value, \Closure $fail): void {
                    foreach ($this->splitEmails((string) $value) as $email) {
                        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            $fail(__('":email" is not a valid email address.', ['email' => $email]));

                            return;
                        }
                    }
                },
            ],
            // Only the form's own phone-type fields may drive member linking.
            'meta.member_match_field_id' => ['nullable', Rule::in($phoneFieldIds)],
            // Optional 3:2 cover banner — same constraints as the ad-banner image.
            'bannerUpload' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
                new ApproximateAspectRatio(3 / 2),
            ],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    protected function fieldRules(): array
    {
        $isChoice = FieldType::hasOptions($this->field['type'] ?? '');
        $conditional = is_array($this->field['conditional_json'] ?? null) ? $this->field['conditional_json'] : [];
        $operator = $conditional['operator'] ?? 'filled';

        // Keys of OTHER fields on this form — the only valid condition sources.
        // The field being edited is excluded so a field can never depend on itself.
        $otherKeys = $this->formId
            ? FormField::query()
                ->where('form_id', $this->formId)
                ->when($this->editingFieldId, fn ($q) => $q->whereKeyNot($this->editingFieldId))
                ->pluck('key')
                ->all()
            : [];

        $koRules = $this->koActive ? [
            'field.label_ko' => ['nullable', 'string', 'max:200'],
            'field.placeholder_ko' => ['nullable', 'string', 'max:200'],
            'field.help_ko' => ['nullable', 'string', 'max:300'],
        ] : [];

        return $koRules + [
            'field.type' => ['required', Rule::in(FieldType::ALL)],
            'field.label_en' => ['required', 'string', 'max:200'],
            'field.label_ne' => ['nullable', 'string', 'max:200'],
            'field.placeholder_en' => ['nullable', 'string', 'max:200'],
            'field.placeholder_ne' => ['nullable', 'string', 'max:200'],
            'field.help_en' => ['nullable', 'string', 'max:300'],
            'field.help_ne' => ['nullable', 'string', 'max:300'],
            'field.is_required' => ['boolean'],
            'field.options_json' => $isChoice ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'field.options_json.*.value' => $isChoice ? ['required', 'string', 'max:160'] : ['nullable', 'string'],
            'field.options_json.*.label_en' => $isChoice ? ['required', 'string', 'max:200'] : ['nullable', 'string'],
            'field.options_json.*.label_ne' => ['nullable', 'string', 'max:200'],
            'field.validation_json.min' => ['nullable'],
            'field.validation_json.max' => ['nullable'],
            'field.validation_json.regex' => ['nullable', 'string', 'max:300'],
            'field.settings_json.max_kb' => ['nullable', 'integer', 'min:1'],
            'field.settings_json.multiple' => ['boolean'],
            'field.settings_json.aspect_ratio' => ['nullable', Rule::in(FieldType::ASPECT_RATIOS)],
            'field.settings_json.deepest_level' => ['nullable', Rule::in(['province', 'district', 'local_level'])],
            'field.settings_json.allowed_calendars' => ['nullable', 'array'],
            'field.settings_json.allowed_calendars.*' => ['string', Rule::in(CalendarSystem::ALL)],
            // Conditional visibility (single condition per field). An empty
            // source_key = "always show" (nulled on save). When present, the
            // source must be ANOTHER field's key on this form (never itself) —
            // the closure skips the membership check for the empty "always show"
            // case so it can't fail Rule::in on an empty string.
            'field.conditional_json.source_key' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail) use ($otherKeys): void {
                    if (filled($value) && ! in_array($value, $otherKeys, true)) {
                        $fail(__('The selected condition field is invalid.'));
                    }
                },
            ],
            'field.conditional_json.operator' => ['nullable', Rule::in(['filled', 'equals'])],
            // The compare value is required (and a string) only for `equals`, and
            // only when a source is actually selected.
            'field.conditional_json.value' => [
                Rule::requiredIf(
                    fn (): bool => filled($conditional['source_key'] ?? null) && $operator === 'equals'
                ),
                'nullable',
                'string',
                'max:160',
            ],
        ];
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function authorizeAbility(string $ability): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), $ability)) {
            abort(403);
        }
    }

    private function boundForm(): Form
    {
        $this->requireBoundForm();

        return Form::findOrFail($this->formId);
    }

    private function requireBoundForm(): void
    {
        if ($this->formId === null) {
            abort(404);
        }
    }

    private function loadMetaFrom(Form $form): void
    {
        $this->meta = [
            'title_en' => (string) $form->title_en,
            'title_ne' => (string) $form->title_ne,
            'title_ko' => (string) ($form->translations('title')['ko'] ?? ''),
            'description_en' => (string) $form->description_en,
            'description_ne' => (string) $form->description_ne,
            'description_ko' => (string) ($form->translations('description')['ko'] ?? ''),
            'success_message_en' => (string) $form->success_message_en,
            'success_message_ne' => (string) $form->success_message_ne,
            'success_message_ko' => (string) ($form->translations('success_message')['ko'] ?? ''),
            'opens_at' => $form->opens_at?->setTimezone('Asia/Kathmandu')->format('Y-m-d\TH:i') ?? '',
            'closes_at' => $form->closes_at?->setTimezone('Asia/Kathmandu')->format('Y-m-d\TH:i') ?? '',
            'max_submissions' => $form->max_submissions,
            'notify_emails_text' => implode(', ', $form->notify_emails ?? []),
            'member_match_field_id' => $form->member_match_field_id,
            'status' => $form->status,
        ];

        $this->existingBannerFileId = $form->banner_file_id;
        $this->bannerUpload = null;
    }

    /**
     * Preview URL for the banner control: the just-cropped local blob if there is
     * a pending upload, otherwise the saved file's public URL, otherwise null.
     */
    private function bannerPreviewUrl(): ?string
    {
        if ($this->bannerUpload instanceof TemporaryUploadedFile) {
            return $this->bannerUpload->temporaryUrl();
        }

        if ($this->existingBannerFileId) {
            $file = File::query()->find($this->existingBannerFileId);

            if ($file) {
                return Storage::disk($file->disk)->url($file->path);
            }
        }

        return null;
    }

    /**
     * Delete a banner file row + its bytes once nothing references it. The FK is
     * nullOnDelete, but no other model shares a form banner, so this is safe.
     */
    private function deleteBannerFile(?int $fileId): void
    {
        if (! $fileId) {
            return;
        }

        $file = File::query()->find($fileId);

        if (! $file) {
            return;
        }

        if (Storage::disk($file->disk)->exists($file->path)) {
            Storage::disk($file->disk)->delete($file->path);
        }

        $file->delete();
    }

    private function resetFieldBuffer(): void
    {
        $this->field = [
            'type' => FieldType::TEXT,
            'label_en' => '',
            'label_ne' => '',
            'label_ko' => '',
            'placeholder_en' => '',
            'placeholder_ne' => '',
            'placeholder_ko' => '',
            'help_en' => '',
            'help_ne' => '',
            'help_ko' => '',
            'is_required' => false,
            'options_json' => [],
            'validation_json' => $this->blankValidation(),
            'settings_json' => $this->blankSettings(),
            'conditional_json' => $this->blankConditional(),
        ];
    }

    /**
     * Empty conditional buffer. An empty `source_key` means "always show" — it is
     * nulled out on save so the persisted column stays null for unconditional fields.
     *
     * @return array<string, mixed>
     */
    private function blankConditional(): array
    {
        return ['source_key' => '', 'operator' => 'filled', 'value' => ''];
    }

    /** @return array<string, mixed> */
    private function blankValidation(): array
    {
        return ['min' => null, 'max' => null, 'regex' => ''];
    }

    /** @return array<string, mixed> */
    private function blankSettings(): array
    {
        return ['accept' => '', 'max_kb' => null, 'multiple' => false, 'deepest_level' => 'local_level', 'allowed_calendars' => [], 'aspect_ratio' => ''];
    }

    /**
     * Keep only the validation keys that carry a value.
     *
     * @param  array<string, mixed>  $validation
     * @return array<string, mixed>
     */
    private function compactValidation(array $validation): array
    {
        $out = [];
        foreach (['min', 'max', 'regex'] as $k) {
            $v = $validation[$k] ?? null;
            if ($v !== null && $v !== '') {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    /**
     * Keep only the settings relevant to the field's type.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function compactSettings(string $type, array $settings): array
    {
        if ($type === FieldType::FILE) {
            $accept = array_values(array_filter(array_map(
                'trim',
                explode(',', (string) ($settings['accept'] ?? '')),
            )));

            return array_filter([
                'accept' => $accept ?: null,
                'max_kb' => ($settings['max_kb'] ?? null) ? (int) $settings['max_kb'] : null,
                'multiple' => (bool) ($settings['multiple'] ?? false),
            ], fn ($v) => $v !== null && $v !== false && $v !== []);
        }

        if ($type === FieldType::LOCATION) {
            return ['deepest_level' => $settings['deepest_level'] ?? 'local_level'];
        }

        if ($type === FieldType::DATE) {
            $filtered = array_values(array_intersect(
                CalendarSystem::ALL,
                (array) ($settings['allowed_calendars'] ?? []),
            ));

            return $filtered !== [] ? ['allowed_calendars' => $filtered] : [];
        }

        // IMAGE keeps only its chosen aspect_ratio. Without this branch the
        // generic `return []` below would DROP the ratio (unknown-type default),
        // silently disabling the auto-crop the ratio configures.
        if ($type === FieldType::IMAGE) {
            return array_filter(
                ['aspect_ratio' => $settings['aspect_ratio'] ?? null],
                fn ($v) => $v !== null && $v !== '',
            );
        }

        return [];
    }

    /**
     * Normalize the conditional buffer into the stored shape (or null).
     *
     * No source selected ⇒ always-visible ⇒ null column. The `value` is only
     * carried for the `equals` operator; `filled` stores null so the shape stays
     * predictable for the server-side rule builder and the public JS engine.
     *
     * @param  array<string, mixed>  $conditional
     * @return array{source_key: string, operator: string, value: string|null}|null
     */
    private function compactConditional(array $conditional): ?array
    {
        $source = trim((string) ($conditional['source_key'] ?? ''));
        if ($source === '') {
            return null;
        }

        $operator = (string) ($conditional['operator'] ?? 'filled');
        if (! in_array($operator, ['filled', 'equals'], true)) {
            $operator = 'filled';
        }

        return [
            'source_key' => $source,
            'operator' => $operator,
            'value' => $operator === 'equals' ? (string) ($conditional['value'] ?? '') : null,
        ];
    }

    /**
     * A unique `forms.slug` derived from the (English) title. Pass the form's own
     * id as $excludeId on rename so an unchanged-slug re-derivation doesn't count
     * the form against itself and bump it to `-2` (mirrors
     * FundraiserCampaignService::generateSlug's self-exclusion).
     */
    private function uniqueSlug(string $title, ?int $excludeId = null): string
    {
        $base = Str::slug($title) ?: 'form';
        $slug = $base;
        $i = 1;

        while (
            Form::withTrashed()->where('slug', $slug)
                ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
                ->exists()
        ) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }

    /**
     * snake_case key derived from the label, unique within the form.
     */
    private function uniqueFieldKey(Form $form, string $label): string
    {
        $base = Str::snake(Str::slug($label, '_')) ?: 'field';
        $base = trim(preg_replace('/[^a-z0-9_]+/', '_', strtolower($base)), '_') ?: 'field';
        // A key must start with a letter (matches the snake_case convention).
        if (! preg_match('/^[a-z]/', $base)) {
            $base = 'field_'.$base;
        }

        $key = $base;
        $i = 1;
        while ($form->fields()->where('key', $key)->exists()) {
            $key = $base.'_'.(++$i);
        }

        return $key;
    }

    private function nextSortOrder(Form $form): int
    {
        $max = $form->fields()->max('sort_order');

        return $max === null ? 0 : ((int) $max) + 10;
    }

    private function nullable(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;

        return ($value === '' || $value === null) ? null : (string) $value;
    }

    /**
     * Build a `{en,ne,ko}` translation map for a field base from the modal
     * buffer. `label_en` is required (kept raw); `placeholder`/`help` en are
     * nullable. KO is read from the buffer only when active; otherwise the
     * existing field's KO value is preserved so toggling KO off never wipes it.
     *
     * @return array<string, ?string>
     */
    private function fieldTranslationMap(string $base, ?FormField $existing): array
    {
        $en = $this->field[$base.'_en'] ?? null;
        $en = $base === 'label' ? $en : $this->nullable($en);

        $ko = $this->koActive
            ? $this->nullable($this->field[$base.'_ko'] ?? null)
            : ($existing?->translations($base)['ko'] ?? null);

        return [
            'en' => $en,
            'ne' => $this->nullable($this->field[$base.'_ne'] ?? null),
            'ko' => $ko,
        ];
    }

    /**
     * Sanitize a rich-text (Trix) HTML body through the Purifier `richtext`
     * profile and null it out when empty. The profile (config/purifier.php)
     * whitelists headings/lists/links + <img src|alt|width|height> and strips
     * script/style/on* handlers, so inline images survive while XSS does not.
     * Purifier also normalizes truly-empty input to '' which we treat as null.
     */
    private function cleanRichText(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $clean = trim((string) Purifier::clean($value, 'richtext'));

        return $clean === '' ? null : $clean;
    }

    /**
     * Parse a tz-naive `datetime-local` string (entered in Asia/Kathmandu, the
     * org's wall-clock tz) and return it as a UTC Carbon for storage. app.timezone
     * is UTC, so a naive Carbon::parse would silently keep the Kathmandu wall time
     * as UTC and shift the schedule window by 5h45m (see feedback_datetime_local_kathmandu).
     */
    private function scheduleToUtc(mixed $value): ?Carbon
    {
        $value = is_string($value) ? trim($value) : $value;

        if ($value === '' || $value === null) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d\TH:i', $value, 'Asia/Kathmandu')->utc();
    }

    /**
     * Split a comma/newline/semicolon-separated address blob into trimmed,
     * non-empty parts. Shared by the validation rule and persistence so both
     * see the same set of addresses.
     *
     * @return array<int, string>
     */
    private function splitEmails(?string $text): array
    {
        if ($text === null || trim($text) === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            'trim',
            preg_split('/[,\n;]+/', $text) ?: [],
        )));
    }

    /**
     * The validated address list for persistence (validation has already
     * rejected any malformed entry, so every part here is a valid email).
     *
     * @return array<int, string>|null
     */
    private function parseEmails(?string $text): ?array
    {
        $emails = $this->splitEmails($text);

        return $emails ?: null;
    }
}
