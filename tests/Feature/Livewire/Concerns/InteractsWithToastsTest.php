<?php

namespace Tests\Feature\Livewire\Concerns;

use App\Livewire\Concerns\InteractsWithToasts;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\Livewire;
use Tests\TestCase;

class InteractsWithToastsTest extends TestCase
{
    public function test_success_toast_dispatches_and_resets_properties(): void
    {
        Livewire::test(ToastProbeComponent::class)
            ->set('name', 'Example')
            ->call('submit')
            ->assertSet('name', '')
            ->assertDispatched('notify', function (string $event, array $payload): bool {
                return $event === 'notify'
                    && ($payload['type'] ?? null) === 'success'
                    && ($payload['message'] ?? null) === 'Saved!'
                    && ($payload['reset'] ?? false) === true;
            });
    }

    public function test_error_toast_leaves_properties_intact(): void
    {
        Livewire::test(ToastProbeComponent::class)
            ->set('name', 'Example')
            ->call('error')
            ->assertSet('name', 'Example')
            ->assertDispatched('notify', function (string $event, array $payload): bool {
                return $event === 'notify'
                    && ($payload['type'] ?? null) === 'error'
                    && ($payload['reset'] ?? true) === false;
            });
    }
}

class ToastProbeComponent extends Component
{
    use InteractsWithToasts;

    public string $name = '';

    protected bool $toastResetOnSuccess = true;

    protected array $toastResetProperties = ['name'];

    public function submit(): void
    {
        $this->toastSuccess('Saved!');
    }

    public function error(): void
    {
        $this->toastError('Failed!');
    }

    public function render(): View
    {
        return view('tests.blank');
    }
}
