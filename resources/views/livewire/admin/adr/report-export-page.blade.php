<div class="max-w-2xl space-y-4">
    {{-- Back link --}}
    <div>
        <a href="{{ route('admin.adr.reports.index') }}"
           class="inline-flex items-center gap-1 text-xs font-semibold text-brand-primary hover:underline">
            <i class="ph ph-arrow-left"></i>
            Back to ADR Reports
        </a>
    </div>

    {{-- Export card --}}
    <div class="border border-border bg-white shadow-sm">
        <div class="px-4 py-3">
            <span class="inline-flex items-center border-b-2 border-brand-primary px-1 py-1.5 text-sm font-semibold text-brand-primary">
                Export ADR Reports (CSV)
            </span>
        </div>

        <div class="border-t border-border"></div>

        {{--
            Plain HTML GET form submits directly to the ExportController route,
            bypassing Livewire's wire protocol so the browser handles the
            streaming CSV response natively.
        --}}
        <form method="GET" action="{{ $downloadUrl }}" class="space-y-4 p-4">
            @csrf

            {{-- Status filter --}}
            <div>
                <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    Status
                </label>
                <x-admin.select name="statusFilter"
                        class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s['value'] }}">{{ $s['label'] }}</option>
                    @endforeach
                </x-admin.select>
            </div>

            {{-- Seriousness filter --}}
            <div>
                <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    Seriousness
                </label>
                <x-admin.select name="seriousnessFilter"
                        class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">All</option>
                    @foreach ($seriousness as $s)
                        <option value="{{ $s['value'] }}">{{ $s['label'] }}</option>
                    @endforeach
                </x-admin.select>
            </div>

            {{-- Date range --}}
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        From Date
                    </label>
                    <input type="date" name="dateFrom"
                           class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        To Date
                    </label>
                    <input type="date" name="dateTo"
                           class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
            </div>

            <div class="border-t border-border pt-4">
                <button type="submit"
                        class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600">
                    <i class="ph ph-download-simple"></i>
                    Generate CSV
                </button>
                <p class="mt-2 text-xs text-text-muted">
                    The CSV will include all matching reports ordered by submission date (newest first).
                    Empty filters include all records.
                </p>
            </div>
        </form>
    </div>
</div>
