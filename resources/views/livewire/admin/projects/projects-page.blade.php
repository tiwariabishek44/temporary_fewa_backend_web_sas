<div class="space-y-6">
    <div class="border border-border bg-white shadow-sm">
        {{-- Header with Tabs --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('projects')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'projects' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('projects.tabs.projects') }}
                </button>
                <button type="button" wire:click="switchTab('project-types')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'project-types' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('projects.tabs.project_types') }}
                </button>
            </div>

            @if ($tab === 'projects')
                <button type="button" wire:click="toggleCreateForm"
                    class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @if ($showCreateForm)
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                            <path fill-rule="evenodd" d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" clip-rule="evenodd" />
                        </svg>
                        {{ __('projects.cancel') }}
                    @else
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                            <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                        </svg>
                        {{ __('projects.add_project') }}
                    @endif
                </button>
            @endif
        </div>

        <div class="border-t border-border"></div>

        {{-- ═══════════════ Projects Tab ═══════════════ --}}
        @if ($tab === 'projects')

            {{-- Create Project Form --}}
            @if ($showCreateForm)
                <div class="border-b border-border bg-surface/30 px-6 py-5">
                    <form wire:submit.prevent="addProject" class="space-y-4">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-sm font-medium text-text">{{ __('projects.fields.title') }} <span class="text-status-danger">*</span></label>
                                <input type="text" wire:model="projectTitle"
                                    class="w-full border border-border bg-white px-4 py-2.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                                    maxlength="255" placeholder="{{ __('projects.placeholders.title') }}">
                                @error('projectTitle') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-medium text-text">{{ __('projects.fields.type') }}</label>
                                <x-admin.select wire:model="projectTypeId"
                                    class="w-full border border-border bg-white px-4 py-2.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    <option value="">{{ __('projects.placeholders.type') }}</option>
                                    @foreach ($projectTypes->where('is_active', true) as $type)
                                        <option value="{{ $type->id }}">{{ $type->label_en }}</option>
                                    @endforeach
                                </x-admin.select>
                                @error('projectTypeId') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-sm font-medium text-text">{{ __('projects.fields.description') }}</label>
                            <textarea wire:model="projectDescription" rows="3"
                                class="w-full border border-border bg-white px-4 py-2.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 resize-y"
                                maxlength="5000" placeholder="{{ __('projects.placeholders.description') }}"></textarea>
                            @error('projectDescription') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-sm font-medium text-text">{{ __('projects.fields.start_date') }}</label>
                                <input type="date" wire:model="projectStartDate"
                                    class="w-full border border-border bg-white px-4 py-2.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                @error('projectStartDate') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-medium text-text">{{ __('projects.fields.deadline') }}</label>
                                <input type="date" wire:model="projectDeadline"
                                    class="w-full border border-border bg-white px-4 py-2.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                @error('projectDeadline') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit"
                                class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                                wire:loading.attr="disabled">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                    <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                                </svg>
                                {{ __('projects.create') }}
                            </button>
                        </div>
                    </form>
                </div>
            @endif

            {{-- Projects List --}}
            @if ($projects->isEmpty())
                <div class="px-6 py-12 text-center text-sm text-text-muted">
                    {{ __('projects.empty') }}
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-border bg-surface/50 text-left text-xs font-semibold uppercase tracking-wider text-text-muted">
                                <th class="px-4 py-3 w-12">#</th>
                                <th class="px-4 py-3">{{ __('projects.fields.title') }}</th>
                                <th class="px-4 py-3">{{ __('projects.fields.type') }}</th>
                                <th class="px-4 py-3">{{ __('projects.fields.start_date') }}</th>
                                <th class="px-4 py-3">{{ __('projects.fields.deadline') }}</th>
                                <th class="px-4 py-3 w-24 text-right">{{ __('projects.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($projects as $index => $project)
                                <tr wire:key="project-{{ $project->id }}" class="hover:bg-surface/30 transition">
                                    @if ($editingProjectId === $project->id)
                                        {{-- Inline Edit Row --}}
                                        <td class="px-4 py-3 text-text-muted">{{ $index + 1 }}</td>
                                        <td class="px-4 py-2" colspan="4">
                                            <form wire:submit.prevent="saveProject" class="space-y-3">
                                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                    <div>
                                                        <input type="text" wire:model="editingProjectTitle"
                                                            class="w-full border border-brand-primary bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                                                            maxlength="255" autofocus>
                                                        @error('editingProjectTitle') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                                                    </div>
                                                    <div>
                                                        <x-admin.select wire:model="editingProjectTypeId"
                                                            class="w-full border border-brand-primary bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                                            <option value="">{{ __('projects.placeholders.type') }}</option>
                                                            @foreach ($projectTypes->where('is_active', true) as $type)
                                                                <option value="{{ $type->id }}">{{ $type->label_en }}</option>
                                                            @endforeach
                                                        </x-admin.select>
                                                    </div>
                                                </div>
                                                <textarea wire:model="editingProjectDescription" rows="2"
                                                    class="w-full border border-brand-primary bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-primary/40 resize-y"
                                                    maxlength="5000" placeholder="{{ __('projects.placeholders.description') }}"></textarea>
                                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                    <input type="date" wire:model="editingProjectStartDate"
                                                        class="w-full border border-brand-primary bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                                    <input type="date" wire:model="editingProjectDeadline"
                                                        class="w-full border border-brand-primary bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                                </div>
                                                <div class="flex gap-2">
                                                    <button type="submit" class="px-4 py-1.5 text-xs font-medium text-white bg-brand-primary hover:bg-brand-primary-hover transition">{{ __('projects.save') }}</button>
                                                    <button type="button" wire:click="cancelEditProject" class="px-4 py-1.5 text-xs font-medium text-text-muted border border-border hover:bg-surface transition">{{ __('projects.cancel') }}</button>
                                                </div>
                                            </form>
                                        </td>
                                        <td></td>
                                    @else
                                        <td class="px-4 py-3 text-text-muted">{{ $index + 1 }}</td>
                                        <td class="px-4 py-3 font-medium text-text">{{ $project->title }}</td>
                                        <td class="px-4 py-3 text-text-muted">{{ $project->projectType?->label_en ?? '—' }}</td>
                                        <td class="px-4 py-3 text-text-muted">{{ $project->start_date?->format('Y-m-d') ?? '—' }}</td>
                                        <td class="px-4 py-3 text-text-muted">{{ $project->deadline?->format('Y-m-d') ?? '—' }}</td>
                                        <td class="px-4 py-3 text-right">
                                            <div class="flex items-center justify-end gap-1">
                                                <button type="button" wire:click="startEditingProject({{ $project->id }})"
                                                    class="p-1.5 text-text-muted hover:text-brand-primary transition" title="{{ __('projects.edit') }}">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                                        <path d="m5.433 13.917 1.262-3.155A4 4 0 0 1 7.58 9.42l6.92-6.918a2.121 2.121 0 0 1 3 3l-6.92 6.918c-.383.383-.84.685-1.343.886l-3.154 1.262a.5.5 0 0 1-.65-.65Z" />
                                                        <path d="M3.5 5.75c0-.69.56-1.25 1.25-1.25H10A.75.75 0 0 0 10 3H4.75A2.75 2.75 0 0 0 2 5.75v9.5A2.75 2.75 0 0 0 4.75 18h9.5A2.75 2.75 0 0 0 17 15.25V10a.75.75 0 0 0-1.5 0v5.25c0 .69-.56 1.25-1.25 1.25h-9.5c-.69 0-1.25-.56-1.25-1.25v-9.5Z" />
                                                    </svg>
                                                </button>
                                                <button type="button"
                                                    onclick="document.getElementById('delete-project-modal-{{ $project->id }}').classList.remove('hidden')"
                                                    class="p-1.5 text-text-muted hover:text-status-danger transition" title="{{ __('projects.delete') }}">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                                        <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022 1.005 11.36A2.75 2.75 0 0 0 7.76 20h4.48a2.75 2.75 0 0 0 2.742-2.53l1.005-11.36.149.022a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 1 .7.8l-.3 6a.75.75 0 0 1-1.5-.08l.3-6a.75.75 0 0 1 .8-.72Zm3.64.8a.75.75 0 0 0-1.5-.08l-.3 6a.75.75 0 1 0 1.5.08l.3-6Z" clip-rule="evenodd" />
                                                    </svg>
                                                </button>
                                            </div>

                                            {{-- Delete Confirmation Modal --}}
                                            <div id="delete-project-modal-{{ $project->id }}" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="delete-project-modal-title-{{ $project->id }}">
                                                <div class="w-full max-w-sm mx-4 bg-white rounded-lg shadow-xl p-6 space-y-4">
                                                    <h3 id="delete-project-modal-title-{{ $project->id }}" class="text-base font-semibold text-text">{{ __('projects.delete_project_title') }}</h3>
                                                    <p class="text-sm text-text-muted">{{ __('projects.confirm_delete_project') }}</p>
                                                    <div class="flex justify-end gap-3">
                                                        <button type="button"
                                                            onclick="document.getElementById('delete-project-modal-{{ $project->id }}').classList.add('hidden')"
                                                            class="px-4 py-2 text-sm font-medium text-text-muted border border-border bg-white hover:bg-surface transition">
                                                            {{ __('projects.cancel') }}
                                                        </button>
                                                        <button type="button"
                                                            wire:click="deleteProject({{ $project->id }})"
                                                            onclick="document.getElementById('delete-project-modal-{{ $project->id }}').classList.add('hidden')"
                                                            class="px-4 py-2 text-sm font-medium text-white bg-status-danger hover:bg-status-danger/90 transition">
                                                            {{ __('projects.delete') }}
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

        {{-- ═══════════════ Project Types Tab ═══════════════ --}}
        @elseif ($tab === 'project-types')

            {{-- Add Type Form --}}
            <div class="border-b border-border px-6 py-4">
                <form wire:submit.prevent="addType" class="flex items-end gap-3">
                    <div class="flex-1">
                        <label class="mb-1 block text-sm font-medium text-text">{{ __('projects.fields.type_label') }}</label>
                        <input type="text" wire:model="typeLabel"
                            class="w-full border border-border bg-white px-4 py-2.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            maxlength="150" placeholder="{{ __('projects.placeholders.type_label') }}">
                        @error('typeLabel') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit"
                        class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        wire:loading.attr="disabled">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                            <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                        </svg>
                        {{ __('projects.add_type') }}
                    </button>
                </form>
            </div>

            {{-- Types List --}}
            @if ($projectTypes->isEmpty())
                <div class="px-6 py-12 text-center text-sm text-text-muted">
                    {{ __('projects.empty_types') }}
                </div>
            @else
                <div class="divide-y divide-border">
                    @foreach ($projectTypes as $index => $type)
                        <div wire:key="type-{{ $type->id }}" class="flex items-center gap-3 px-6 py-3 hover:bg-surface/30 transition">
                            <span class="w-8 flex-shrink-0 text-xs text-text-muted text-right">{{ $index + 1 }}.</span>

                            @if ($editingTypeId === $type->id)
                                {{-- Inline Edit --}}
                                <form wire:submit.prevent="saveType" class="flex flex-1 items-center gap-3">
                                    <input type="text" wire:model="editingTypeLabel"
                                        class="flex-1 border border-brand-primary bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                                        maxlength="150" autofocus>
                                    <button type="submit" class="px-4 py-1.5 text-xs font-medium text-white bg-brand-primary hover:bg-brand-primary-hover transition">{{ __('projects.save') }}</button>
                                    <button type="button" wire:click="cancelEditType" class="px-4 py-1.5 text-xs font-medium text-text-muted border border-border hover:bg-surface transition">{{ __('projects.cancel') }}</button>
                                </form>
                                @error('editingTypeLabel') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                            @else
                                <span class="flex-1 text-sm font-medium text-text">{{ $type->label_en }}</span>

                                <div class="flex items-center gap-1">
                                    <button type="button" wire:click="startEditingType({{ $type->id }})"
                                        class="p-1.5 text-text-muted hover:text-brand-primary transition" title="{{ __('projects.edit') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                            <path d="m5.433 13.917 1.262-3.155A4 4 0 0 1 7.58 9.42l6.92-6.918a2.121 2.121 0 0 1 3 3l-6.92 6.918c-.383.383-.84.685-1.343.886l-3.154 1.262a.5.5 0 0 1-.65-.65Z" />
                                            <path d="M3.5 5.75c0-.69.56-1.25 1.25-1.25H10A.75.75 0 0 0 10 3H4.75A2.75 2.75 0 0 0 2 5.75v9.5A2.75 2.75 0 0 0 4.75 18h9.5A2.75 2.75 0 0 0 17 15.25V10a.75.75 0 0 0-1.5 0v5.25c0 .69-.56 1.25-1.25 1.25h-9.5c-.69 0-1.25-.56-1.25-1.25v-9.5Z" />
                                        </svg>
                                    </button>
                                    <button type="button"
                                        onclick="document.getElementById('delete-type-modal-{{ $type->id }}').classList.remove('hidden')"
                                        class="p-1.5 text-text-muted hover:text-status-danger transition" title="{{ __('projects.delete') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                            <path fill-rule="evenodd" d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                </div>

                                {{-- Delete Confirmation Modal --}}
                                <div id="delete-type-modal-{{ $type->id }}" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="delete-type-modal-title-{{ $type->id }}">
                                    <div class="w-full max-w-sm mx-4 bg-white rounded-lg shadow-xl p-6 space-y-4">
                                        <h3 id="delete-type-modal-title-{{ $type->id }}" class="text-base font-semibold text-text">{{ __('projects.delete_type_title') }}</h3>
                                        <p class="text-sm text-text-muted">{{ __('projects.confirm_delete_type') }}</p>
                                        <div class="flex justify-end gap-3">
                                            <button type="button"
                                                onclick="document.getElementById('delete-type-modal-{{ $type->id }}').classList.add('hidden')"
                                                class="px-4 py-2 text-sm font-medium text-text-muted border border-border bg-white hover:bg-surface transition">
                                                {{ __('projects.cancel') }}
                                            </button>
                                            <button type="button"
                                                wire:click="deleteType({{ $type->id }})"
                                                onclick="document.getElementById('delete-type-modal-{{ $type->id }}').classList.add('hidden')"
                                                class="px-4 py-2 text-sm font-medium text-white bg-status-danger hover:bg-status-danger/90 transition">
                                                {{ __('projects.delete') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        @endif
    </div>
</div>
