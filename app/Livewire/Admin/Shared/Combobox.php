<?php

namespace App\Livewire\Admin\Shared;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Modelable;
use Livewire\Component;

/**
 * Shared searchable + creatable select (spec §8.2). Backs
 * <x-admin.combobox source="…" /> — do not @livewire() this directly; go
 * through the Blade component so the frozen signature stays the contract.
 *
 * Behaviour (generalised from the hand-rolled company picker in
 * QuickAddMedicine): type → debounced server search → dropdown → pick → chip,
 * plus an inline "＋ Create" that makes the missing lookup row without leaving
 * the form.
 *
 * The `source` prop is an ALIAS into config/combobox.php, never a model
 * class-string: Livewire props are client-tamperable, so an unlisted alias
 * aborts rather than letting the browser choose which table we query.
 *
 * Two ways for a parent to receive the selection:
 *   1. wire:model  — `<x-admin.combobox … wire-model="form.company_id" />`
 *      (the property below is #[Modelable]).
 *   2. event       — `combobox-selected` { name, value, label } is dispatched on
 *      every pick/create/clear, for parents that need a hook rather than a bind.
 *
 * Admin-only: every configured source carries a guard + permission, and the
 * component is gated on both for search AND create.
 */
class Combobox extends Component
{
    /** The selected primary key. Bound to the parent via `wire:model`. */
    #[Modelable]
    public int|string|null $value = null;

    /**
     * Everything below is set once, at mount, by the Blade component — never by
     * the browser. #[Locked] makes Livewire reject a client-side update instead
     * of trusting it, which is what stops `creatable` being tampered back ON or
     * `source` being pointed at another table.
     */
    /** Alias into config('combobox.sources'). */
    #[Locked]
    public string $source = '';

    /** Parent property path this combobox stands for; echoed back in the event payload. */
    #[Locked]
    public string $name = '';

    #[Locked]
    public string $placeholder = '';

    /** Parent may switch the inline create affordance off even for a creatable source. */
    #[Locked]
    public bool $creatable = true;

    #[Locked]
    public bool $disabled = false;

    /** Free-text search term. */
    public string $search = '';

    public bool $showCreate = false;

    public string $newLabel = '';

    /** Label of the currently selected row (the chip's text). */
    public ?string $selectedLabel = null;

    public function mount(
        string $source,
        int|string|null $selected = null,
        string $name = '',
        string $placeholder = '',
        bool $creatable = true,
        bool $disabled = false,
    ): void {
        $this->source = $source;
        $this->name = $name;
        $this->placeholder = $placeholder;
        $this->creatable = $creatable;
        $this->disabled = $disabled;

        // Guard the alias before anything touches the DB.
        $this->config();

        // When the parent binds with wire:model, #[Modelable] has already
        // seeded $value (attribute hooks run before mount) — don't clobber it.
        if ($this->value === null && $selected !== null && $selected !== '') {
            $this->value = $selected;
        }

        // UNSCOPED on purpose (displayLabelFor(), not labelFor()): this is the
        // value the record ALREADY carries — an existing FK the parent bound
        // in, or a bookmarked/legacy `?therapeutic=<id>`-style URL — not a new
        // pick. See displayLabelFor()'s docblock for why `scope` must not
        // apply here.
        $this->selectedLabel = $this->displayLabelFor($this->value);
    }

    /**
     * `$value` is #[Modelable], so it MUST stay client-writable — which means a
     * browser can hand it any id, including one this source's scope deliberately
     * hides (an inactive company). select() refuses those; this makes the raw
     * property update behave the same way, so the id the parent gets from
     * wire:model always came out of the source the parent asked for.
     *
     * NOT a substitute for validation in the parent — the parent's own property
     * is client-writable too. Its `exists:` rule is the real boundary.
     */
    public function updatedValue(): void
    {
        if ($this->value === null || $this->value === '') {
            $this->value = null;
            $this->selectedLabel = null;

            return;
        }

        $label = $this->labelFor($this->value);

        if ($label === null) {
            $this->value = null;
            $this->selectedLabel = null;

            return;
        }

        $this->selectedLabel = $label;
    }

    public function select(int|string $id): void
    {
        $label = $this->labelFor($id);

        if ($label === null) {
            // Not in this source (or filtered out by its scope) — ignore.
            return;
        }

        $this->value = $id;
        $this->selectedLabel = $label;
        $this->search = '';
        $this->showCreate = false;

        $this->dispatchSelected();
    }

    public function clear(): void
    {
        $this->value = null;
        $this->selectedLabel = null;
        $this->search = '';
        $this->showCreate = false;

        $this->dispatchSelected();
    }

    public function startCreate(): void
    {
        if (! $this->canCreate()) {
            return;
        }

        $this->showCreate = true;
        $this->newLabel = trim($this->search);
        $this->resetValidation();
    }

    public function cancelCreate(): void
    {
        $this->showCreate = false;
        $this->newLabel = '';
        $this->resetValidation();
    }

    public function create(): void
    {
        abort_unless($this->canCreate(), 403);

        $this->validate([
            'newLabel' => ['required', 'string', 'max:255'],
        ]);

        $config = $this->config();
        $labelColumn = $config['label_column'];

        $attributes = array_merge(
            $config['create']['attributes'] ?? [],
            [$labelColumn => trim($this->newLabel)],
        );

        $service = $config['create']['service'] ?? null;

        /** @var Model $row */
        $row = $service !== null
            ? app($service)->create($attributes)
            : $config['model']::query()->create($attributes);

        $this->value = $row->getKey();
        $this->selectedLabel = (string) $row->{$labelColumn};
        $this->search = '';
        $this->newLabel = '';
        $this->showCreate = false;
        $this->resetValidation();

        $this->dispatchSelected();
    }

    public function render(): View
    {
        $config = $this->config();

        $options = collect();

        if ($this->value === null && $this->search !== '' && ! $this->disabled) {
            $escaped = addcslashes($this->search, '%_\\');

            $options = $this->baseQuery()
                ->where(function ($q) use ($config, $escaped) {
                    foreach ($config['search_columns'] as $i => $column) {
                        $i === 0
                            ? $q->where($column, 'like', '%'.$escaped.'%')
                            : $q->orWhere($column, 'like', '%'.$escaped.'%');
                    }
                })
                ->orderBy($config['order_by'])
                ->limit((int) ($config['limit'] ?? 15))
                ->get();
        }

        return view('livewire.admin.shared.combobox', [
            'options' => $options,
            'labelColumn' => $config['label_column'],
            'canCreate' => $this->canCreate(),
        ]);
    }

    /**
     * The source's config row. Aborts (404) when the alias is not registered —
     * `$source` arrives from client-visible Livewire state, so an unknown alias
     * is either a typo or tampering; never fall back to "some model".
     *
     * @return array<string, mixed>
     */
    private function config(): array
    {
        $config = config('combobox.sources.'.$this->source);

        abort_if(! is_array($config) || ! isset($config['model']), 404, 'Unknown combobox source.');

        abort_unless($this->authorized($config), 403);

        return array_merge([
            'label_column' => 'name',
            'search_columns' => ['name'],
            'scope' => [],
            'order_by' => 'name',
            'limit' => 15,
            'guard' => 'admin',
            'permission' => null,
            'create' => null,
        ], $config);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function authorized(array $config): bool
    {
        $permission = $config['permission'] ?? null;

        if ($permission === null) {
            return true;
        }

        $guard = $config['guard'] ?? 'admin';

        if ($guard === 'admin') {
            return PermissionHelper::adminCan(auth('admin')->user(), $permission);
        }

        // A non-admin (member-facing) source still carries a permission, and it
        // MUST be enforced — `source` and `permission` ride in client-tamperable
        // Livewire state, so a branch that only checked authentication would hand
        // any logged-in member a permission-less search+create on the first such
        // source. Non-admin users carry no RBAC table, so the ability is resolved
        // through the framework Gate (fail-closed: an unauthenticated actor or an
        // undefined ability is denied).
        $user = auth($guard)->user();

        return $user !== null && Gate::forUser($user)->allows($permission);
    }

    private function canCreate(): bool
    {
        return $this->creatable
            && ! $this->disabled
            && ($this->config()['create'] ?? null) !== null;
    }

    private function baseQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $config = $this->config();

        /** @var class-string<Model> $model */
        $model = $config['model'];

        $query = $model::query();

        foreach ($config['scope'] as $column => $value) {
            $query->where($column, $value);
        }

        return $query;
    }

    /**
     * SCOPED lookup — used for anything that represents a NEW pick or an
     * update arriving through the client-writable `$value` property:
     * select() (an explicit choice from the search results) and
     * updatedValue() (the anti-tamper guard on a raw `$value` write). Both
     * must keep enforcing `scope` (e.g. is_active) so an admin can never
     * newly select, nor smuggle in via a forged update, a row the source
     * deliberately hides.
     */
    private function labelFor(int|string|null $id): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }

        $config = $this->config();

        $row = $this->baseQuery()->whereKey($id)->first();

        return $row === null ? null : (string) $row->{$config['label_column']};
    }

    /**
     * UNSCOPED lookup — used ONLY at mount() to display a value the
     * component is already carrying (seeded from the parent's bound
     * property, e.g. an existing FK on the record being edited, or a
     * bookmarked/legacy `?therapeutic=<id>` URL). `scope` (e.g. is_active)
     * is a gate on what can be newly searched/selected, not on what may be
     * displayed — a row already assigned elsewhere and later toggled out of
     * scope (a therapeutic class made inactive after a generic was
     * classified under it) must still show its chip. The underlying id
     * stays in full effect on the parent (its FK / whereHas() filter is
     * untouched by this component either way), so hiding the label would
     * misrepresent the record as unset and leave the admin with no way to
     * see or clear what is actually selected.
     *
     * Deliberately bypasses baseQuery()'s `scope`, unlike labelFor() — every
     * other entry point (select(), updatedValue()) stays scoped, so this can
     * never be used to newly acquire an out-of-scope row, only to keep
     * displaying one that arrived already bound.
     */
    private function displayLabelFor(int|string|null $id): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }

        $config = $this->config();

        /** @var class-string<Model> $model */
        $model = $config['model'];

        $row = $model::query()->whereKey($id)->first();

        return $row === null ? null : (string) $row->{$config['label_column']};
    }

    private function dispatchSelected(): void
    {
        $this->dispatch(
            'combobox-selected',
            name: $this->name,
            value: $this->value,
            label: $this->selectedLabel,
        );
    }
}
