<?php

namespace App\Livewire\Concerns;

trait InteractsWithToasts
{
    protected function toastSuccess(string $message, array $options = []): void
    {
        $detail = $options['detail'] ?? null;
        $duration = $options['duration'] ?? null;
        $shouldReset = $options['reset'] ?? $this->shouldResetToastOnSuccess();
        $properties = $options['properties'] ?? null;

        $didReset = false;
        if ($shouldReset) {
            $didReset = $this->resetToastProperties($properties);
        }

        $this->dispatch('notify',
            type: 'success',
            message: $message,
            detail: $detail,
            duration: $duration,
            reset: $didReset
        );
    }

    protected function toastError(string $message, array $options = []): void
    {
        $detail = $options['detail'] ?? null;
        $duration = $options['duration'] ?? null;

        $this->dispatch('notify',
            type: 'error',
            message: $message,
            detail: $detail,
            duration: $duration,
            reset: false
        );
    }

    protected function toastWarning(string $message, array $options = []): void
    {
        $detail = $options['detail'] ?? null;
        $duration = $options['duration'] ?? null;

        $this->dispatch('notify',
            type: 'warning',
            message: $message,
            detail: $detail,
            duration: $duration,
            reset: false
        );
    }

    protected function toastInfo(string $message, array $options = []): void
    {
        $detail = $options['detail'] ?? null;
        $duration = $options['duration'] ?? null;

        $this->dispatch('notify',
            type: 'info',
            message: $message,
            detail: $detail,
            duration: $duration,
            reset: false
        );
    }

    protected function shouldResetToastOnSuccess(): bool
    {
        return property_exists($this, 'toastResetOnSuccess')
            ? (bool) $this->toastResetOnSuccess
            : false;
    }

    /**
     * @return array<int, string>|null
     */
    protected function defaultToastResetProperties(): ?array
    {
        if (property_exists($this, 'toastResetProperties') && is_array($this->toastResetProperties)) {
            return $this->toastResetProperties;
        }

        return null;
    }

    private function resetToastProperties(?array $properties): bool
    {
        $resolved = $this->resolveToastResetProperties($properties);

        if ($resolved === null) {
            return false;
        }

        if ($resolved === ['*']) {
            $this->reset();
            $this->afterToastResetHook(null);

            return true;
        }

        if ($resolved === []) {
            return false;
        }

        $this->reset($resolved);
        $this->afterToastResetHook($resolved);

        return true;
    }

    private function resolveToastResetProperties(?array $properties): ?array
    {
        if ($properties !== null) {
            return $properties;
        }

        $default = $this->defaultToastResetProperties();
        if ($default !== null) {
            return $default;
        }

        if ($this->shouldResetToastOnSuccess()) {
            return ['*'];
        }

        return null;
    }

    /**
     * @param  array<int, string>|null  $properties
     */
    private function afterToastResetHook(?array $properties): void
    {
        if (method_exists($this, 'afterToastReset')) {
            $this->afterToastReset($properties);
        }
    }
}
