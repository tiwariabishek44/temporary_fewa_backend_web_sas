<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Services\Medicines\MedicineService;
use App\Support\Permissions\PermissionHelper;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Admin create/edit for a BRAND (`medicines`).
 *
 * `form_id` / `pack_size_id` retired here: a brand's unit and pack quantity now
 * live per-tier in `medicine_prices` (unit_id + qty). The tier-price editor is
 * Wave 2 — this form keeps the brand's own fields only, and a brand created
 * here is an admin record (status/source defaults handle that).
 */
class MedicineForm extends Component
{
    use InteractsWithToasts;

    public ?int $medicineId = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('required|string|max:100')]
    public ?string $strength = null;

    #[Validate('nullable|string')]
    public ?string $description = null;

    #[Validate('required|integer|exists:companies,id')]
    public ?int $company_id = null;

    #[Validate('required|integer|exists:generics,id')]
    public ?int $generic_id = null;

    public bool $is_active = true;

    public function mount(?int $id = null): void
    {
        // Independent gate — mirrors the sibling Table components. The route
        // middleware today keeps unpermitted admins out, but that does not run
        // when this full-page form is mounted from another surface, so it must
        // refuse on its own.
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'medicines.manage'),
            403
        );

        if ($id) {
            $m = Medicine::query()->findOrFail($id);
            $this->medicineId = $m->id;
            $this->fill($m->only([
                'name', 'strength', 'description',
                'company_id', 'generic_id',
                'is_active',
            ]));
        }
    }

    public function save(MedicineService $svc)
    {
        $data = $this->validate();

        if ($this->medicineId) {
            $m = Medicine::query()->findOrFail($this->medicineId);

            $svc->update($m, array_merge($data, [
                'is_active' => $this->is_active,
            ] + $this->statusPatch($m)));

            $this->toastSuccess('Medicine updated.');
        } else {
            $m = $svc->create(array_merge($data, [
                'is_active' => $this->is_active,
                'status' => $this->is_active ? Medicine::STATUS_PUBLISHED : Medicine::STATUS_DRAFT,
                'source' => Medicine::SOURCE_ADMIN,
            ]));

            $this->medicineId = $m->id;
            $this->toastSuccess('Medicine created.');
        }

        return $this->redirect(
            route('admin.medicines.index', ['tab' => 'medicines']),
            navigate: true,
        );
    }

    /**
     * Keep `status` in step with the Active checkbox for ADMIN-entered brands:
     * ticking Active on a completed draft must actually publish it, or
     * scopePublished() would keep it off the public site and the admin would
     * have "activated" nothing.
     *
     * MEMBER-contributed brands are left alone — their status belongs to the
     * moderation queue (MedicineSubmissionService), and quietly publishing a
     * pending submission from this form would bypass both the queue and its
     * audit trail.
     *
     * @return array<string, string>
     */
    private function statusPatch(Medicine $medicine): array
    {
        if ($medicine->isMemberContributed()) {
            return [];
        }

        return [
            'status' => $this->is_active ? Medicine::STATUS_PUBLISHED : Medicine::STATUS_DRAFT,
        ];
    }

    public function render()
    {
        return view('livewire.admin.medicines.medicine-form', [
            'companies' => Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'generics' => Generic::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ])->layout('layouts.dashboard');
    }
}
