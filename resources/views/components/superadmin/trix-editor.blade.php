@props([
    'field',        // Livewire property name to bind (e.g. "legalPrivacyBody")
    'value' => '',  // current HTML body (server-rendered initial state)
    'editorId',     // unique id pairing <trix-editor> with its hidden <input>
    'uploadUrl' => null, // POST endpoint for image attachments; null = attachments rejected
    // Classes for the <noscript> fallback <textarea>. Defaults to the superadmin
    // dark surface; pass design-token classes (e.g. "border-border bg-surface
    // text-text") when embedding on a light tenant-admin page so the JS-off
    // fallback doesn't render a black box.
    'noscriptClass' => 'border-gray-700 bg-gray-800 text-gray-200',
])

{{--
    Livewire-safe Trix editor.

    - The <trix-editor> + its paired hidden <input> live inside a wire:ignore
      container so Livewire re-renders never wipe the editor DOM.
    - An Alpine wrapper entangles the Livewire property. On init it seeds the
      editor with the persisted HTML; on every `trix-change` it writes the
      editor's HTML back into the entangled property (which Trix also mirrors
      into the paired hidden input).
    - A $watch on the entangled value re-loads the editor ONLY when the server
      pushes a different value (e.g. the save handler stored a sanitized body),
      guarding against feedback loops by comparing against current editor HTML.
    - Attachments: without uploadUrl every file drop is rejected (prevents Trix
      embedding base64 blobs that the sanitizer would store verbatim). With
      uploadUrl, images ≤5MB upload via fetch and the attachment URL is swapped
      to the stored /storage/... path; failures remove the attachment.
    - In-flight uploads: pendingUploads tracks active fetches; a $watch emits a
      `trix-uploads-pending` window event (detail.pending bool) so the parent
      blade can disable Save until every image finishes — saving mid-upload
      would persist a base64 data: URI that Purifier strips into a broken <img>.
    - Degrades to a plain <textarea> bound with wire:model when JS is disabled.
--}}
<div
    x-data="{
        body: @entangle($field).live,
        syncing: false,
        uploadUrl: @js($uploadUrl),
        csrf: @js(csrf_token()),
        pendingUploads: 0,
        init() {
            const editor = this.$refs.editor;
            const input = this.$refs.input;

            // Seed the editor with the server-provided initial value.
            if (editor && editor.editor && input.value) {
                editor.editor.loadHTML(input.value);
            }

            editor.addEventListener('trix-change', () => {
                if (this.syncing) return;
                this.body = input.value;
            });

            // When the server pushes a changed value, reflect it into the editor
            // without bouncing it straight back through trix-change.
            this.$watch('body', (val) => {
                const current = input.value;
                if ((val ?? '') === current) return;
                this.syncing = true;
                editor.editor.loadHTML(val ?? '');
                this.$nextTick(() => { this.syncing = false; });
            });

            editor.addEventListener('trix-file-accept', (e) => {
                if (!this.uploadUrl) { e.preventDefault(); return; }
                const ok = e.file
                    && ['image/jpeg', 'image/png', 'image/webp'].includes(e.file.type)
                    && e.file.size <= 5 * 1024 * 1024;
                if (!ok) e.preventDefault();
            });

            editor.addEventListener('trix-attachment-add', (e) => {
                const attachment = e.attachment;
                if (!this.uploadUrl || !attachment.file) return;

                const data = new FormData();
                data.append('file', attachment.file);

                this.pendingUploads++;
                fetch(this.uploadUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.csrf, 'Accept': 'application/json' },
                    body: data,
                })
                    .then((r) => { if (!r.ok) throw new Error('upload failed'); return r.json(); })
                    .then(({ url }) => {
                        attachment.setUploadProgress(100);
                        attachment.setAttributes({ url: url, href: url });
                    })
                    .catch(() => { attachment.remove(); window.dispatchEvent(new CustomEvent('trix-upload-failed')); })
                    .finally(() => { this.pendingUploads--; });
            });

            // Expose in-flight upload state so the parent blade can disable Save
            // until every dropped image has finished uploading — otherwise the
            // body still holds a base64 data: URI that Purifier strips on save.
            this.$watch('pendingUploads', (n) => {
                window.dispatchEvent(new CustomEvent('trix-uploads-pending', { detail: { pending: n > 0 } }));
            });
        },
    }"
>
    <noscript>
        <textarea wire:model="{{ $field }}" rows="12"
            class="w-full rounded-lg border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary {{ $noscriptClass }}">{{ $value }}</textarea>
    </noscript>

    <div wire:ignore>
        <input id="{{ $editorId }}" type="hidden" x-ref="input" value="{{ $value }}">
        <trix-editor input="{{ $editorId }}" x-ref="editor"></trix-editor>
    </div>

    @error($field)
        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
    @enderror
</div>
