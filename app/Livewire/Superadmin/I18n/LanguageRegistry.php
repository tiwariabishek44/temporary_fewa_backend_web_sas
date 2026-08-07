<?php

declare(strict_types=1);

namespace App\Livewire\Superadmin\I18n;

use App\Models\Language;
use App\Models\Translation;
use App\Support\I18n\TranslationOverlay;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Superadmin: the central language registry (the `languages` table).
 *
 * Add a language, edit its code/name/native name, toggle active (respecting the
 * config('i18n.max_active_languages') cap), pick the single default (transactional
 * so exactly one is_default row survives), and reorder. Activating a reserved
 * slot is just editing its code + toggling it active — no schema change.
 *
 * Every mutation flushes the settings + overlay caches so a downstream flag-ON
 * request immediately sees the new supported-locale set.
 */
class LanguageRegistry extends Component
{
    public string $newCode = '';

    public string $newName = '';

    public string $newNativeName = '';

    public ?int $editingId = null;

    public string $editCode = '';

    public string $editName = '';

    public string $editNativeName = '';

    public function mount(): void
    {
        // Defense-in-depth: the route sits behind the `superadmin` guard, but
        // guard the component directly so it can never mount without a
        // superadmin identity (mirrors TerminologyManager).
        abort_unless(auth('superadmin')->check(), 403);
    }

    private function cap(): int
    {
        return max(1, (int) config('i18n.max_active_languages', 5));
    }

    private function activeCount(): int
    {
        return Language::query()->where('is_active', true)->count();
    }

    public function addLanguage(): void
    {
        $data = $this->validate([
            'newCode' => ['required', 'string', 'max:10', 'regex:/^[a-zA-Z][a-zA-Z0-9_-]*$/', Rule::unique('central.languages', 'code')],
            'newName' => ['required', 'string', 'max:100'],
            'newNativeName' => ['required', 'string', 'max:100'],
        ]);

        $nextSort = (int) (Language::query()->max('sort') ?? 0) + 1;

        Language::query()->create([
            'code' => strtolower($data['newCode']),
            'name' => $data['newName'],
            'native_name' => $data['newNativeName'],
            'is_active' => false,
            'is_default' => false,
            'sort' => $nextSort,
        ]);

        $this->reset('newCode', 'newName', 'newNativeName');
        $this->afterMutation();
        session()->flash('message', 'Language added (inactive). Activate it when its translations are ready.');
    }

    public function startEdit(int $id): void
    {
        $language = Language::query()->findOrFail($id);
        $this->editingId = $language->id;
        $this->editCode = (string) $language->code;
        $this->editName = (string) $language->name;
        $this->editNativeName = (string) $language->native_name;
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'editCode', 'editName', 'editNativeName');
    }

    public function saveEdit(): void
    {
        if ($this->editingId === null) {
            return;
        }

        $data = $this->validate([
            'editCode' => ['required', 'string', 'max:10', 'regex:/^[a-zA-Z][a-zA-Z0-9_-]*$/', Rule::unique('central.languages', 'code')->ignore($this->editingId)],
            'editName' => ['required', 'string', 'max:100'],
            'editNativeName' => ['required', 'string', 'max:100'],
        ]);

        $language = Language::query()->findOrFail($this->editingId);
        $newCode = strtolower($data['editCode']);
        $oldCode = strtolower((string) $language->code);

        // FIX 6: a `code` rename re-keys the locale. Renaming e.g. en→eng would
        // desync app.fallback_locale from the bundled lang/en files AND orphan
        // every master/tenant translation row still keyed by the old locale.
        // So the code is immutable once the language is the default or already
        // has stored master translations; name/native_name stay editable.
        if ($newCode !== $oldCode) {
            if ($language->is_default) {
                $this->addError('editCode', 'The default language code cannot be changed.');

                return;
            }

            $hasRows = Translation::query()->where('locale', $oldCode)->exists();
            if ($hasRows) {
                $this->addError('editCode', 'This language already has saved translations, so its code can no longer be changed. Clear its terminology first, or edit only the name.');

                return;
            }
        }

        Language::query()->whereKey($this->editingId)->update([
            'code' => $newCode,
            'name' => $data['editName'],
            'native_name' => $data['editNativeName'],
        ]);

        $this->cancelEdit();
        $this->afterMutation();
        session()->flash('message', 'Language updated.');
    }

    public function toggleActive(int $id): void
    {
        $cap = $this->cap();

        // FIX 1: check-then-write must be atomic, else two concurrent superadmin
        // actions can push active count past the cap, or race a default toggle
        // into an inactive-default state. Serialize by locking the target row
        // (and, for activation, the current active set) FOR UPDATE and
        // re-asserting every invariant inside the transaction.
        $result = DB::connection('central')->transaction(function () use ($id, $cap): string {
            $language = Language::query()->whereKey($id)->lockForUpdate()->first();

            if ($language === null) {
                return 'missing';
            }

            if ($language->is_active) {
                // Never leave the default deactivated / orphaned.
                if ($language->is_default) {
                    return 'is_default';
                }

                $language->update(['is_active' => false]);

                return 'deactivated:'.$language->code;
            }

            // Activating: re-count the active set under the same lock so a
            // concurrent activation can't slip past the cap.
            $activeCount = Language::query()->where('is_active', true)->lockForUpdate()->count();
            if ($activeCount >= $cap) {
                return 'capped:'.$language->code;
            }

            $language->update(['is_active' => true]);

            return 'activated:'.$language->code;
        });

        [$status, $code] = array_pad(explode(':', $result, 2), 2, '');

        switch ($status) {
            case 'is_default':
                session()->flash('message', 'Cannot deactivate the default language. Set another default first.');

                return;
            case 'capped':
                session()->flash('message', "Cannot activate '{$code}': the {$cap}-language cap is reached. Deactivate another first.");

                return;
            case 'deactivated':
                $this->afterMutation();
                session()->flash('message', "'{$code}' deactivated.");

                return;
            case 'activated':
                $this->afterMutation();
                session()->flash('message', "'{$code}' activated.");

                return;
            default: // 'missing'
                return;
        }
    }

    public function setDefault(int $id): void
    {
        // Transactional single-default invariant: lock the target row, re-assert
        // it is active, clear every other default, then set this one — all on
        // the central connection so a concurrent deactivate can't orphan it.
        $result = DB::connection('central')->transaction(function () use ($id): string {
            $language = Language::query()->whereKey($id)->lockForUpdate()->first();

            if ($language === null) {
                return 'missing';
            }

            if (! $language->is_active) {
                return 'inactive';
            }

            Language::query()->where('id', '!=', $language->id)->where('is_default', true)->update(['is_default' => false]);
            Language::query()->whereKey($language->id)->update(['is_default' => true]);

            return 'ok:'.$language->code;
        });

        [$status, $code] = array_pad(explode(':', $result, 2), 2, '');

        if ($status === 'inactive') {
            session()->flash('message', 'Only an active language can be the default.');

            return;
        }

        if ($status === 'ok') {
            $this->afterMutation();
            session()->flash('message', "'{$code}' is now the default language.");
        }
    }

    public function moveUp(int $id): void
    {
        $this->swapSort($id, 'up');
    }

    public function moveDown(int $id): void
    {
        $this->swapSort($id, 'down');
    }

    private function swapSort(int $id, string $direction): void
    {
        $current = Language::query()->findOrFail($id);

        $neighbor = Language::query()
            ->when($direction === 'up',
                fn ($q) => $q->where('sort', '<', $current->sort)->orderByDesc('sort'),
                fn ($q) => $q->where('sort', '>', $current->sort)->orderBy('sort'),
            )
            ->first();

        if ($neighbor === null) {
            return;
        }

        DB::connection('central')->transaction(function () use ($current, $neighbor): void {
            $currentSort = $current->sort;
            $current->update(['sort' => $neighbor->sort]);
            $neighbor->update(['sort' => $currentSort]);
        });

        $this->afterMutation();
    }

    /** Bust the settings locale cache and the overlay cache after any change. */
    private function afterMutation(): void
    {
        Settings::flushCache();
        TranslationOverlay::flush();

        // setDefault() moves `is_default` with a query-builder update(), which
        // fires no Eloquent model events — so the model's saved/deleted hooks
        // cannot see it. Flush explicitly, or this request would keep resolving
        // the pre-change default from the memo.
        Language::flushDefaultMemo();
    }

    public function render(): View
    {
        return view('livewire.superadmin.i18n.language-registry', [
            'languages' => Language::query()->orderBy('sort')->get(),
            'activeCount' => $this->activeCount(),
            'cap' => $this->cap(),
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Languages',
        ]);
    }
}
