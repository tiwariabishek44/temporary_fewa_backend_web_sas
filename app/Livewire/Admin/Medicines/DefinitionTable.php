<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Definition;
use App\Services\Medicines\DefinitionImportService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Medicines → Definitions — the admin surface for the DIMS terminology glossary.
 *
 * The glossary is the ONE bilingual thing in an otherwise English-only catalog
 * (see App\Models\Definition), and until this component it was IMPORT-ONLY:
 * DIMS seeded 16 English terms and there was no way for NCDA to write the Nepali
 * that the public /medicines/definitions page falls back away from. This is the
 * caller for a write surface that already existed.
 *
 * ── NO DELETE. THAT IS A FEATURE. ──
 *
 * Deactivate replaces it. The public page anchors terms by id, so deleting one
 * orphans every inbound link to it, and the row is not recoverable. There is no
 * delete() method here on purpose — not a hidden button, not a permission-gated
 * one. `is_active` + Definition::scopeActive() is the reversible equivalent, and
 * Definition::grouped() (the public read) honours it.
 *
 * ── THE WRITE PATH IS NOT NEGOTIABLE ──
 *
 * Every translatable write goes through DefinitionImportService::saveTranslations(),
 * never through the model. That method merges into the canonical JSON base rather
 * than replacing it, and — the part that matters here — routes each value through
 * Definition::isBlankTranslation(), which unlike trim() also catches U+00A0
 * (non-breaking space, routine from a Word/browser paste), U+3000 and U+200B.
 * Without it, a Nepali textarea holding only invisible characters saves as a REAL
 * translation: the page renders a blank-looking heading and isTranslatedInto('ne')
 * returns true, so the "translated" badge below would lie. The predicate is shared
 * with that badge precisely so the write and the read cannot drift.
 *
 * Its docblock reasons about "a Livewire form re-rendering immediately after
 * save", and refreshTranslatableSuffixes() exists to serve exactly that — this
 * component is the form it was written for.
 *
 * The SCALARS (`group`, `level`, `sort_order`, `is_active`) are structure, not
 * prose, and are not translatable — they are filled onto the model and persisted
 * by the same single save() that saveTranslations() performs. A term is not
 * active in English and inactive in Nepali.
 *
 * ── SELF-GUARDED ──
 *
 * mount() aborts on its own rather than trusting the caller (precedent 17a4e7f9,
 * feedback_never_widen_a_gate_blind). The route middleware admits ANY medicines.*
 * permission so a settings-only admin can reach their own tab, and the shell's
 * clamp does not run when this component is mounted from a new surface.
 */
class DefinitionTable extends Component
{
    use InteractsWithToasts;

    public const PERMISSION = 'medicines.manage';

    /** The term being edited; null when the form is closed, 0 when adding. */
    public ?int $editingId = null;

    public bool $showForm = false;

    public string $group = Definition::GROUP_LADDER;

    public ?int $level = null;

    public int $sortOrder = 0;

    public bool $isActive = true;

    public string $nameEn = '';

    public string $nameNe = '';

    public string $explanationEn = '';

    public string $explanationNe = '';

    public string $exampleEn = '';

    public string $exampleNe = '';

    public string $exampleExplainedEn = '';

    public string $exampleExplainedNe = '';

    /**
     * Independent gate — does NOT rely on the caller. See the class docblock.
     */
    public function mount(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), self::PERMISSION),
            403
        );
    }

    /**
     * Every write re-checks. mount() runs once per component lifetime, but each
     * subsequent action arrives as its own /livewire/update request — a
     * permission revoked mid-session must take effect on the next click, not at
     * the next full page load.
     */
    private function authorizeWrite(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), self::PERMISSION),
            403
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'group' => ['required', 'in:'.implode(',', Definition::GROUPS)],
            'level' => ['nullable', 'integer', 'min:1', 'max:5'],
            'sortOrder' => ['required', 'integer', 'min:0'],
            'isActive' => ['boolean'],

            // English is NOT NULL at the DB level for these two bases
            // (Definition::$translatableNotNull). Validating here turns what
            // would be a RuntimeException from the trait's save-time guard into
            // a field error the admin can actually act on.
            'nameEn' => ['required', 'string', 'max:160'],
            'explanationEn' => ['required', 'string'],

            // Nepali is optional BY DESIGN — the page falls back to English.
            'nameNe' => ['nullable', 'string', 'max:160'],
            'explanationNe' => ['nullable', 'string'],
            'exampleEn' => ['nullable', 'string'],
            'exampleNe' => ['nullable', 'string'],
            'exampleExplainedEn' => ['nullable', 'string'],
            'exampleExplainedNe' => ['nullable', 'string'],
        ];
    }

    public function addTerm(): void
    {
        $this->authorizeWrite();
        $this->resetForm();

        $this->editingId = 0;
        $this->showForm = true;

        // Land the new term at the end of its group rather than colliding on 0.
        $this->sortOrder = $this->nextSortOrderFor($this->group);
    }

    public function editTerm(int $id): void
    {
        $this->authorizeWrite();
        $this->resetValidation();

        $definition = Definition::query()->findOrFail($id);

        $this->editingId = $definition->id;
        $this->showForm = true;

        $this->group = $definition->group;
        $this->level = $definition->level;
        $this->sortOrder = $definition->sort_order;
        $this->isActive = $definition->is_active;

        // Read the RAW per-locale values, never localized*() — those fall back
        // to English, so an untranslated term would pre-fill the Nepali box with
        // the English text and the first save would store it as a genuine Nepali
        // translation. The badge would then read "translated" over English prose.
        $this->nameEn = (string) ($definition->translations('name')['en'] ?? '');
        $this->nameNe = (string) ($definition->translations('name')['ne'] ?? '');
        $this->explanationEn = (string) ($definition->translations('explanation')['en'] ?? '');
        $this->explanationNe = (string) ($definition->translations('explanation')['ne'] ?? '');
        $this->exampleEn = (string) ($definition->translations('example')['en'] ?? '');
        $this->exampleNe = (string) ($definition->translations('example')['ne'] ?? '');
        $this->exampleExplainedEn = (string) ($definition->translations('example_explained')['en'] ?? '');
        $this->exampleExplainedNe = (string) ($definition->translations('example_explained')['ne'] ?? '');
    }

    public function save(DefinitionImportService $svc): void
    {
        $this->authorizeWrite();
        $this->validate();

        $definition = $this->editingId > 0
            ? Definition::query()->findOrFail($this->editingId)
            : new Definition;

        // Scalars are structure, not prose — they are not translatable, so they
        // are filled onto the model here and persisted by the single save()
        // that saveTranslations() performs below. On a NEW term this ordering is
        // load-bearing: the model must not be saved before its translations
        // exist, or HasTranslatableJson's NOT NULL guard rejects the insert.
        $definition->fill([
            'group' => $this->group,
            'level' => $this->group === Definition::GROUP_LADDER ? $this->level : null,
            'sort_order' => $this->sortOrder,
            'is_active' => $this->isActive,
        ]);

        // Blank detection lives in the service (Definition::isBlankTranslation),
        // NOT here — passing the raw strings through is what keeps a U+00A0-only
        // Nepali box from being stored as a real translation.
        $svc->saveTranslations($definition, [
            'name' => ['en' => $this->nameEn, 'ne' => $this->nameNe],
            'explanation' => ['en' => $this->explanationEn, 'ne' => $this->explanationNe],
            'example' => ['en' => $this->exampleEn, 'ne' => $this->exampleNe],
            'example_explained' => ['en' => $this->exampleExplainedEn, 'ne' => $this->exampleExplainedNe],
        ]);

        $this->closeForm();
        $this->toastSuccess(__('medicines.definitions_admin.saved'));
    }

    /**
     * Deactivate/reactivate — the ONLY removal affordance this component has.
     *
     * A scalar-only write, so it goes straight to the model: saveTranslations()
     * is the vector for TRANSLATIONS, and routing a boolean toggle through it
     * with an empty map would be cargo-culting, not safety.
     */
    public function toggleActive(int $id): void
    {
        $this->authorizeWrite();

        $definition = Definition::query()->findOrFail($id);
        $definition->is_active = ! $definition->is_active;
        $definition->save();

        $this->toastSuccess(__($definition->is_active
            ? 'medicines.definitions_admin.activated'
            : 'medicines.definitions_admin.deactivated'));
    }

    public function moveUp(int $id): void
    {
        $this->swapWithNeighbour($id, 'up');
    }

    public function moveDown(int $id): void
    {
        $this->swapWithNeighbour($id, 'down');
    }

    /**
     * Reorder WITHIN a group. Order is meaning here — the `ladder` group teaches
     * System → Subsystem → Therapeutic class → Generic → Brand, so a term that
     * jumped its group would teach the hierarchy wrong.
     *
     * Swaps `sort_order` with the adjacent term rather than renumbering the
     * group, which keeps the write to two rows. Ties on `sort_order` (every term
     * in a freshly seeded group can share 0) are broken by `id`, matching
     * scopeOrdered() — so the neighbour this finds is the one the admin sees
     * directly above/below.
     */
    private function swapWithNeighbour(int $id, string $direction): void
    {
        $this->authorizeWrite();

        $definition = Definition::query()->findOrFail($id);

        $neighbour = Definition::query()
            ->byGroup($definition->group)
            ->when(
                $direction === 'up',
                fn ($q) => $q
                    ->where(fn ($w) => $w
                        ->where('sort_order', '<', $definition->sort_order)
                        ->orWhere(fn ($t) => $t
                            ->where('sort_order', $definition->sort_order)
                            ->where('id', '<', $definition->id)))
                    ->orderByDesc('sort_order')
                    ->orderByDesc('id'),
                fn ($q) => $q
                    ->where(fn ($w) => $w
                        ->where('sort_order', '>', $definition->sort_order)
                        ->orWhere(fn ($t) => $t
                            ->where('sort_order', $definition->sort_order)
                            ->where('id', '>', $definition->id)))
                    ->orderBy('sort_order')
                    ->orderBy('id'),
            )
            ->first();

        if ($neighbour === null) {
            return;
        }

        // Equal sort_orders would make a straight swap a no-op (the id tiebreak
        // never moves), so give the pair distinct values instead.
        if ($neighbour->sort_order === $definition->sort_order) {
            $definition->sort_order = $direction === 'up'
                ? $definition->sort_order - 1
                : $definition->sort_order + 1;
            $definition->save();

            return;
        }

        [$definition->sort_order, $neighbour->sort_order] = [$neighbour->sort_order, $definition->sort_order];

        $definition->save();
        $neighbour->save();
    }

    public function closeForm(): void
    {
        $this->resetForm();
        $this->showForm = false;
    }

    private function resetForm(): void
    {
        $this->resetValidation();

        $this->editingId = null;
        $this->group = Definition::GROUP_LADDER;
        $this->level = null;
        $this->sortOrder = 0;
        $this->isActive = true;
        $this->nameEn = '';
        $this->nameNe = '';
        $this->explanationEn = '';
        $this->explanationNe = '';
        $this->exampleEn = '';
        $this->exampleNe = '';
        $this->exampleExplainedEn = '';
        $this->exampleExplainedNe = '';
    }

    private function nextSortOrderFor(string $group): int
    {
        return (int) Definition::query()->byGroup($group)->max('sort_order') + 1;
    }

    public function render(): View
    {
        // Deliberately NOT scopeActive() — an admin must see, edit and
        // re-activate the terms they have hidden. Only the public read filters.
        $groups = collect(Definition::GROUPS)->mapWithKeys(fn (string $group): array => [
            $group => Definition::query()->byGroup($group)->ordered()->get(),
        ]);

        return view('livewire.admin.medicines.definition-table', [
            'groups' => $groups,
        ])->layout('layouts.dashboard');
    }
}
