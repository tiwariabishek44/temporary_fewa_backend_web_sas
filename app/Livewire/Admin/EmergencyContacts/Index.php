<?php

namespace App\Livewire\Admin\EmergencyContacts;

use App\Models\EmergencyContact;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\View\View;
use Livewire\Component;

class Index extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $title_en = '';

    public string $title_ne = '';

    public string $phone = '';

    public bool $is_active = true;

    // Layer B/C (dynamic i18n): the third language slot, only rendered +
    // validated when 'ko' is active in the registry (Settings::supportedLocales()).
    // Persists into the canonical `title` JSON column and surfaces via the
    // `title_ko` generated column. KO is optional.
    public ?string $title_ko = null;

    public bool $koActive = false;

    public function mount(): void
    {
        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    public function render(): View
    {
        $rows = EmergencyContact::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('livewire.admin.emergency-contacts.index', ['rows' => $rows])
            ->layout('layouts.dashboard', ['title' => 'Emergency Contacts']);
    }

    public function startCreate(): void
    {
        $this->authorizeAction('create');
        $this->reset(['editingId', 'title_en', 'title_ne', 'title_ko', 'phone', 'is_active']);
        $this->is_active = true;
        $this->showForm = true;
    }

    public function startEdit(int $id): void
    {
        $this->authorizeAction('update');
        try {
            $row = EmergencyContact::query()->findOrFail($id);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        $this->editingId = $row->id;
        $this->title_en = $row->title_en;
        $this->title_ne = $row->title_ne;
        $this->title_ko = $row->translations('title')['ko'] ?? null;
        $this->phone = $row->phone;
        $this->is_active = $row->is_active;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorizeAction($this->editingId ? 'update' : 'create');

        $rules = [
            'title_en' => ['required', 'string', 'max:120'],
            'title_ne' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^[+\d\s\-]{3,32}$/'],
            'is_active' => ['boolean'],
        ];

        // KO is always optional; rules exist only when the language is active.
        if ($this->koActive) {
            $rules['title_ko'] = ['nullable', 'string', 'max:120'];
        }

        $data = $this->validate($rules);

        $row = $this->editingId
            ? EmergencyContact::query()->findOrFail($this->editingId)
            : new EmergencyContact;

        // Layer B/C (dynamic i18n): write the canonical `title` JSON map instead
        // of the (now read-only generated) `_en`/`_ne`/`_ko` columns. KO is
        // preserved from the stored value when the language is inactive.
        $titleKo = $this->koActive
            ? ($data['title_ko'] ?? null)
            : ($row->translations('title')['ko'] ?? null);

        $row->title = ['en' => $this->title_en, 'ne' => $this->title_ne, 'ko' => $titleKo ?: null];
        $row->phone = $data['phone'];
        $row->is_active = $data['is_active'] ?? false;

        if (! $this->editingId) {
            $row->sort_order = (int) EmergencyContact::query()->max('sort_order') + 1;
        }

        $row->save();

        $this->showForm = false;
        $this->editingId = null;
    }

    public function delete(int $id): void
    {
        $this->authorizeAction('delete');
        EmergencyContact::query()->findOrFail($id)->delete();
    }

    public function toggleActive(int $id): void
    {
        $this->authorizeAction('update');
        $row = EmergencyContact::query()->findOrFail($id);
        $row->update(['is_active' => ! $row->is_active]);
    }

    /**
     * @param  array<int, int>  $orderedIds
     */
    public function reorder(array $orderedIds): void
    {
        $this->authorizeAction('reorder');
        foreach ($orderedIds as $position => $id) {
            EmergencyContact::query()->where('id', $id)->update(['sort_order' => $position + 1]);
        }
    }

    private function authorizeAction(string $verb): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), "emergency_contacts.$verb"),
            403
        );
    }
}
