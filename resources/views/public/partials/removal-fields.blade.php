{{-- Shared form fields for both removal pages. --}}
<div>
    <label class="block text-sm font-semibold text-text">{{ __('removal.form.name') }}</label>
    <input type="text" name="name" value="{{ old('name') }}" required
        class="mt-2 w-full rounded-lg border-2 border-border px-4 py-3 text-sm transition-colors focus:border-brand-primary focus:outline-none focus:ring-4 focus:ring-brand-primary/10">
    @error('name')
        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
    @enderror
</div>

<div>
    <label class="block text-sm font-semibold text-text">{{ __('removal.form.phone') }}</label>
    <input type="text" name="phone" value="{{ old('phone') }}" required
        class="mt-2 w-full rounded-lg border-2 border-border px-4 py-3 text-sm transition-colors focus:border-brand-primary focus:outline-none focus:ring-4 focus:ring-brand-primary/10">
    <p class="mt-1 text-xs text-text-muted">{{ __('removal.form.phone_help') }}</p>
    @error('phone')
        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
    @enderror
</div>

<div>
    <label class="block text-sm font-semibold text-text">{{ __('removal.form.email') }}</label>
    <input type="email" name="email" value="{{ old('email') }}"
        class="mt-2 w-full rounded-lg border-2 border-border px-4 py-3 text-sm transition-colors focus:border-brand-primary focus:outline-none focus:ring-4 focus:ring-brand-primary/10">
    @error('email')
        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
    @enderror
</div>

<div>
    <label class="block text-sm font-semibold text-text">{{ __('removal.form.reason') }}</label>
    <textarea name="reason" rows="5" required
        class="mt-2 w-full rounded-lg border-2 border-border px-4 py-3 text-sm transition-colors focus:border-brand-primary focus:outline-none focus:ring-4 focus:ring-brand-primary/10">{{ old('reason') }}</textarea>
    @error('reason')
        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
    @enderror
</div>

{{-- Honeypot: visually hidden, must stay empty. --}}
<div class="hidden" aria-hidden="true">
    <label>Website
        <input type="text" name="website" value="{{ old('website') }}" tabindex="-1" autocomplete="off">
    </label>
</div>
