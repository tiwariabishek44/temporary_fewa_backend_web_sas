<?php

namespace App\Livewire\Admin\Recall;

use App\Models\RecallNotice;
use App\Models\RecallReport;
use App\Services\Medicines\MedicineSearchService;
use App\Services\Recalls\RecallPublishService;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Form extends Component
{
    public ?RecallNotice $notice = null;

    public string $titleEn = '';

    public string $titleNe = '';

    public string $descriptionEn = '';

    public string $descriptionNe = '';

    public string $reasonEn = '';

    public string $reasonNe = '';

    // Layer B/C (dynamic i18n): the third language slot. The KO inputs only
    // render + validate when 'ko' is an ACTIVE language in the registry
    // (Settings::supportedLocales()); en/ne-only tenants are unaffected. Values
    // persist into the canonical `title`/`description`/`reason` JSON columns and
    // surface via the `*_ko` generated columns.
    public ?string $titleKo = null;

    public ?string $descriptionKo = null;

    public ?string $reasonKo = null;

    public bool $koActive = false;

    public array $items = [];

    public ?int $prefillReportId = null;

    // Medicine catalog typeahead picker
    public ?int $medicine_id = null;

    public string $medicineQuery = '';

    public array $medicineSuggestions = [];

    public function mount(?int $recall = null, ?int $prefill_report_id = null): void
    {
        $this->prefillReportId = $prefill_report_id;

        if ($recall !== null) {
            $notice = RecallNotice::findOrFail($recall);
            $this->notice = $notice;
            $this->titleEn = $notice->title_en;
            $this->titleNe = $notice->title_ne;
            $this->descriptionEn = $notice->description_en ?? '';
            $this->descriptionNe = $notice->description_ne ?? '';
            $this->reasonEn = $notice->reason_en ?? '';
            $this->reasonNe = $notice->reason_ne ?? '';
            $this->titleKo = $notice->title_ko;
            $this->descriptionKo = $notice->description_ko;
            $this->reasonKo = $notice->reason_ko;
            if ($notice->medicine_id !== null) {
                $this->medicine_id = $notice->medicine_id;
                $med = $notice->medicine;
                if ($med) {
                    $this->medicineQuery = trim($med->name.($med->strength ? ' '.$med->strength : ''));
                }
            }
            $this->items = $notice->items->map(fn ($i) => [
                'medicine_name' => $i->medicine_name,
                'batch_number' => $i->batch_number,
                'mfg_date' => $i->mfg_date->toDateString(),
                'exp_date' => $i->exp_date->toDateString(),
                'manufacturer_name' => $i->manufacturer_name,
                'item_reason' => $i->item_reason ?? '',
            ])->toArray();
        } else {
            if ($prefill_report_id && $report = RecallReport::find($prefill_report_id)) {
                $this->items = [[
                    'medicine_name' => $report->product_name,
                    'batch_number' => $report->batch_number,
                    'mfg_date' => '',
                    'exp_date' => '',
                    'manufacturer_name' => $report->vendor ?? '',
                    'item_reason' => '',
                ]];
            } else {
                $this->items = [$this->blankItem()];
            }
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    public function searchMedicines(MedicineSearchService $svc): void
    {
        $this->medicineSuggestions = $svc->search($this->medicineQuery)
            ->map(fn ($m) => [
                'id' => $m->id,
                'name' => $m->name,
                'strength' => $m->strength,
                'company' => $m->company?->name,
            ])->all();
    }

    public function selectMedicine(int $id, string $displayName): void
    {
        $this->medicine_id = $id;
        $this->medicineSuggestions = [];
        $this->medicineQuery = $displayName;
    }

    public function addItem(): void
    {
        $this->items[] = $this->blankItem();
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function saveDraft(): void
    {
        $this->checkPermission();
        $this->persist();

        $this->redirect(route('admin.recalls.index', ['tab' => 'notices']), navigate: true);
    }

    public function publishNow(RecallPublishService $service): void
    {
        $this->checkPermission();
        $notice = $this->persist();
        $service->publish($notice);

        if ($this->prefillReportId && $notice->items->isNotEmpty()) {
            RecallReport::where('id', $this->prefillReportId)->update([
                'recall_notice_id' => $notice->id,
                'recall_item_id' => $notice->items->first()->id,
            ]);
        }

        $this->redirect(route('admin.recalls.index', ['tab' => 'notices']), navigate: true);
    }

    private function checkPermission(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'recall.notices.manage'),
            403
        );
    }

    private function persist(): RecallNotice
    {
        $rules = [
            'titleEn' => 'required|string|max:255',
            'titleNe' => 'required|string|max:255',
            'descriptionEn' => 'nullable|string',
            'descriptionNe' => 'nullable|string',
            'reasonEn' => 'nullable|string|max:500',
            'reasonNe' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.medicine_name' => 'required|string|max:255',
            'items.*.batch_number' => 'required|string|max:100',
            'items.*.mfg_date' => 'required|date',
            'items.*.exp_date' => 'required|date|after:items.*.mfg_date',
            'items.*.manufacturer_name' => 'required|string|max:255',
            'items.*.item_reason' => 'nullable|string|max:500',
        ];

        // KO is always optional (only en is required); rules exist only when the
        // language is active so an inactive KO input can never fail validation.
        if ($this->koActive) {
            $rules['titleKo'] = 'nullable|string|max:255';
            $rules['descriptionKo'] = 'nullable|string';
            $rules['reasonKo'] = 'nullable|string|max:500';
        }

        $this->validate($rules);

        return DB::transaction(function () {
            $notice = $this->notice ?? new RecallNotice(['created_by_admin_id' => auth('admin')->id()]);

            // Layer B (dynamic i18n): write the canonical `{base}` JSON maps. The
            // `{base}_en`/`{base}_ne`/`{base}_ko` columns are STORED generated
            // (read-only) columns — writing them directly would error at the DB.
            // KO is only collected when active; otherwise the existing KO value
            // (if any) is preserved so toggling KO off never wipes translations.
            $titleKo = $this->koActive ? ($this->titleKo ?: null) : ($notice->translations('title')['ko'] ?? null);
            $descriptionKo = $this->koActive ? ($this->descriptionKo ?: null) : ($notice->translations('description')['ko'] ?? null);
            $reasonKo = $this->koActive ? ($this->reasonKo ?: null) : ($notice->translations('reason')['ko'] ?? null);

            $notice->fill([
                'medicine_id' => $this->medicine_id,
                'title' => ['en' => $this->titleEn, 'ne' => $this->titleNe, 'ko' => $titleKo],
                'description' => ['en' => $this->descriptionEn ?: null, 'ne' => $this->descriptionNe ?: null, 'ko' => $descriptionKo],
                'reason' => ['en' => $this->reasonEn ?: null, 'ne' => $this->reasonNe ?: null, 'ko' => $reasonKo],
            ]);
            $notice->save();
            $this->notice = $notice;

            if (! $notice->isPublished()) {
                $notice->items()->delete();
                foreach (array_values($this->items) as $idx => $row) {
                    $notice->items()->create([
                        'medicine_name' => $row['medicine_name'],
                        'batch_number' => $row['batch_number'],
                        'mfg_date' => $row['mfg_date'],
                        'exp_date' => $row['exp_date'],
                        'manufacturer_name' => $row['manufacturer_name'],
                        'item_reason' => $row['item_reason'] ?: null,
                        'order_index' => $idx,
                    ]);
                }
            }

            return $notice;
        });
    }

    private function blankItem(): array
    {
        return [
            'medicine_name' => '', 'batch_number' => '',
            'mfg_date' => '', 'exp_date' => '',
            'manufacturer_name' => '', 'item_reason' => '',
        ];
    }

    public function render()
    {
        $title = $this->notice
            ? __('recall.title_form_edit')
            : __('recall.title_form_new');

        return view('livewire.admin.recall.form')
            ->layout('layouts.dashboard', ['title' => $title]);
    }
}
