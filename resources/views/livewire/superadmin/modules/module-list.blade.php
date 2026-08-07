<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-white">Modules</h1>
        <p class="mt-1 text-sm text-gray-400">
            Modules are defined in <code class="rounded bg-gray-800 px-1.5 py-0.5 font-mono text-gray-300">config/modules.php</code>.
            You can override the default-install flag here — it controls whether new tenants get the module preselected.
        </p>
    </div>

    <div class="overflow-hidden rounded-lg border border-gray-800 bg-gray-900">
        <table class="w-full">
            <thead class="bg-gray-950 text-left text-xs uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3 font-medium">Module</th>
                    <th class="px-4 py-3 font-medium">Category</th>
                    <th class="px-4 py-3 font-medium">Sectors</th>
                    <th class="px-4 py-3 font-medium">Default install</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-800 text-sm">
                @foreach ($modules as $module)
                    @php $isOverridden = in_array($module->key, $overriddenKeys, true); @endphp
                    <tr class="hover:bg-gray-800/40">
                        <td class="px-4 py-3">
                            <div class="font-medium text-white">{{ $module->name }}</div>
                            <div class="font-mono text-xs text-gray-500">{{ $module->key }}</div>
                        </td>
                        <td class="px-4 py-3 text-gray-300">{{ $module->category }}</td>
                        <td class="px-4 py-3 text-gray-300">{{ $sectorCounts[$module->key] ?? 0 }}</td>
                        <td class="px-4 py-3">
                            <button type="button"
                                wire:click="toggleDefaultInstall('{{ $module->key }}')"
                                wire:loading.attr="disabled"
                                class="inline-flex items-center gap-2 group"
                                title="{{ $isOverridden ? 'Overridden — click to flip' : 'Manifest default — click to override' }}">
                                <span @class([
                                    'relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors',
                                    'bg-status-success' => $module->defaultInstall,
                                    'bg-gray-700' => ! $module->defaultInstall,
                                ])>
                                    <span @class([
                                        'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition',
                                        'translate-x-5' => $module->defaultInstall,
                                        'translate-x-0' => ! $module->defaultInstall,
                                    ])></span>
                                </span>
                                <span @class([
                                    'text-xs',
                                    'text-status-success' => $module->defaultInstall,
                                    'text-gray-500' => ! $module->defaultInstall,
                                ])>{{ $module->defaultInstall ? 'On' : 'Off' }}</span>
                                @if ($isOverridden)
                                    <span class="rounded bg-amber-900/40 px-1.5 py-0.5 font-mono text-[10px] text-status-warning" title="Overridden from manifest">override</span>
                                @endif
                            </button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
