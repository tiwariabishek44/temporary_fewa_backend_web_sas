@props([
    'shareScope' => null,
    'shareTargets' => [],
    'isMasterAdmin' => true,
    'scopeOptions' => [],
    'targetOptions' => [],
])

{{--
    Sub-Orgs SP1 Phase A (Task 11): shared per-item share-scope control for
    the News/Notice admin forms. Bound directly to the hosting Livewire
    component's `shareScope` / `shareTargets` public properties (both forms
    use these exact names) -- NOT parameterized via prop-forwarded
    wire:model, since that would require forwarding two different bindings
    through one component tag.

    `scopeOptions` is the [value => label] map the CALLER already narrowed by
    admin type (master vs suborg) + SubOrgSharingPolicy gating (see
    NewsForm::shareScopeOptions() / NoticeForm::shareScopeOptions()) -- this
    component only renders whatever it's given, it does not re-derive the
    gating itself.

    `wire:model.live` on the scope select (unlike the plain `wire:model` used
    elsewhere in these forms) is required here because this field controls a
    dependent conditional block (the targets multiselect below) that must
    react immediately, not just on the form's next save round-trip.

    Uses the literal share_scope string values ('master_selected',
    'suborg_shared') rather than a model's SHARE_SCOPE_* constants -- this
    component isn't tied to News or Notice specifically, and PHP forbids
    referencing SharesContent's trait constants via the trait name (see
    ContentSharingGate's docblock for the same note). Keep in sync with
    App\Support\SubOrgs\SharesContent.
--}}
<div class="space-y-4 border border-border bg-surface p-4">
    <div>
        <h2 class="text-sm font-semibold text-text">{{ __('suborgs.share_scope.heading') }}</h2>
        <p class="mt-1 text-[11px] text-text-muted">
            {{ $isMasterAdmin ? __('suborgs.share_scope.master_hint') : __('suborgs.share_scope.suborg_hint') }}
        </p>
    </div>

    <div>
        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
            {{ __('suborgs.share_scope.label') }}
        </label>
        <x-admin.select wire:model.live="shareScope" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            @foreach ($scopeOptions as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-admin.select>
        @error('shareScope') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
    </div>

    @if (in_array($shareScope, ['master_selected', 'suborg_shared'], true))
        <div>
            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('suborgs.share_scope.targets_label') }}
            </label>
            <x-admin.multiselect wire:model="shareTargets" class="mt-1 h-28 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @foreach ($targetOptions as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </x-admin.multiselect>
            <p class="mt-1 text-[11px] text-text-muted">{{ __('suborgs.share_scope.targets_help') }}</p>
            @error('shareTargets') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
            @error('shareTargets.*') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
        </div>
    @endif
</div>
