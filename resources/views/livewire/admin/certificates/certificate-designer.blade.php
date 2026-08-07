<div>
    {{-- Preset Templates --}}
    <div class="mb-6 px-4 pt-4">
        <h3 class="text-sm font-semibold text-text-muted uppercase tracking-wide mb-3">{{ __('Preset Templates') }}</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($this->presetLayouts() as $key => $name)
                <button
                    type="button"
                    wire:click="cloneFromPreset('{{ $key }}')"
                    class="block p-4 border border-border rounded hover:border-brand-primary text-left transition"
                >
                    <div class="aspect-[4/3] bg-surface rounded mb-2 flex items-center justify-center text-text-muted text-sm">
                        {{ __('Preview') }}
                    </div>
                    <div class="font-medium text-sm text-text">{{ $name }}</div>
                </button>
            @endforeach
        </div>
    </div>

    <section class="border border-border bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('certificates.designer.list.col_name') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('certificates.designer.list.col_dimensions') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('certificates.designer.list.col_fields') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('certificates.designer.list.col_issued') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('certificates.designer.list.col_created_by') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('certificates.designer.list.col_updated') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($templateList as $tpl)
                        <tr class="hover:bg-surface-2/60">
                            <td class="px-4 py-3 align-top">
                                <div class="font-semibold text-text">
                                    {{ $tpl['name'] }}
                                    @if ($tpl['is_default'])
                                        <span class="ml-1 inline-flex items-center bg-brand-primary/10 px-2 py-0.5 text-xs font-semibold text-brand-primary">{{ __('certificates.designer.labels.default') }}</span>
                                    @endif
                                </div>
                                <div class="text-xs text-text-muted">{{ $tpl['slug'] }}</div>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <span class="font-mono text-xs text-text-muted">{{ $tpl['width'] }} &times; {{ $tpl['height'] }}</span>
                            </td>
                            <td class="px-4 py-3 align-top text-text-muted">
                                {{ $tpl['fields_count'] }}
                            </td>
                            <td class="px-4 py-3 align-top text-text-muted">
                                {{ $tpl['issues_count'] }}
                            </td>
                            <td class="px-4 py-3 align-top text-xs text-text-muted">
                                {{ $tpl['created_by_name'] }}
                            </td>
                            <td class="px-4 py-3 align-top text-xs text-text-muted">
                                {{ $tpl['updated_at'] }}
                            </td>
                            <td class="px-4 py-3 align-top text-right">
                                <a href="{{ route('admin.certificates.templates.edit', $tpl['id']) }}"
                                    class="text-xs font-semibold text-brand-primary hover:underline">
                                    {{ __('certificates.designer.list.action_edit') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-sm text-text-muted">
                                {{ __('certificates.designer.list.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
