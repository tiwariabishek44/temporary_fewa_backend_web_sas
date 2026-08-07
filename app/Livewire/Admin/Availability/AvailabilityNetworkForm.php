<?php

namespace App\Livewire\Admin\Availability;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AvailabilityNetwork;
use App\Models\File;
use App\Support\Media\FileUploader;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class AvailabilityNetworkForm extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public ?int $networkId = null;

    public string $title_en = '';

    public ?string $title_ne = null;

    public ?string $description_en = null;

    public ?string $description_ne = null;

    // Layer B (dynamic i18n): the KO slot. Rendered/validated only when 'ko' is
    // an active registry language (Settings::supportedLocales()); values persist
    // into the canonical `title`/`description` JSON columns and surface via the
    // `*_ko` generated columns. Behaviour is unchanged for en/ne-only tenants.
    public ?string $title_ko = null;

    public ?string $description_ko = null;

    public bool $koActive = false;

    public string $status = 'draft';

    public string $business_source = 'business_listings';

    /** Freshly-cropped 3:2 cover banner awaiting persistence (Livewire temp upload). */
    public ?TemporaryUploadedFile $bannerUpload = null;

    /**
     * The already-saved banner File id, so the preview/keep logic survives morphs.
     * Locked so a tampered snapshot cannot retarget the File id that
     * deleteBannerFile()/removeBanner() reaps — set server-side only.
     */
    #[Locked]
    public ?int $existingBannerFileId = null;

    public function mount(?AvailabilityNetwork $network = null): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }

        if ($network && $network->exists) {
            $this->networkId = $network->id;
            $this->title_en = $network->title_en;
            $this->title_ne = $network->title_ne;
            $this->title_ko = $network->translations('title')['ko'] ?? null;
            $this->description_en = $network->description_en;
            $this->description_ne = $network->description_ne;
            $this->description_ko = $network->translations('description')['ko'] ?? null;
            $this->status = $network->status;
            $this->business_source = $network->business_source;
            $this->existingBannerFileId = $network->banner_file_id;
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    protected function rules(): array
    {
        $rules = [
            'title_en' => ['required', 'string', 'max:160'],
            'title_ne' => ['nullable', 'string', 'max:160'],
            'description_en' => ['nullable', 'string'],
            'description_ne' => ['nullable', 'string'],
            'status' => ['required', 'in:draft,published,closed'],
            // Optional 3:2 cover banner — same constraints as the form-builder banner.
            'bannerUpload' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
                new \App\Rules\ApproximateAspectRatio(3 / 2),
            ],
        ];

        // KO is always optional (only en is required); rules exist only when the
        // language is active so an inactive KO input can never fail validation.
        if ($this->koActive) {
            $rules['title_ko'] = ['nullable', 'string', 'max:160'];
            $rules['description_ko'] = ['nullable', 'string'];
        }

        return $rules;
    }

    public function save(): void
    {
        $this->persist();

        $this->toastSuccess(__('availability.network_saved'));

        $this->redirect(route('admin.availability.index'), navigate: true);
    }

    /**
     * Save-and-add-another: run the same validate + persist as save(), then
     * reset to a blank CREATE state and keep the admin on the form (no redirect).
     *
     * CRITICAL: persist() sets $this->networkId after the first create, so a
     * follow-up save() would UPDATE that same row. Resetting networkId (plus the
     * title/description buffers, status='draft' and the business_source default)
     * back to their declared defaults guarantees the next save() creates a NEW
     * network instead.
     */
    public function saveAndNew(): void
    {
        $this->persist();

        $this->toastSuccess(__('availability.network_saved'));

        $this->reset([
            'networkId',
            'title_en',
            'title_ne',
            'title_ko',
            'description_en',
            'description_ne',
            'description_ko',
            'status',
            'business_source',
            'bannerUpload',
            'existingBannerFileId',
        ]);
        $this->resetValidation();
    }

    public function delete(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }

        if ($this->networkId === null) {
            return;
        }

        $network = AvailabilityNetwork::find($this->networkId);
        if ($network === null) {
            return;
        }

        $network->delete();

        $this->toastSuccess(__('availability.network_deleted'));

        $this->redirect(route('admin.availability.index'), navigate: true);
    }

    /**
     * Clear the cover banner: drop a pending upload, and (when a network is
     * bound) detach + delete the persisted file. Re-checks the manage permission
     * because each Livewire action is a fresh request that does not re-run mount().
     */
    public function removeBanner(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }

        $this->bannerUpload = null;

        $previousFileId = $this->existingBannerFileId;
        $this->existingBannerFileId = null;

        if ($this->networkId !== null) {
            $network = AvailabilityNetwork::findOrFail($this->networkId);
            $network->update(['banner_file_id' => null]);
        }

        if ($previousFileId) {
            $this->deleteBannerFile($previousFileId);
        }

        $this->toastSuccess(__('availability.banner_removed'));
    }

    /**
     * Shared validate + persist for save()/saveAndNew(). Re-checks the manage
     * permission because each Livewire action is a fresh request that does not
     * re-run mount().
     */
    private function persist(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }

        $data = $this->validate();

        if ($this->networkId === null) {
            $network = new AvailabilityNetwork;
            $network->slug = AvailabilityNetwork::uniqueSlug($this->title_en);
            $network->created_by = auth('admin')->id();
        } else {
            $network = AvailabilityNetwork::findOrFail($this->networkId);

            // Keep the public URL in step with the title. The slug is derived from
            // title_en, but was previously frozen at create time — so a network
            // created as "Untitled Network" stayed at /availability/untitled-network
            // forever after a rename, with no slug field in the UI to correct it.
            // Regenerate only when the English title actually changes (so editing
            // just the description/status never churns the URL), and pass the row's
            // own id to uniqueSlug() so it doesn't collide with its current slug.
            if ($network->title_en !== $data['title_en']) {
                $network->slug = AvailabilityNetwork::uniqueSlug($data['title_en'], $network->id);
            }
        }

        // Layer B (dynamic i18n): write the canonical `{base}` JSON maps. The
        // `{base}_en`/`{base}_ne`/`{base}_ko` columns are STORED generated
        // (read-only). KO is collected only when active; otherwise the existing
        // KO value is preserved so toggling KO off never wipes it.
        $titleKo = $this->koActive ? ($data['title_ko'] ?? null) : ($network->translations('title')['ko'] ?? null);
        $descriptionKo = $this->koActive ? ($data['description_ko'] ?? null) : ($network->translations('description')['ko'] ?? null);

        $network->fill([
            'title' => ['en' => $data['title_en'], 'ne' => $data['title_ne'], 'ko' => $titleKo],
            'description' => ['en' => $data['description_en'], 'ne' => $data['description_ne'], 'ko' => $descriptionKo],
            'status' => $data['status'],
            // The form question was removed; persist the property as a server-side
            // constant so the (still-functional) column + BusinessSourceResolver
            // keep working. `bannerUpload` is not in $data — it never round-trips
            // through the model fill.
            'business_source' => $this->business_source,
        ]);

        // Optional 3:2 cover banner. Persist-then-cleanup (mirrors FormBuilder):
        // set the new file id, save FIRST, and only reap the previous file once
        // the save has succeeded — so a failed save never orphans the new File nor
        // strands the old banner.
        $previousBannerFileId = null;
        $newBannerFile = null;

        if ($this->bannerUpload instanceof TemporaryUploadedFile) {
            $previousBannerFileId = $this->existingBannerFileId;

            /** @var File $newBannerFile */
            $newBannerFile = app(FileUploader::class)->store($this->bannerUpload, collection: 'availability-banners');
            $network->banner_file_id = $newBannerFile->id;
        }

        $network->save();

        // Save succeeded: advance the tracked id and drop the pending upload, then
        // reap the now-unreferenced previous banner file (bytes + row).
        if ($newBannerFile !== null) {
            $this->existingBannerFileId = $newBannerFile->id;
            $this->bannerUpload = null;

            if ($previousBannerFileId && $previousBannerFileId !== $newBannerFile->id) {
                $this->deleteBannerFile($previousBannerFileId);
            }
        }

        $this->networkId = $network->id;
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
     * nullOnDelete, but no other model shares a network banner, so this is safe.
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

    public function render(): View
    {
        return view('livewire.admin.availability.availability-network-form', [
            'bannerPreviewUrl' => $this->bannerPreviewUrl(),
        ])->layout('layouts.dashboard');
    }
}
