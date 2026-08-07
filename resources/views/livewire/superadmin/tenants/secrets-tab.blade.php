<div class="space-y-6">
    <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">
                    <i class="ph ph-bell-ringing mr-1"></i> Firebase Cloud Messaging
                </h3>
                <p class="mt-1 text-sm text-gray-500">
                    Service account JSON is encrypted at rest with the app key and never displayed once saved.
                    Required for push notifications to mobile devices on this tenant.
                </p>
            </div>
            @if ($fcmConfigured)
                <span class="inline-flex shrink-0 items-center gap-2 rounded-full border border-status-success bg-emerald-900/40 px-3 py-1 text-xs font-medium text-status-success">
                    <span class="size-2 rounded-full bg-status-success"></span> Configured
                </span>
            @else
                <span class="inline-flex shrink-0 items-center gap-2 rounded-full border border-status-warning bg-amber-900/40 px-3 py-1 text-xs font-medium text-status-warning">
                    <span class="size-2 rounded-full bg-status-warning"></span> Not configured
                </span>
            @endif
        </div>

        @if (session()->has('message'))
            <div class="mt-4 rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-2 text-sm text-status-success">
                {{ session('message') }}
            </div>
        @endif

        <form wire:submit="saveFcm" class="mt-5 space-y-4">
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-300">Project ID</label>
                <input type="text" wire:model="fcmProjectId"
                    placeholder="e.g. namf-prod"
                    class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 font-mono text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary" />
                @error('fcmProjectId')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
                <p class="mt-1 text-xs text-gray-500">
                    Found in Firebase console → Project settings → General → Project ID.
                </p>
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium text-gray-300">Service account JSON</label>
                {{-- data-skip-autosave: PRE-EMPTIVE — the full Firebase service-account
                     JSON, private_key included. This page is not captured today only
                     because layouts/superadmin-dashboard.blade.php omits
                     data-autosave-root; admin-autosave.js is still bundled and init()
                     still runs here, bailing solely on that missing attribute. Since
                     isConfidentialKey('fcmJson') is false, adding the marker to the
                     superadmin layout would ship a private key to localStorage with
                     nothing to catch it. This attribute is that catch. --}}
                <textarea wire:model.lazy="fcmJson" rows="10" data-skip-autosave
                    placeholder='{"type":"service_account","project_id":"...","private_key":"-----BEGIN PRIVATE KEY-----\n..."}'
                    class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 font-mono text-xs text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"></textarea>
                @error('fcmJson')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
                <p class="mt-1 text-xs text-gray-500">
                    Firebase console → Project settings → Service accounts → Generate new private key.
                    Paste the entire JSON file contents. The previous value (if any) will be replaced and audited.
                </p>
            </div>

            <div class="flex items-center justify-between border-t border-gray-800 pt-4">
                @if ($fcmConfigured)
                    <button type="button" wire:click="clearFcm"
                        wire:confirm="Remove FCM credentials for this tenant? Push notifications will be disabled until re-configured."
                        class="inline-flex items-center gap-2 rounded-lg border border-red-800 px-3 py-1.5 text-sm font-medium text-status-danger transition hover:bg-red-900/30">
                        <i class="ph ph-trash text-base"></i> Clear credentials
                    </button>
                @else
                    <span></span>
                @endif

                <button type="submit"
                    class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary disabled:cursor-not-allowed disabled:opacity-60"
                    wire:loading.attr="disabled" wire:target="saveFcm">
                    <i class="ph ph-floppy-disk text-base" wire:loading.remove wire:target="saveFcm"></i>
                    <i class="ph ph-circle-notch ph-spin text-base" wire:loading wire:target="saveFcm"></i>
                    <span wire:loading.remove wire:target="saveFcm">Save credentials</span>
                    <span wire:loading wire:target="saveFcm">Saving…</span>
                </button>
            </div>
        </form>
    </div>

    <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
        <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">
            <i class="ph ph-info mr-1"></i> How it works
        </h3>
        <ul class="mt-3 space-y-2 text-sm text-gray-400">
            <li class="flex gap-2">
                <i class="ph ph-arrow-right mt-0.5 text-gray-600"></i>
                JSON is encrypted with <code class="text-gray-300">APP_KEY</code> and stored inside <code class="text-gray-300">tenants.data-&gt;secrets</code>.
            </li>
            <li class="flex gap-2">
                <i class="ph ph-arrow-right mt-0.5 text-gray-600"></i>
                On send, it is materialized to a <code class="text-gray-300">0600</code> file under <code class="text-gray-300">storage/app/tenant_runtime/&lt;tenant&gt;/</code>, used to mint a Google OAuth2 token, then cached for ~50&nbsp;min.
            </li>
            <li class="flex gap-2">
                <i class="ph ph-arrow-right mt-0.5 text-gray-600"></i>
                Tenants without FCM configured silently skip push delivery — other channels (in-app, SMS, email) still work.
            </li>
            <li class="flex gap-2">
                <i class="ph ph-arrow-right mt-0.5 text-gray-600"></i>
                Every create/update/clear is recorded in <code class="text-gray-300">tenant_secret_audits</code>.
            </li>
        </ul>
    </div>
</div>
