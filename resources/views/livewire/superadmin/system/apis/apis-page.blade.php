<div class="flex h-[calc(100vh-65px-3rem)] flex-col overflow-hidden rounded-lg border border-gray-800 bg-gray-900">
    <h1 class="sr-only">API Tester</h1>

    {{-- Header strip: tenant picker + bearer-token pills + rotate --}}
    <header class="flex flex-shrink-0 flex-wrap items-center gap-3 border-b border-gray-800 bg-gray-950/80 px-4 py-2.5">
        {{-- Tenant picker --}}
        @if ($currentTenant)
            <div class="flex items-center gap-2"
                 x-data="{
                    confirmSwitch(event) {
                        const opt = event.target.options[event.target.selectedIndex];
                        const sandbox = opt.dataset.sandbox === '1';
                        if (! sandbox) {
                            const ok = confirm('Switch API Tester to ' + opt.dataset.name + ' (' + opt.dataset.domain + ')? This is a real tenant — Try-It runs will hit its live database.');
                            if (! ok) { event.target.value = '{{ $currentTenant->id }}'; return; }
                        }
                        $wire.setTenant(event.target.value);
                    }
                 }">
                <label for="api-tester-tenant" class="flex items-center gap-1 text-xs font-medium uppercase tracking-wide text-gray-500">
                    <i class="ph ph-buildings text-base text-brand-primary"></i>
                    Tenant
                </label>
                <select id="api-tester-tenant"
                        @change="confirmSwitch($event)"
                        class="rounded-md border border-gray-700 bg-gray-900 px-2 py-1 text-xs text-gray-100 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @foreach ($availableTenants as $t)
                        <option value="{{ $t->id }}"
                                data-name="{{ $t->name }}"
                                data-domain="{{ $t->domains->first()?->domain }}"
                                data-sandbox="{{ $t->is_system ? '1' : '0' }}"
                                @selected($t->id === $currentTenant->id)>
                            {{ $t->name }} — {{ $t->domains->first()?->domain }}{{ $t->is_system ? ' · sandbox' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
        @else
            <div class="text-xs text-status-warning">
                <i class="ph ph-warning"></i>
                No tenants — provision one in Tenants → Create.
            </div>
        @endif

        <div class="flex items-center gap-2 text-xs font-medium uppercase tracking-wide text-gray-500">
            <i class="ph ph-key text-base text-status-warning"></i>
            Bearer tokens
        </div>

        <div class="flex flex-1 flex-wrap items-center gap-2">
            @forelse ($bearerTokens as $tok)
                <div class="group inline-flex items-center gap-1 rounded-full border border-gray-700 bg-gray-900 px-1 pr-1 pl-2 text-xs"
                     title="{{ $tok['username'] }}{{ $tok['last_rotated_at'] ? ' · rotated '.$tok['last_rotated_at']->diffForHumans() : '' }}">
                    @php
                        $colorMap = [
                            'Superadmin' => 'text-status-danger',
                            'Staff'      => 'text-sky-300',
                            'Member'     => 'text-status-success',
                        ];
                        $labelClass = $colorMap[$tok['label']] ?? 'text-gray-200';
                    @endphp
                    <span class="font-semibold {{ $labelClass }}">{{ $tok['label'] }}</span>
                    <x-copy-button :text="'Bearer '.$tok['token']" label="Copy bearer" :show-label="false" />
                </div>
            @empty
                @if ($currentTenant)
                    <span class="text-xs text-gray-500">
                        No credentials for {{ $currentTenant->name }}.
                        <button type="button"
                                wire:click="setTab('tokens')"
                                class="ml-1 rounded border border-brand-primary px-2 py-0.5 text-brand-primary hover:bg-brand-primary/20">
                            Seed tester users
                        </button>
                    </span>
                @endif
            @endforelse
        </div>

        <div class="flex items-center gap-1">
            @if ($bearerTokens->isNotEmpty())
                <button type="button"
                        wire:click="rotateFromHeader"
                        wire:loading.attr="disabled"
                        wire:target="rotateFromHeader"
                        wire:confirm="Rotate all tokens for {{ $targetDomain }}? Anyone holding the old tokens will need to re-copy."
                        class="inline-flex items-center gap-1 rounded-md border border-status-warning px-2 py-1 text-xs text-status-warning transition hover:bg-status-warning/10 disabled:opacity-50"
                        title="Rotate tokens">
                    <i class="ph ph-arrows-clockwise" wire:loading.remove wire:target="rotateFromHeader"></i>
                    <i class="ph ph-circle-notch animate-spin" wire:loading wire:target="rotateFromHeader"></i>
                </button>
                <button type="button"
                        wire:click="setTab('tokens')"
                        class="inline-flex items-center gap-1 rounded-md border border-gray-700 px-2 py-1 text-xs text-gray-300 transition hover:border-brand-primary hover:bg-brand-primary/10 hover:text-white">
                    <i class="ph ph-list"></i>
                    All tokens
                </button>
            @endif
        </div>
    </header>

    {{-- Main split: tree + workspace --}}
    <div class="flex flex-1 overflow-hidden">
        <aside class="w-[360px] flex-shrink-0 border-r border-gray-800 bg-gray-950">
            <livewire:superadmin.system.apis.endpoint-tree :selected-id="$endpointId" />
        </aside>

        <main class="flex-1 overflow-hidden">
            @if ($selectedEndpoint)
                <livewire:superadmin.system.apis.endpoint-workspace
                    :key="'ws-'.$selectedEndpoint->id"
                    :endpoint-id="$selectedEndpoint->id"
                    :tab="$tab" />
            @elseif ($tab === 'tokens')
                <div class="scrollbar-thin h-full overflow-y-auto p-6">
                    <livewire:superadmin.system.apis.tabs.tokens-tab :key="'standalone-tokens'" />
                </div>
            @else
                <div class="flex h-full items-center justify-center text-gray-500">
                    <div class="text-center">
                        <i class="ph ph-plugs-connected mb-3 block text-4xl text-gray-600"></i>
                        <h2 class="text-lg font-semibold text-gray-200">API Tester</h2>
                        <p class="mt-2 text-sm text-gray-400">Pick an endpoint from the left to view docs and run tests.</p>
                        <button type="button"
                                wire:click="setTab('tokens')"
                                class="mt-4 inline-flex items-center gap-2 rounded-md border border-gray-700 px-3 py-1.5 text-xs text-gray-300 hover:border-brand-primary hover:text-white">
                            <i class="ph ph-key"></i>
                            Or open Tokens
                        </button>
                    </div>
                </div>
            @endif
        </main>
    </div>
</div>
