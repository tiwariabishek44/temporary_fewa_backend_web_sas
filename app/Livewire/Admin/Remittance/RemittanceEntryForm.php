<?php

namespace App\Livewire\Admin\Remittance;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\RemittanceEntry;
use App\Models\RemittanceFieldDefinition;
use App\Services\Remittance\RemittanceService;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class RemittanceEntryForm extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    /** @var array<string, mixed> */
    public array $custom_fields = [];

    public bool $is_active = true;

    /**
     * Pending image uploads keyed by image-field key. A TemporaryUploadedFile
     * lives here only between selection and save; on save it is moved to the
     * public disk and its path written into $custom_fields.
     *
     * @var array<string, mixed>
     */
    public array $pendingImages = [];

    #[Locked]
    public ?int $entryId = null;

    public function mount(?int $entryId = null): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'remittance.manage')) {
            abort(403);
        }

        $calendarConfig = DateFieldCalendarConfig::fromSettings();
        $definitions = $this->definitions();

        if ($entryId !== null) {
            $model = RemittanceEntry::find($entryId);
            if ($model === null) {
                abort(404);
            }
            $this->entryId = $model->id;
            $this->is_active = (bool) $model->is_active;

            $stored = $model->custom_fields ?? [];

            // Transform stored date values into the structured Livewire buffer shape.
            foreach ($definitions as $def) {
                if ($def->type !== 'date') {
                    continue;
                }
                $bsKey = $def->key.'__bs';
                $bs = $stored[$bsKey] ?? null;
                $stored[$def->key] = [
                    'calendar' => $bs !== null ? 'bs' : 'ad',
                    'date' => is_string($stored[$def->key] ?? null) ? $stored[$def->key] : '',
                    'bs' => is_array($bs) ? $bs : ['y' => '', 'm' => '', 'd' => ''],
                ];
                unset($stored[$bsKey]);
            }

            $this->custom_fields = $stored;
        } else {
            $fields = [];
            foreach ($definitions as $def) {
                if ($def->type === 'date') {
                    $fields[$def->key] = [
                        'calendar' => $calendarConfig->defaultCalendar,
                        'date' => '',
                        'bs' => ['y' => '', 'm' => '', 'd' => ''],
                    ];
                }
            }
            $this->custom_fields = $fields;
        }
    }

    public function save(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'remittance.manage')) {
            abort(403);
        }

        $rules = app(RemittanceService::class)->entryRules();

        $existing = $this->entryId !== null ? RemittanceEntry::find($this->entryId) : null;

        // Validate the raw image uploads separately from the stored path strings.
        foreach ($this->definitions() as $def) {
            if ($def->type === 'image') {
                // A required image must have an upload UNLESS the entry already has
                // a stored path (edit where the image was set before) — then the
                // existing file satisfies "required" and a new upload is optional.
                $hasStoredPath = is_string($existing?->custom_fields[$def->key] ?? null)
                    && ($existing->custom_fields[$def->key] !== '');
                $rules["pendingImages.{$def->key}"] = $def->required && ! $hasStoredPath
                    ? ['required', 'image', 'max:2048']
                    : ['nullable', 'image', 'max:2048'];
                // The custom_fields.{key} string rule is for the stored path; the
                // upload is the source of truth, so the path itself stays nullable
                // (it is written after save from the moved upload).
                $rules["custom_fields.{$def->key}"] = ['nullable', 'string', 'max:500'];
            }
        }

        $this->validate($rules);

        // Persist the non-image fields first so we have an id for the image dir.
        $entry = app(RemittanceService::class)->saveEntry([
            'custom_fields' => $this->customFieldsForSave($existing),
            'is_active' => $this->is_active,
        ], $existing);

        // Now process any pending image uploads (needs $entry->id for the path).
        $imagePaths = $this->storePendingImages($entry, $existing);
        if ($imagePaths !== []) {
            $merged = ($entry->custom_fields ?? []);
            foreach ($imagePaths as $key => $path) {
                $merged[$key] = $path;
            }
            $entry->custom_fields = $merged;
            $entry->save();
        }

        $this->toastSuccess(__('remittance.entry_saved'));

        $this->redirect(route('admin.remittance.entries'), navigate: true);
    }

    public function delete(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'remittance.manage')) {
            abort(403);
        }

        if ($this->entryId === null) {
            return;
        }

        $model = RemittanceEntry::find($this->entryId);
        if ($model === null) {
            return;
        }

        Storage::disk('public')->deleteDirectory("remittance-providers/{$model->id}");
        $model->delete();

        $this->toastSuccess(__('remittance.entry_deleted'));

        $this->redirect(route('admin.remittance.entries'), navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.remittance.remittance-entry-form', [
            'definitions' => $this->definitions(),
            'calendarConfig' => DateFieldCalendarConfig::fromSettings(),
        ])->layout('layouts.dashboard');
    }

    /** @return \Illuminate\Support\Collection<int, RemittanceFieldDefinition> */
    private function definitions()
    {
        return RemittanceFieldDefinition::query()
            ->where('scope', 'entry')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * The custom_fields payload to persist, with image keys carried over from
     * the existing record (the actual upload move happens after save). This
     * ensures an edit WITHOUT a new upload preserves the stored image path.
     *
     * @return array<string, mixed>
     */
    private function customFieldsForSave(?RemittanceEntry $existing): array
    {
        $cf = $this->custom_fields;

        foreach ($this->definitions() as $def) {
            if ($def->type !== 'image') {
                continue;
            }
            // Preserve the previously-stored path (saveEntry coerces it as a
            // string). A fresh upload overwrites this after save().
            $cf[$def->key] = $existing?->custom_fields[$def->key] ?? ($cf[$def->key] ?? null);
        }

        return $cf;
    }

    /**
     * Move any pending image uploads to the public disk, deleting the old file
     * first. Returns [fieldKey => storedPath] for fields that got a new upload.
     *
     * @return array<string, string>
     */
    private function storePendingImages(RemittanceEntry $entry, ?RemittanceEntry $existing): array
    {
        $stored = [];

        foreach ($this->definitions() as $def) {
            if ($def->type !== 'image') {
                continue;
            }
            $upload = $this->pendingImages[$def->key] ?? null;
            if (! $upload instanceof UploadedFile) {
                continue;
            }

            // Delete the previously-stored image, if any, before writing the new one.
            $old = $existing?->custom_fields[$def->key] ?? null;
            if (is_string($old) && $old !== '') {
                Storage::disk('public')->delete($old);
            }

            // Derive the extension from the file's real content (MIME-guessed),
            // not the attacker-controllable client filename.
            $ext = strtolower($upload->guessExtension() ?: 'jpg');
            $stored[$def->key] = $upload->storeAs(
                "remittance-providers/{$entry->id}",
                "{$def->key}.{$ext}",
                'public',
            );
        }

        return $stored;
    }
}
