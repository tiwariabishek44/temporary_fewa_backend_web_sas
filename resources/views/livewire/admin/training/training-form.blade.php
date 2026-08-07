<form wire:submit="save" class="space-y-4 text-text">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="$trainingId ? __('training.form_edit_heading') : __('training.form_new_heading')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    <div class="grid grid-cols-1 lg:grid-cols-[1fr_320px] gap-6">

        <div class="space-y-3">
            <h1 class="hidden font-display text-2xl font-semibold text-text md:block">
                {{ $trainingId ? __('training.form_edit_heading') : __('training.form_new_heading') }}
            </h1>

            <div>
                <x-forms.label required>{{ __('training.field_title_en') }}</x-forms.label>
                <input wire:model="title_en" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('title_en') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('training.field_title_ne') }}</label>
                <input wire:model="title_ne" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('title_ne') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            @if ($koActive)
            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('training.field_title_ko') }}</label>
                <input wire:model="title_ko" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('title_ko') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            @endif

            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('training.field_summary_en') }}</label>
                <input wire:model="summary_en" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('summary_en') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('training.field_summary_ne') }}</label>
                <input wire:model="summary_ne" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('summary_ne') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            @if ($koActive)
            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('training.field_summary_ko') }}</label>
                <input wire:model="summary_ko" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('summary_ko') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            @endif

            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('training.field_description_en') }}</label>
                <textarea wire:model="description_en" rows="5" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                @error('description_en') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('training.field_description_ne') }}</label>
                <textarea wire:model="description_ne" rows="5" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                @error('description_ne') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            @if ($koActive)
            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('training.field_description_ko') }}</label>
                <textarea wire:model="description_ko" rows="5" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                @error('description_ko') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            @endif

            <h2 class="text-text-muted text-xs uppercase mt-4">{{ __('training.materials') }}</h2>
            <div class="border border-border bg-white">
                @forelse($materials as $i => $row)
                    <div class="flex items-center gap-3 p-3 border-b border-border last:border-b-0" wire:key="material-{{ $i }}">
                        <span class="text-text-muted text-xs uppercase">{{ $row['type'] }}</span>
                        <input wire:model="materials.{{ $i }}.label_en" placeholder="{{ __('training.material_label_placeholder') }}"
                               class="flex-1 border border-border bg-white px-2 py-1 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @if($row['type'] === 'link')
                            <input wire:model="materials.{{ $i }}.url" placeholder="https://..."
                                   class="flex-[2] border border-border bg-white px-2 py-1 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @else
                            <input type="file" wire:model="materials.{{ $i }}.file_upload" class="flex-[2] min-w-0 max-w-full text-xs">
                            @if(!empty($row['file_path']))
                                <span class="text-text-muted text-xs">{{ __('training.material_existing') }}</span>
                            @endif
                        @endif
                        <button type="button" wire:click="removeMaterial({{ $i }})"
                                class="text-status-danger hover:underline text-sm">{{ __('training.remove') }}</button>
                    </div>
                @empty
                    <p class="px-3 py-4 text-sm text-text-muted">{{ __('training.no_materials') }}</p>
                @endforelse
            </div>
            <div class="flex gap-2">
                <button type="button" wire:click="addFileRow" class="border border-border bg-white px-3 py-2 text-sm text-text hover:bg-surface">{{ __('training.add_file') }}</button>
                <button type="button" wire:click="addLinkRow" class="border border-border bg-white px-3 py-2 text-sm text-text hover:bg-surface">{{ __('training.add_link') }}</button>
            </div>
        </div>

        <div class="space-y-3">
            <div>
                <x-forms.label required>{{ __('training.field_category') }}</x-forms.label>
                <x-admin.select wire:model="training_category_id" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('training.choose_placeholder') }}</option>
                    @foreach($categories as $c)
                        <option value="{{ $c->id }}">{{ $c->name_en }}</option>
                    @endforeach
                </x-admin.select>
                @error('training_category_id') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('training.access_tier') }}</label>
                <div class="flex flex-col gap-1">
                    <label class="inline-flex items-center text-sm text-text"><input type="radio" wire:model="access_tier" value="public" class="mr-2"> {{ __('training.access_public') }}</label>
                    <label class="inline-flex items-center text-sm text-text"><input type="radio" wire:model="access_tier" value="registered" class="mr-2"> {{ __('training.access_registered') }}</label>
                    <label class="inline-flex items-center text-sm text-text"><input type="radio" wire:model="access_tier" value="member" class="mr-2"> {{ __('training.access_member') }}</label>
                </div>
                @error('access_tier') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('training.certificate_template') }}</label>
                <x-admin.select wire:model="certificate_template_id" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('training.none_placeholder') }}</option>
                    @foreach($certificateTemplates as $tpl)
                        <option value="{{ $tpl->id }}">{{ $tpl->name }}</option>
                    @endforeach
                </x-admin.select>
                @error('certificate_template_id') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('training.cover_image') }}</label>
                <input type="file" wire:model="cover_image" class="w-full max-w-full text-xs">
                @error('cover_image') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                @if($cover_image_path)
                    <p class="text-text-muted text-xs mt-1">{{ __('training.current_cover') }}: {{ $cover_image_path }}</p>
                @endif
            </div>

            <label class="inline-flex items-center text-sm text-text">
                <input type="checkbox" wire:model="is_published" class="mr-2"> {{ __('training.published') }}
            </label>

            <button type="submit" wire:loading.attr="disabled" wire:target="save" class="mt-4 inline-flex w-full items-center justify-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600 disabled:cursor-wait disabled:opacity-75"><x-loading.button-spinner target="save" />{{ __('training.save') }}</button>
        </div>
    </div>
</form>
