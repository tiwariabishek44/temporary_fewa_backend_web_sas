<?php

namespace App\Livewire\Admin\Legal;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\LegalCategory;
use App\Models\LegalDocument;
use App\Models\LegalDocumentAttachment;
use App\Support\Media\FileUploader;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Mews\Purifier\Facades\Purifier;

class LegalDocumentForm extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public ?LegalDocument $document = null;

    public ?int $legalCategoryId = null;

    public string $titleEn = '';

    public string $titleNe = '';

    public string $slug = '';

    public ?string $bodyEn = null;

    public ?string $bodyNe = null;

    // Layer B (dynamic i18n): KO slots. Rendered/validated only when 'ko' is an
    // ACTIVE registry language; values persist into the canonical title/body JSON
    // columns and surface via the `*_ko` generated columns.
    public ?string $titleKo = null;

    public ?string $bodyKo = null;

    public bool $koActive = false;

    public ?string $effectiveFrom = null;

    public ?TemporaryUploadedFile $newPdf = null;

    /**
     * @var array<int,array{id:?int,file_id:?int,name:string,caption_en:?string,caption_ne:?string,order_index:int}>
     */
    public array $existingAttachments = [];

    /**
     * @var array<int,array{file_id:int,name:string}>
     */
    public array $stagedAttachments = [];

    /**
     * @var array<int>
     */
    public array $removedAttachmentIds = [];

    public function mount(LegalDocument|int|null $document = null): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'legal.manage'), 403);

        if ($document instanceof LegalDocument) {
            $this->document = $document;
        } elseif (is_int($document)) {
            $this->document = LegalDocument::query()->findOrFail($document);
        }

        if ($this->document) {
            $this->legalCategoryId = $this->document->legal_category_id;
            $this->titleEn = $this->document->title_en;
            $this->titleNe = $this->document->title_ne;
            $this->slug = $this->document->slug;
            $this->bodyEn = $this->document->body_en;
            $this->bodyNe = $this->document->body_ne;
            $this->titleKo = $this->document->title_ko;
            $this->bodyKo = $this->document->body_ko;
            $this->effectiveFrom = $this->document->effective_from?->toDateString();

            $this->existingAttachments = $this->document->attachments()
                ->with('file')
                ->get()
                ->map(fn (LegalDocumentAttachment $a) => [
                    'id' => $a->id,
                    'file_id' => $a->file_id,
                    'name' => $a->file?->original_name ?? 'PDF',
                    'caption_en' => $a->caption_en,
                    'caption_ne' => $a->caption_ne,
                    'order_index' => $a->order_index,
                ])
                ->all();
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    protected function rules(): array
    {
        $id = $this->document?->id;

        $rules = [
            'legalCategoryId' => ['required', 'integer', Rule::exists('legal_categories', 'id')],
            'titleEn' => ['required', 'string', 'max:250'],
            'titleNe' => ['required', 'string', 'max:250'],
            'slug' => ['required', 'string', 'max:200', Rule::unique('legal_documents', 'slug')->ignore($id)],
            'bodyEn' => ['nullable', 'string'],
            'bodyNe' => ['nullable', 'string'],
            'effectiveFrom' => ['nullable', 'date'],
        ];

        // KO is always optional (only en/ne titles are required); rules exist only
        // when the language is active so an inactive KO input can never fail.
        if ($this->koActive) {
            $rules['titleKo'] = ['nullable', 'string', 'max:250'];
            $rules['bodyKo'] = ['nullable', 'string'];
        }

        return $rules;
    }

    public function addPdf(): void
    {
        $this->validate([
            'newPdf' => ['required', 'file', 'mimes:pdf', 'max:25600'], // 25 MB
        ]);

        $file = app(FileUploader::class)->store($this->newPdf, 'legal-document-pdfs');

        $this->stagedAttachments[] = [
            'file_id' => $file->id,
            'name' => $file->original_name ?? 'PDF',
        ];

        $this->reset('newPdf');
    }

    public function removeAttachment(int $id): void
    {
        $this->removedAttachmentIds[] = $id;
        $this->existingAttachments = array_values(array_filter(
            $this->existingAttachments,
            fn ($att) => $att['id'] !== $id,
        ));
    }

    public function saveDraft(): void
    {
        $this->persist(status: 'draft');
        $this->toastSuccess(__('legal.admin.toasts.document_saved'));

        if (Route::has('admin.legal.index')) {
            $this->redirect(route('admin.legal.index', ['tab' => 'documents']), navigate: true);
        }
    }

    public function savePublished(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'legal.publish'), 403);

        $this->persist(status: 'published');
        $this->toastSuccess(__('legal.admin.toasts.document_published'));

        if (Route::has('admin.legal.index')) {
            $this->redirect(route('admin.legal.index', ['tab' => 'documents']), navigate: true);
        }
    }

    private function persist(string $status): void
    {
        $data = $this->validate();

        // Layer B (dynamic i18n): write the canonical `title`/`body` JSON maps.
        // The `{base}_en`/`{base}_ne`/`{base}_ko` columns are STORED generated
        // (read-only). KO is only collected when active; otherwise the existing KO
        // value is preserved so toggling KO off never wipes translated content.
        $titleKo = $this->koActive ? ($data['titleKo'] ?? null) : ($this->document?->translations('title')['ko'] ?? null);
        $bodyKoRaw = $this->koActive ? ($data['bodyKo'] ?? null) : ($this->document?->translations('body')['ko'] ?? null);
        $bodyKo = $bodyKoRaw !== null && $bodyKoRaw !== '' ? Purifier::clean($bodyKoRaw, 'richtext') : $bodyKoRaw;

        $payload = [
            'legal_category_id' => $data['legalCategoryId'],
            'title' => ['en' => $data['titleEn'], 'ne' => $data['titleNe'], 'ko' => $titleKo],
            'slug' => $data['slug'],
            'body' => [
                'en' => $data['bodyEn'] !== null ? Purifier::clean($data['bodyEn'], 'richtext') : null,
                'ne' => $data['bodyNe'] !== null ? Purifier::clean($data['bodyNe'], 'richtext') : null,
                'ko' => $bodyKo,
            ],
            'effective_from' => $data['effectiveFrom'] ?: null,
            'status' => $status,
        ];

        if ($status === 'published' && ($this->document === null || $this->document->published_at === null)) {
            $payload['published_at'] = now();
        }

        if ($this->document) {
            $this->document->fill($payload)->save();
        } else {
            $this->document = LegalDocument::query()->create($payload);
        }

        // Persist staged uploads as new attachments.
        foreach ($this->stagedAttachments as $i => $staged) {
            $this->document->attachments()->create([
                'file_id' => $staged['file_id'],
                'order_index' => 100 + ($i * 10),
            ]);
        }
        $this->stagedAttachments = [];

        if (! empty($this->removedAttachmentIds)) {
            $toRemove = LegalDocumentAttachment::query()
                ->whereIn('id', $this->removedAttachmentIds)
                ->where('legal_document_id', $this->document->id)
                ->get();

            foreach ($toRemove as $att) {
                if ($att->file) {
                    Storage::disk($att->file->disk)->delete($att->file->path);
                    $att->file->delete();
                }
                $att->delete();
            }
            $this->removedAttachmentIds = [];
        }
    }

    public function render(): View
    {
        $isEdit = $this->document !== null;
        $heading = $isEdit
            ? __('legal.admin.document_edit_title')
            : __('legal.admin.document_create_title');

        return view('livewire.admin.legal.legal-document-form', [
            'categories' => LegalCategory::query()->active()->ordered()->get(),
            'isEdit' => $isEdit,
            'heading' => $heading,
        ])->layout('layouts.dashboard', ['title' => $heading]);
    }
}
