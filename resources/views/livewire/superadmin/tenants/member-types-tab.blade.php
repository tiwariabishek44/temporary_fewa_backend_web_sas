<div class="space-y-6">
    {{-- Header --}}
    <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">
                    <i class="ph ph-identification-card mr-1"></i> Member Types
                </h3>
                <p class="mt-1 text-sm text-gray-500">
                    Define the member classifications shown on this tenant's public site.
                    <span class="text-gray-400">Curated</span> types are hand-managed lists;
                    <span class="text-gray-400">Registration</span> types map to an existing membership type.
                </p>
            </div>
            <button type="button" wire:click="startCreate"
                class="inline-flex shrink-0 items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                <i class="ph ph-plus text-base"></i> New Type
            </button>
        </div>

        @if (session()->has('message'))
            <div class="mt-4 rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-2 text-sm text-status-success">
                {{ session('message') }}
            </div>
        @endif

        @if (session()->has('member_types_error'))
            <div class="mt-4 rounded-lg border border-red-800 bg-red-900/30 px-4 py-2 text-sm text-status-danger">
                {{ session('member_types_error') }}
            </div>
        @endif
    </div>

    {{-- List --}}
    <div class="overflow-hidden rounded-lg border border-gray-800 bg-gray-900">
        @if (count($types) === 0)
            <div class="p-8 text-center text-sm text-gray-500">
                No member types yet. Create the first one to get started.
            </div>
        @else
            <table class="w-full text-left text-sm">
                <thead class="border-b border-gray-800 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3 font-medium">Order</th>
                        <th class="px-4 py-3 font-medium">Name</th>
                        <th class="px-4 py-3 font-medium">Mode</th>
                        <th class="px-4 py-3 font-medium">Visibility</th>
                        <th class="px-4 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800">
                    @foreach ($types as $type)
                        <tr class="text-gray-300">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-1">
                                    <span class="tabular-nums text-gray-500">{{ $type['order_index'] }}</span>
                                    <div class="flex flex-col">
                                        <button type="button" wire:click="moveUp({{ $type['id'] }})"
                                            class="text-gray-500 transition hover:text-white" title="Move up">
                                            <i class="ph ph-caret-up text-xs"></i>
                                        </button>
                                        <button type="button" wire:click="moveDown({{ $type['id'] }})"
                                            class="text-gray-500 transition hover:text-white" title="Move down">
                                            <i class="ph ph-caret-down text-xs"></i>
                                        </button>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    @if (! empty($type['icon']))
                                        <i class="ph ph-{{ $type['icon'] }} text-gray-400"></i>
                                    @endif
                                    <div>
                                        <div class="font-medium text-white">{{ $type['name_en'] }}</div>
                                        @if (! empty($type['name_ne']))
                                            <div class="text-xs text-gray-500">{{ $type['name_ne'] }}</div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                @if ($type['mode'] === $modeRegistration)
                                    <span class="inline-flex items-center gap-1 rounded-full border border-sky-800 bg-sky-900/40 px-2.5 py-0.5 text-xs font-medium text-sky-300">
                                        Registration
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 rounded-full border border-violet-800 bg-violet-900/40 px-2.5 py-0.5 text-xs font-medium text-violet-300">
                                        Curated
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if (! empty($type['is_active']))
                                        <span class="inline-flex items-center gap-1 rounded-full border border-status-success bg-emerald-900/30 px-2 py-0.5 text-xs text-status-success">Active</span>
                                    @else
                                        <span class="inline-flex items-center gap-1 rounded-full border border-gray-700 bg-gray-800 px-2 py-0.5 text-xs text-gray-400">Inactive</span>
                                    @endif
                                    @if (! empty($type['public_visible']))
                                        <span class="inline-flex items-center gap-1 rounded-full border border-gray-700 bg-gray-800 px-2 py-0.5 text-xs text-gray-300">Public</span>
                                    @else
                                        <span class="inline-flex items-center gap-1 rounded-full border border-gray-700 bg-gray-800 px-2 py-0.5 text-xs text-gray-500">Hidden</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-2">
                                    <button type="button" wire:click="editType({{ $type['id'] }})"
                                        class="inline-flex items-center gap-1 rounded-lg border border-gray-700 px-2.5 py-1.5 text-xs font-medium text-gray-300 transition hover:bg-gray-800">
                                        <i class="ph ph-pencil-simple text-sm"></i> Edit
                                    </button>
                                    <button type="button" wire:click="deleteType({{ $type['id'] }})"
                                        wire:confirm="Delete this member type? This cannot be undone."
                                        class="inline-flex items-center gap-1 rounded-lg border border-red-900 px-2.5 py-1.5 text-xs font-medium text-status-danger transition hover:bg-red-900/30">
                                        <i class="ph ph-trash text-sm"></i> Delete
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    {{-- Create / edit form --}}
    @if ($showForm)
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-400">
                {{ $editingId ? 'Edit Member Type' : 'New Member Type' }}
            </h3>

            <form wire:submit="saveType" class="space-y-4">
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-1">
                        <label class="text-xs font-medium text-gray-400">Name (English) <span class="text-status-danger">*</span></label>
                        <input type="text" wire:model="name_en"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                        @error('name_en') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-medium text-gray-400">Name (Nepali)</label>
                        <input type="text" wire:model="name_ne"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                        @error('name_ne') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-1">
                        <label class="text-xs font-medium text-gray-400">Mode <span class="text-status-danger">*</span></label>
                        <select wire:model.live="mode"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                            <option value="{{ $modeCurated }}">Curated (hand-managed list)</option>
                            <option value="{{ $modeRegistration }}">Registration (linked to membership type)</option>
                        </select>
                        @error('mode') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    @if ($mode === $modeRegistration)
                        <div class="space-y-1">
                            <label class="text-xs font-medium text-gray-400">Backing membership type <span class="text-status-danger">*</span></label>
                            <select wire:model.live="membershipSource"
                                class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                <option value="link">Link an existing membership type</option>
                                <option value="create">Create a new membership type</option>
                            </select>
                            @error('membershipSource') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                    @endif
                </div>

                {{-- ── Registration backing membership type ──────────────────
                     Registration types map to a membership_type that drives the
                     payment / renewal / approval pipeline. Either LINK an
                     existing one, or CREATE a new one inline. --}}
                @if ($mode === $modeRegistration)
                    @if ($membershipSource === 'link')
                        <div class="space-y-1">
                            <label class="text-xs font-medium text-gray-400">Membership Type <span class="text-status-danger">*</span></label>
                            <select wire:model="membershipTypeId"
                                class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                <option value="">Select a membership type…</option>
                                @foreach ($membershipTypeOptions as $option)
                                    <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                            @error('membershipTypeId') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                    @else
                        <div class="space-y-4 rounded-lg border border-gray-800 bg-gray-950/40 p-4">
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-400">
                                <i class="ph ph-credit-card mr-1"></i> New membership type
                            </h4>
                            <div class="grid gap-4 md:grid-cols-3">
                                <div class="space-y-1">
                                    <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Code (2 digits) <span class="text-status-danger">*</span></label>
                                    <input type="text" wire:model="mt_code_numeric" maxlength="2" placeholder="01"
                                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                    @error('mt_code_numeric') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                </div>
                                <div class="space-y-1">
                                    <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Name (EN)</label>
                                    <input type="text" wire:model="mt_name_en" placeholder="Defaults to the type name"
                                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                    @error('mt_name_en') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                </div>
                                <div class="space-y-1">
                                    <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Name (NE)</label>
                                    <input type="text" wire:model="mt_name_ne"
                                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                    @error('mt_name_ne') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <div class="grid gap-4 md:grid-cols-3">
                                <div class="space-y-1">
                                    <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Default renewal charge</label>
                                    <input type="number" wire:model="mt_default_renewal_charge" min="0" step="0.01"
                                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                    @error('mt_default_renewal_charge') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                </div>
                                <div class="space-y-1">
                                    <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Registration fee</label>
                                    <input type="number" wire:model="mt_registration_fee" min="0" step="0.01" placeholder="Same as renewal"
                                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                    <p class="text-[11px] text-gray-600">New-member first-term price; replaces the first renewal fee. Blank = renewal charge.</p>
                                    @error('mt_registration_fee') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                </div>
                                <div class="space-y-1">
                                    <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Period (months)</label>
                                    <input type="number" wire:model="mt_period_months" min="0" placeholder="12"
                                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                    <p class="text-[11px] text-gray-600">0 = lifetime / no fixed term.</p>
                                    @error('mt_period_months') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                </div>
                                <div class="space-y-1">
                                    <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Payment mode</label>
                                    <select wire:model="mt_payment_mode"
                                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                        <option value="free">Free</option>
                                        <option value="paid">Paid</option>
                                        <option value="mixed">Mixed</option>
                                    </select>
                                    @error('mt_payment_mode') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-6">
                                <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                                    <input type="checkbox" wire:model="mt_auto_approve"
                                        class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                                    Auto-approve applications
                                </label>
                                <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                                    <input type="checkbox" wire:model="mt_is_lifetime"
                                        class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                                    Lifetime
                                </label>
                            </div>
                        </div>
                    @endif
                @endif

                <div class="grid gap-4 md:grid-cols-3">
                    <div class="space-y-1">
                        <label class="text-xs font-medium text-gray-400">Icon</label>
                        <select wire:model="icon"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                            <option value="">None</option>
                            @foreach ($icons as $iconOption)
                                <option value="{{ $iconOption }}">{{ $iconOption }}</option>
                            @endforeach
                        </select>
                        @error('icon') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-medium text-gray-400">Color</label>
                        <select wire:model="color_token"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                            <option value="">None</option>
                            @foreach ($colors as $colorOption)
                                <option value="{{ $colorOption }}">{{ $colorOption }}</option>
                            @endforeach
                        </select>
                        @error('color_token') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-medium text-gray-400">Order</label>
                        <input type="number" wire:model="order_index" min="0"
                            placeholder="Auto"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                        @error('order_index') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-1">
                        <label class="text-xs font-medium text-gray-400">Description (English)</label>
                        <textarea wire:model="description_en" rows="2"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"></textarea>
                        @error('description_en') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-medium text-gray-400">Description (Nepali)</label>
                        <textarea wire:model="description_ne" rows="2"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"></textarea>
                        @error('description_ne') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-6">
                    <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                        <input type="checkbox" wire:model="is_active"
                            class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                        Active
                    </label>
                    <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                        <input type="checkbox" wire:model="public_visible"
                            class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                        Public visible
                    </label>
                </div>

                {{-- ── Curated field-schema builder ──────────────────────────
                     Only curated types carry a per-entry field schema. For
                     registration types the fields are managed in the (later)
                     registration section, so we show a note instead. --}}
                @if ($mode === $modeCurated)
                    <div class="space-y-3 rounded-lg border border-gray-800 bg-gray-950/40 p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-400">
                                    <i class="ph ph-list-checks mr-1"></i> Entry Fields
                                </h4>
                                <p class="mt-1 text-xs text-gray-500">
                                    Define the fields each entry of this curated type captures.
                                    Drag the handle or use the arrows to reorder.
                                </p>
                            </div>
                            <button type="button" wire:click="addField"
                                class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-gray-700 px-3 py-1.5 text-xs font-semibold text-gray-200 transition hover:border-brand-primary hover:text-white">
                                <i class="ph ph-plus text-sm"></i> Add Field
                            </button>
                        </div>

                        @if (empty($fieldSchema))
                            <p class="rounded-lg border border-dashed border-gray-800 px-4 py-6 text-center text-xs text-gray-500">
                                No fields yet. Add the first field this type should capture.
                            </p>
                        @else
                            <div class="space-y-3" id="member-type-field-rows">
                                @foreach ($fieldSchema as $i => $field)
                                    <div wire:key="field-{{ $i }}"
                                        data-field-index="{{ $i }}"
                                        class="rounded-lg border border-gray-800 bg-gray-900 p-3">
                                        <div class="flex items-start gap-3">
                                            {{-- Drag handle + arrows --}}
                                            <div class="flex flex-col items-center gap-1 pt-1.5">
                                                <span class="cursor-grab text-gray-600 active:cursor-grabbing" title="Drag to reorder" data-field-drag-handle>
                                                    <i class="ph ph-dots-six-vertical"></i>
                                                </span>
                                                <button type="button" wire:click="moveFieldUp({{ $i }})"
                                                    class="text-gray-500 transition hover:text-white" title="Move up">
                                                    <i class="ph ph-caret-up text-xs"></i>
                                                </button>
                                                <button type="button" wire:click="moveFieldDown({{ $i }})"
                                                    class="text-gray-500 transition hover:text-white" title="Move down">
                                                    <i class="ph ph-caret-down text-xs"></i>
                                                </button>
                                            </div>

                                            <div class="flex-1 space-y-3">
                                                <div class="grid gap-3 md:grid-cols-3">
                                                    <div class="space-y-1">
                                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Slug <span class="text-status-danger">*</span></label>
                                                        <input type="text" wire:model="fieldSchema.{{ $i }}.slug"
                                                            placeholder="snake_case"
                                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                                        @error('fieldSchema.'.$i.'.slug') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                                    </div>
                                                    <div class="space-y-1">
                                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Label (EN) <span class="text-status-danger">*</span></label>
                                                        <input type="text" wire:model="fieldSchema.{{ $i }}.label_en"
                                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                                        @error('fieldSchema.'.$i.'.label_en') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                                    </div>
                                                    <div class="space-y-1">
                                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Label (NE)</label>
                                                        <input type="text" wire:model="fieldSchema.{{ $i }}.label_ne"
                                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                                        @error('fieldSchema.'.$i.'.label_ne') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                                    </div>
                                                </div>

                                                <div class="grid gap-3 md:grid-cols-3">
                                                    <div class="space-y-1">
                                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Type</label>
                                                        <select wire:model.live="fieldSchema.{{ $i }}.type"
                                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                                            @foreach ($fieldTypes as $ft)
                                                                <option value="{{ $ft }}">{{ ucfirst($ft) }}</option>
                                                            @endforeach
                                                        </select>
                                                        @error('fieldSchema.'.$i.'.type') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                                    </div>
                                                    <div class="flex items-end gap-5 md:col-span-2">
                                                        <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                                                            <input type="checkbox" wire:model="fieldSchema.{{ $i }}.required"
                                                                class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                                                            Required
                                                        </label>
                                                        <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                                                            <input type="checkbox" wire:model="fieldSchema.{{ $i }}.public_visible"
                                                                class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                                                            Public visible
                                                        </label>
                                                    </div>
                                                </div>

                                                {{-- Option sub-repeater — select fields only --}}
                                                @if (($field['type'] ?? null) === 'select')
                                                    <div class="space-y-2 rounded-lg border border-gray-800 bg-gray-950/40 p-3">
                                                        <div class="flex items-center justify-between gap-2">
                                                            <span class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Options</span>
                                                            <button type="button" wire:click="addFieldOption({{ $i }})"
                                                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 px-2.5 py-1 text-[11px] font-semibold text-gray-200 transition hover:border-brand-primary hover:text-white">
                                                                <i class="ph ph-plus"></i> Add Option
                                                            </button>
                                                        </div>

                                                        @error('fieldSchema.'.$i.'.options')
                                                            <p class="text-xs text-status-danger">{{ $message }}</p>
                                                        @enderror

                                                        @if (empty($field['options']))
                                                            <p class="text-xs italic text-gray-600">No options yet — add at least one.</p>
                                                        @else
                                                            @foreach ($field['options'] as $j => $opt)
                                                                <div wire:key="field-{{ $i }}-opt-{{ $j }}"
                                                                    class="grid items-start gap-2 md:grid-cols-[1fr_1fr_1fr_auto]">
                                                                    <div>
                                                                        <input type="text" wire:model="fieldSchema.{{ $i }}.options.{{ $j }}.value"
                                                                            placeholder="value"
                                                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                                                        @error('fieldSchema.'.$i.'.options.'.$j.'.value') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                                                    </div>
                                                                    <input type="text" wire:model="fieldSchema.{{ $i }}.options.{{ $j }}.label_en"
                                                                        placeholder="Label (EN)"
                                                                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                                                    <input type="text" wire:model="fieldSchema.{{ $i }}.options.{{ $j }}.label_ne"
                                                                        placeholder="Label (NE)"
                                                                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                                                    <button type="button" wire:click="removeFieldOption({{ $i }}, {{ $j }})"
                                                                        title="Remove option"
                                                                        class="inline-flex h-[34px] items-center justify-center rounded-lg border border-red-900 px-2 text-status-danger transition hover:bg-red-900/30">
                                                                        <i class="ph ph-trash"></i>
                                                                    </button>
                                                                </div>
                                                            @endforeach
                                                        @endif
                                                    </div>
                                                @endif
                                            </div>

                                            <button type="button" wire:click="removeField({{ $i }})"
                                                title="Remove field"
                                                class="mt-1 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-red-900 text-status-danger transition hover:bg-red-900/30">
                                                <i class="ph ph-trash text-sm"></i>
                                            </button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @else
                    {{-- ── Registration fields ──────────────────────────────────
                         For a SAVED registration type that already has a backing
                         membership type, assign/unassign existing registration
                         fields and create new ones (auto-assigned to this type).
                         The whole section is gated on canManageRegistrationFields. --}}
                    @if ($this->canManageRegistrationFields)
                        <div class="space-y-4 rounded-lg border border-gray-800 bg-gray-950/40 p-4">
                            <div>
                                <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-400">
                                    <i class="ph ph-list-checks mr-1"></i> Registration Fields
                                </h4>
                                <p class="mt-1 text-xs text-gray-500">
                                    Toggle which registration fields applicants of this type must fill in.
                                    Changes save immediately.
                                </p>
                            </div>

                            {{-- Assign / unassign existing fields --}}
                            @if (empty($registrationFields))
                                <p class="rounded-lg border border-dashed border-gray-800 px-4 py-6 text-center text-xs text-gray-500">
                                    No registration fields exist yet. Create the first one below.
                                </p>
                            @else
                                <div class="divide-y divide-gray-800 overflow-hidden rounded-lg border border-gray-800">
                                    @foreach ($registrationFields as $rf)
                                        <div wire:key="reg-field-{{ $rf['id'] }}"
                                            class="flex items-center justify-between gap-3 bg-gray-900 px-3 py-2.5">
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-2">
                                                    <span class="truncate text-sm font-medium text-white">{{ $rf['label_en'] ?: $rf['code'] }}</span>
                                                    <span class="shrink-0 rounded bg-gray-800 px-1.5 py-0.5 text-[10px] uppercase tracking-wide text-gray-400">{{ $rf['field_type'] }}</span>
                                                    @unless ($rf['is_active'])
                                                        <span class="shrink-0 rounded border border-gray-700 bg-gray-800 px-1.5 py-0.5 text-[10px] text-gray-500">Inactive</span>
                                                    @endunless
                                                </div>
                                                <div class="text-[11px] text-gray-500">{{ $rf['code'] }}</div>
                                            </div>
                                            <label class="inline-flex shrink-0 cursor-pointer items-center gap-2 text-xs text-gray-300">
                                                <input type="checkbox"
                                                    @checked($rf['applies'])
                                                    wire:click="toggleRegistrationField({{ $rf['id'] }})"
                                                    class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                                                <span>{{ $rf['applies'] ? 'Assigned' : 'Assign' }}</span>
                                            </label>
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            {{-- Create a new registration field, auto-assigned to this type --}}
                            <div class="space-y-3 rounded-lg border border-dashed border-gray-800 p-3">
                                <h5 class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">
                                    <i class="ph ph-plus mr-1"></i> New registration field
                                </h5>

                                <div class="grid gap-3 md:grid-cols-2">
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Code (snake_case) <span class="text-status-danger">*</span></label>
                                        <input type="text" wire:model="newRegistrationField.code" placeholder="e.g. citizenship_no"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                        @error('newRegistrationField.code') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Type <span class="text-status-danger">*</span></label>
                                        <select wire:model.live="newRegistrationField.field_type"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                            @foreach ($registrationFieldTypes as $ft)
                                                <option value="{{ $ft }}">{{ ucfirst($ft) }}</option>
                                            @endforeach
                                        </select>
                                        @error('newRegistrationField.field_type') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                    </div>
                                </div>

                                <div class="grid gap-3 md:grid-cols-2">
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Label (EN) <span class="text-status-danger">*</span></label>
                                        <input type="text" wire:model="newRegistrationField.label_en"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                        @error('newRegistrationField.label_en') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Label (NE)</label>
                                        <input type="text" wire:model="newRegistrationField.label_ne"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                        @error('newRegistrationField.label_ne') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                    </div>
                                </div>

                                <div class="grid gap-3 md:grid-cols-2">
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Placeholder (EN)</label>
                                        <input type="text" wire:model="newRegistrationField.placeholder_en"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                    </div>
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Placeholder (NE)</label>
                                        <input type="text" wire:model="newRegistrationField.placeholder_ne"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                    </div>
                                </div>

                                <div class="grid gap-3 md:grid-cols-2">
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Help text (EN)</label>
                                        <textarea rows="2" wire:model="newRegistrationField.help_text_en"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"></textarea>
                                    </div>
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Help text (NE)</label>
                                        <textarea rows="2" wire:model="newRegistrationField.help_text_ne"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"></textarea>
                                    </div>
                                </div>

                                {{-- Location level (location fields only) --}}
                                @if (($newRegistrationField['field_type'] ?? null) === 'location')
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Location level</label>
                                        <select wire:model="newRegistrationField.options.level"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                            <option value="province">Province</option>
                                            <option value="district">District</option>
                                            <option value="local_level">Local level</option>
                                        </select>
                                    </div>
                                @endif

                                {{-- Allowed calendars (date fields only) --}}
                                @if (($newRegistrationField['field_type'] ?? null) === 'date')
                                    <div class="space-y-1.5">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Allowed calendars</label>
                                        <div class="flex flex-wrap items-center gap-5">
                                            <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                                                <input type="checkbox"
                                                    wire:model="newRegistrationField.options.allowed_calendars"
                                                    value="ad"
                                                    class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                                                AD (English calendar)
                                            </label>
                                            <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                                                <input type="checkbox"
                                                    wire:model="newRegistrationField.options.allowed_calendars"
                                                    value="bs"
                                                    class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                                                BS (Nepali calendar)
                                            </label>
                                        </div>
                                        <p class="text-[11px] text-gray-600">Leave both unchecked to allow any calendar.</p>
                                        @error('newRegistrationField.options.allowed_calendars') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                    </div>
                                @endif

                                {{-- File settings (file fields only) --}}
                                @if (($newRegistrationField['field_type'] ?? null) === 'file')
                                    <div class="space-y-1.5">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Accepted file types</label>
                                        <div class="flex flex-wrap items-center gap-5">
                                            <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                                                <input type="checkbox"
                                                    wire:model="newRegistrationField.options.accept"
                                                    value="image/jpeg"
                                                    class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                                                JPEG
                                            </label>
                                            <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                                                <input type="checkbox"
                                                    wire:model="newRegistrationField.options.accept"
                                                    value="image/png"
                                                    class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                                                PNG
                                            </label>
                                            <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                                                <input type="checkbox"
                                                    wire:model="newRegistrationField.options.accept"
                                                    value="image/webp"
                                                    class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                                                WebP
                                            </label>
                                            <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                                                <input type="checkbox"
                                                    wire:model="newRegistrationField.options.accept"
                                                    value="application/pdf"
                                                    class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                                                PDF
                                            </label>
                                        </div>
                                        @error('newRegistrationField.options.accept') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror

                                        <div class="grid gap-3 pt-1 md:grid-cols-2">
                                            <div class="space-y-1">
                                                <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Max size (KB)</label>
                                                <input type="number" wire:model="newRegistrationField.options.max_kb" min="1" max="51200"
                                                    class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                                @error('newRegistrationField.options.max_kb') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                            </div>
                                            <div class="flex items-end pb-1.5">
                                                <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                                                    <input type="checkbox" wire:model="newRegistrationField.options.multiple"
                                                        class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                                                    Allow multiple files
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                @endif

                                {{-- Option repeater (select/radio/checkbox) --}}
                                @if (in_array($newRegistrationField['field_type'] ?? 'text', ['select', 'radio', 'checkbox'], true))
                                    <div class="space-y-2 rounded-lg border border-gray-800 bg-gray-900 p-3">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Options</span>
                                            <button type="button" wire:click="addRegistrationFieldOption"
                                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 px-2.5 py-1 text-[11px] font-semibold text-gray-200 transition hover:border-brand-primary hover:text-white">
                                                <i class="ph ph-plus"></i> Add Option
                                            </button>
                                        </div>

                                        @error('newRegistrationField.options') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror

                                        @if (empty($newRegistrationField['options']))
                                            <p class="text-xs italic text-gray-600">No options yet — add at least one.</p>
                                        @else
                                            @foreach ($newRegistrationField['options'] as $j => $opt)
                                                <div wire:key="reg-new-opt-{{ $j }}"
                                                    class="grid items-start gap-2 md:grid-cols-[1fr_1fr_1fr_auto]">
                                                    <div>
                                                        <input type="text" wire:model="newRegistrationField.options.{{ $j }}.value" placeholder="value"
                                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                                        @error('newRegistrationField.options.'.$j.'.value') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                                    </div>
                                                    <input type="text" wire:model="newRegistrationField.options.{{ $j }}.label_en" placeholder="Label (EN)"
                                                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                                    <input type="text" wire:model="newRegistrationField.options.{{ $j }}.label_ne" placeholder="Label (NE)"
                                                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                                    <button type="button" wire:click="removeRegistrationFieldOption({{ $j }})" title="Remove option"
                                                        class="inline-flex h-[34px] items-center justify-center rounded-lg border border-red-900 px-2 text-status-danger transition hover:bg-red-900/30">
                                                        <i class="ph ph-trash"></i>
                                                    </button>
                                                </div>
                                            @endforeach
                                        @endif
                                    </div>
                                @endif

                                <div class="flex justify-end">
                                    <button type="button" wire:click="createRegistrationField"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 px-3 py-1.5 text-xs font-semibold text-gray-200 transition hover:border-brand-primary hover:text-white">
                                        <i class="ph ph-plus text-sm"></i> Create &amp; Assign Field
                                    </button>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="rounded-lg border border-gray-800 bg-gray-950/40 px-4 py-3 text-xs text-gray-500">
                            <i class="ph ph-info mr-1"></i>
                            Save this registration type with a backing membership type first — then its registration
                            fields can be assigned and created here.
                        </div>
                    @endif

                    {{-- ── Required documents ────────────────────────────────────
                         For a SAVED registration type that already has a backing
                         membership type, assign/unassign existing document types
                         and create new ones (auto-assigned to this type). Gated on
                         canManageRequiredDocuments — same guard as the fields above. --}}
                    @if ($this->canManageRequiredDocuments)
                        <div class="space-y-4 rounded-lg border border-gray-800 bg-gray-950/40 p-4">
                            <div>
                                <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-400">
                                    <i class="ph ph-files mr-1"></i> Required Documents
                                </h4>
                                <p class="mt-1 text-xs text-gray-500">
                                    Toggle which documents applicants of this type must upload.
                                    Changes save immediately.
                                </p>
                            </div>

                            {{-- Assign / unassign existing document types --}}
                            @if (empty($requiredDocuments))
                                <p class="rounded-lg border border-dashed border-gray-800 px-4 py-6 text-center text-xs text-gray-500">
                                    No document types exist yet. Create the first one below.
                                </p>
                            @else
                                <div class="divide-y divide-gray-800 overflow-hidden rounded-lg border border-gray-800">
                                    @foreach ($requiredDocuments as $doc)
                                        <div wire:key="req-doc-{{ $doc['id'] }}"
                                            class="flex items-center justify-between gap-3 bg-gray-900 px-3 py-2.5">
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-2">
                                                    <span class="truncate text-sm font-medium text-white">{{ $doc['name_en'] ?: $doc['code'] }}</span>
                                                    @unless ($doc['is_active'])
                                                        <span class="shrink-0 rounded border border-gray-700 bg-gray-800 px-1.5 py-0.5 text-[10px] text-gray-500">Inactive</span>
                                                    @endunless
                                                </div>
                                                <div class="text-[11px] text-gray-500">
                                                    {{ $doc['code'] }}
                                                    @if (! empty($doc['allowed_mime']))
                                                        · {{ $doc['allowed_mime'] }}
                                                    @endif
                                                    · max {{ $doc['max_size_kb'] }} KB
                                                </div>
                                            </div>
                                            <label class="inline-flex shrink-0 cursor-pointer items-center gap-2 text-xs text-gray-300">
                                                <input type="checkbox"
                                                    @checked($doc['applies'])
                                                    wire:click="toggleRequiredDocument({{ $doc['id'] }})"
                                                    class="rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                                                <span>{{ $doc['applies'] ? 'Required' : 'Require' }}</span>
                                            </label>
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            {{-- Create a new document type, auto-assigned to this type --}}
                            <div class="space-y-3 rounded-lg border border-dashed border-gray-800 p-3">
                                <h5 class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">
                                    <i class="ph ph-plus mr-1"></i> New document type
                                </h5>

                                <div class="grid gap-3 md:grid-cols-2">
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Code (snake_case) <span class="text-status-danger">*</span></label>
                                        <input type="text" wire:model="newDocument.code" placeholder="e.g. citizenship_copy"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                        @error('newDocument.code') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Name (EN) <span class="text-status-danger">*</span></label>
                                        <input type="text" wire:model="newDocument.name_en"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                        @error('newDocument.name_en') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                    </div>
                                </div>

                                <div class="grid gap-3 md:grid-cols-2">
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Name (NE)</label>
                                        <input type="text" wire:model="newDocument.name_ne"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                        @error('newDocument.name_ne') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Max size (KB) <span class="text-status-danger">*</span></label>
                                        <input type="number" wire:model="newDocument.max_size_kb" min="256" max="8192" step="1"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                        <p class="text-[11px] text-gray-600">Between 256 and 8192 KB.</p>
                                        @error('newDocument.max_size_kb') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                    </div>
                                </div>

                                <div class="grid gap-3 md:grid-cols-2">
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Description (EN)</label>
                                        <textarea rows="2" wire:model="newDocument.description_en"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"></textarea>
                                    </div>
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Description (NE)</label>
                                        <textarea rows="2" wire:model="newDocument.description_ne"
                                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"></textarea>
                                    </div>
                                </div>

                                <div class="space-y-1">
                                    <label class="text-[11px] font-medium uppercase tracking-wide text-gray-500">Allowed MIME types</label>
                                    <input type="text" wire:model="newDocument.allowed_mime" placeholder="image/jpeg,image/png,application/pdf"
                                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                    <p class="text-[11px] text-gray-600">Comma separated. Leave blank to accept all.</p>
                                    @error('newDocument.allowed_mime') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                </div>

                                <div class="flex justify-end">
                                    <button type="button" wire:click="createRequiredDocument"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 px-3 py-1.5 text-xs font-semibold text-gray-200 transition hover:border-brand-primary hover:text-white">
                                        <i class="ph ph-plus text-sm"></i> Create &amp; Require Document
                                    </button>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="rounded-lg border border-gray-800 bg-gray-950/40 px-4 py-3 text-xs text-gray-500">
                            <i class="ph ph-info mr-1"></i>
                            Save this registration type with a backing membership type first — then its required
                            documents can be assigned and created here.
                        </div>
                    @endif
                @endif

                <div class="flex items-center justify-end gap-2 border-t border-gray-800 pt-4">
                    <button type="button" wire:click="resetForm"
                        class="inline-flex items-center gap-2 rounded-lg border border-gray-700 px-4 py-2 text-sm font-medium text-gray-300 transition hover:bg-gray-800">
                        Cancel
                    </button>
                    <button type="submit"
                        class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                        <i class="ph ph-floppy-disk text-base"></i> {{ $editingId ? 'Update Type' : 'Create Type' }}
                    </button>
                </div>
            </form>
        </div>
    @endif

    {{-- Drag-and-drop reorder for the curated field-builder rows. Mirrors the
         BusinessDirectory FieldsConfig pattern but operates on the in-memory
         working copy: it sends the new index order to reorderFields(), which
         rebuilds $fieldSchema server-side. The up/down arrows are the no-JS
         accessible fallback (they call moveFieldUp/moveFieldDown directly). --}}
    @script
    <script>
        const bindMemberTypeFieldDnd = () => {
            const list = document.getElementById('member-type-field-rows');
            if (!list || list.dataset.dndBound === '1') return;
            list.dataset.dndBound = '1';

            let draggedEl = null;

            const rows = () => [...list.querySelectorAll('[data-field-index]')];
            const clearOutlines = () => rows().forEach(el =>
                el.classList.remove('outline', 'outline-2', 'outline-brand-primary'));

            // Only start a drag from the grip handle, so the input fields stay
            // selectable/editable.
            list.addEventListener('mousedown', (e) => {
                const handle = e.target.closest('[data-field-drag-handle]');
                const row = e.target.closest('[data-field-index]');
                if (handle && row) row.setAttribute('draggable', 'true');
            });
            list.addEventListener('mouseup', () => rows().forEach(r => r.removeAttribute('draggable')));

            list.addEventListener('dragstart', (e) => {
                const row = e.target.closest('[data-field-index]');
                if (!row) return;
                draggedEl = row;
                row.style.opacity = '0.5';
                e.dataTransfer.effectAllowed = 'move';
            });

            list.addEventListener('dragend', () => {
                if (draggedEl) draggedEl.style.opacity = '';
                draggedEl = null;
                clearOutlines();
                rows().forEach(r => r.removeAttribute('draggable'));
            });

            list.addEventListener('dragover', (e) => {
                e.preventDefault();
                const target = e.target.closest('[data-field-index]');
                if (!target || target === draggedEl) return;
                clearOutlines();
                target.classList.add('outline', 'outline-2', 'outline-brand-primary');
            });

            list.addEventListener('drop', (e) => {
                e.preventDefault();
                const target = e.target.closest('[data-field-index]');
                if (!target || !draggedEl || target === draggedEl) return;

                const current = rows();
                const draggedIdx = current.indexOf(draggedEl);
                const targetIdx = current.indexOf(target);
                if (draggedIdx === -1 || targetIdx === -1) return;

                if (targetIdx > draggedIdx) {
                    target.after(draggedEl);
                } else {
                    target.before(draggedEl);
                }

                const orderedIndexes = rows().map(el => parseInt(el.dataset.fieldIndex, 10));
                $wire.call('reorderFields', orderedIndexes);
            });
        };

        bindMemberTypeFieldDnd();
        // Re-bind after Livewire morphs replace the field rows.
        Livewire.hook('morph.updated', () => bindMemberTypeFieldDnd());
    </script>
    @endscript
</div>
