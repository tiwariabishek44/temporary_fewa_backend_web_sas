<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Generic;
use App\Models\Indication;
use App\Models\Therapeutic;
use App\Services\Medicines\GenericService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;

class GenericForm extends Component
{
    use InteractsWithToasts;

    public ?int $genericId = null;

    /**
     * NOT a #[Validate] attribute — the uniqueness rule has to carry the
     * ignore-id of the record being edited, which is only known at runtime.
     * (And Livewire merges attribute rules OVER rules(), so an attribute here
     * would silently win and the guard would never run.) See rules().
     */
    public string $name = '';

    /**
     * The PRIMARY therapeutic class. Lives in the generic_therapeutic pivot now,
     * not on a column. A generic may carry several classes (DIMS gives 291 of
     * them 2-5); this select picks which one leads, and GenericService keeps the
     * rest attached.
     */
    #[Validate('nullable|integer|exists:therapeutics,id')]
    public ?int $therapeutic_id = null;

    /** @var array<int,string> names of the non-primary classes, shown read-only */
    public array $otherTherapeutics = [];

    #[Validate('nullable|string')]
    public ?string $description = null;

    #[Validate('nullable|string')]
    public ?string $adult_dose = null;

    #[Validate('nullable|string')]
    public ?string $child_dose = null;

    #[Validate('nullable|string')]
    public ?string $renal_dose = null;

    #[Validate('nullable|string')]
    public ?string $side_effects = null;

    #[Validate('nullable|string')]
    public ?string $precautions = null;

    #[Validate('nullable|string')]
    public ?string $administration = null;

    #[Validate('nullable|string')]
    public ?string $mode_of_action = null;

    public bool $is_active = true;

    /** @var array<int,string> indication_id => 'indication'|'contra_indication' */
    public array $selectedIndications = [];

    /**
     * Server-side filter for the indications tile list. There are ~1,654 active
     * indications, so render()ing all of them is unwieldy; this narrows the list
     * by name. Empty => the list is unfiltered (every active indication shows).
     * An ALREADY-selected indication always stays visible regardless of the term
     * so the admin never loses the row they need to un-select — see render().
     */
    public string $indicationSearch = '';

    /**
     * `generics.name` carries a UNIQUE index, so without this rule a duplicate
     * name fell straight through to MySQL and surfaced as an unhandled
     * QueryException → HTTP 500 (production, tenantncda, 2026-07-20: "Duplicate
     * entry 'test' for key 'generics.generics_name_unique'"). With 1,853 DIMS
     * generics loaded, typing an existing name is the common case, not an edge.
     *
     * ->withoutTrashed() is deliberate and pairs with GenericService::create():
     * a soft-deleted row keeps holding the name at the DB level but is invisible
     * in GenericTable, so blocking on it would point the admin at a record they
     * cannot see. Instead the service restores that row. This rule therefore
     * only speaks about names the admin can actually observe.
     */
    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('generics', 'name')
                    ->ignore($this->genericId)
                    ->withoutTrashed(),
            ],
        ];
    }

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
            $g = Generic::query()->with(['indications', 'therapeutics'])->findOrFail($id);
            $this->genericId = $g->id;
            $this->fill($g->only([
                'name', 'description',
                'adult_dose', 'child_dose', 'renal_dose',
                'side_effects', 'precautions', 'administration', 'mode_of_action',
                'is_active',
            ]));

            $primary = $g->therapeutics->firstWhere('pivot.is_primary', true);
            $this->therapeutic_id = $primary?->id;

            // Everything the single select cannot show — surfaced read-only so an
            // admin can see the classes their save is preserving.
            $this->otherTherapeutics = $g->therapeutics
                ->reject(fn ($t) => $t->id === $primary?->id)
                ->pluck('name')
                ->all();

            foreach ($g->indications as $ind) {
                $this->selectedIndications[$ind->id] = $ind->pivot->type;
            }
        }
    }

    public function toggleIndication(int $indicationId): void
    {
        if (isset($this->selectedIndications[$indicationId])) {
            unset($this->selectedIndications[$indicationId]);
        } else {
            $this->selectedIndications[$indicationId] = 'indication';
        }
    }

    public function setIndicationType(int $indicationId, string $type): void
    {
        if (! in_array($type, ['indication', 'contra_indication'], true)) {
            return;
        }

        if (isset($this->selectedIndications[$indicationId])) {
            $this->selectedIndications[$indicationId] = $type;
        }
    }

    /**
     * Pick a primary therapeutic class from the browseable tile list (the
     * companion to the search combobox above it). Clicking the already-selected
     * tile toggles the selection back to null.
     *
     * The id arrives from client-clickable Livewire state, so it is NEVER
     * trusted: an id that does not resolve to an ACTIVE therapeutic is ignored
     * outright (mirrors Combobox::select(), which refuses out-of-scope rows).
     * The combobox chip stays in sync because the Blade passes a :key derived
     * from $therapeutic_id — changing it here re-mounts the combobox, which then
     * re-derives its chip from the new value in mount().
     */
    public function selectTherapeutic(int $id): void
    {
        $isActive = Therapeutic::query()
            ->whereKey($id)
            ->where('is_active', true)
            ->exists();

        if (! $isActive) {
            return;
        }

        $this->therapeutic_id = $this->therapeutic_id === $id ? null : $id;
    }

    /**
     * Keep the browse tiles in sync when the selection is made through the
     * COMBOBOX instead of a tile.
     *
     * The combobox is a nested Livewire child bound via wire:model. Picking or
     * clearing in it updates $therapeutic_id through the modelable entanglement
     * CLIENT-side only — it never re-renders THIS parent, so the server-rendered
     * tile highlight (and the :key that drives the combobox re-mount) go stale
     * until some unrelated parent action fires. Listening for the combobox's own
     * `combobox-selected` event forces a parent round-trip, which repaints the
     * tiles to match the new value. save()'s exists rule remains the real
     * boundary, so trusting the event's value here is safe.
     */
    #[On('combobox-selected')]
    public function syncTherapeuticFromCombobox(?string $name = null, int|string|null $value = null): void
    {
        // Only THIS form's therapeutic combobox; ignore any other source's event.
        if ($name !== 'therapeutic_id') {
            return;
        }

        $this->therapeutic_id = ($value === null || $value === '') ? null : (int) $value;
    }

    public function save(GenericService $svc): void
    {
        $data = $this->validate();

        $indications = [];
        foreach ($this->selectedIndications as $id => $type) {
            $indications[] = ['id' => (int) $id, 'type' => $type];
        }

        if ($this->genericId) {
            $g = Generic::query()->findOrFail($this->genericId);
            $svc->update($g, array_merge($data, ['is_active' => $this->is_active]), $indications);
            $this->toastSuccess('Generic updated.');
        } else {
            $g = $svc->create(array_merge($data, ['is_active' => $this->is_active]), $indications);
            $this->genericId = $g->id;
            $this->toastSuccess('Generic created.');
        }

        // Land back on the generic LIST so the just-saved row is visible. The bare
        // admin.medicines.generics.index URL is shadowed by the tabbed host
        // `GET /admin/medicines/{tab?}` and clamps to the Generics → About overview,
        // so target the list sub-tab explicitly (same fix as PostSaveRedirectTest's
        // membership/payments cases — the generics form was the uncovered instance).
        $this->redirect(
            route('admin.medicines.index', ['tab' => 'generics', 'subTab' => 'generics']),
            navigate: true,
        );
    }

    public function render()
    {
        // Ids of already-selected indications, force-cast to int: array keys that
        // are numeric strings are already ints in PHP, but selectedIndications is
        // client-writable state, so normalise before it reaches the query.
        $selectedIds = array_values(array_map('intval', array_keys($this->selectedIndications)));

        $query = Indication::query()->where('is_active', true);

        $term = trim($this->indicationSearch);
        if ($term !== '') {
            // Escape LIKE wildcards so a literal % or _ typed by the admin does
            // not turn into a match-anything pattern.
            $escaped = addcslashes($term, '%_\\');

            $query->where(function ($q) use ($escaped, $selectedIds) {
                $q->where('name', 'like', '%'.$escaped.'%');

                // A selected indication must STAY VISIBLE even when it does not
                // match the current term, or the admin loses the ability to see
                // and un-select it.
                if ($selectedIds !== []) {
                    $q->orWhereIn('id', $selectedIds);
                }
            });
        }

        // Float already-selected rows to the top. Bound placeholders keep this
        // injection-safe regardless of what array_keys() yielded.
        if ($selectedIds !== []) {
            $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
            $query->orderByRaw("CASE WHEN id IN ($placeholders) THEN 0 ELSE 1 END", $selectedIds);
        }

        $indications = $query->orderBy('name')->get(['id', 'name']);

        return view('livewire.admin.medicines.generic-form', [
            'indications' => $indications,
            'therapeutics' => Therapeutic::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
        ])->layout('layouts.dashboard');
    }
}
