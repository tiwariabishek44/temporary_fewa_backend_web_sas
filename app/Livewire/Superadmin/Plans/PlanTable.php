<?php

namespace App\Livewire\Superadmin\Plans;

use App\Models\Plan;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class PlanTable extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

    protected $paginationTheme = 'tailwind';

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function toggleActive(int $planId): void
    {
        $plan = Plan::findOrFail($planId);
        $plan->update(['is_active' => ! $plan->is_active]);

        session()->flash('message', "Plan '{$plan->name}' " . ($plan->is_active ? 'activated' : 'deactivated') . '.');
    }

    public function delete(int $planId): void
    {
        $plan = Plan::findOrFail($planId);

        if ($plan->subscriptions()->exists()) {
            session()->flash('error', "Plan '{$plan->name}' has active subscriptions and cannot be deleted. Deactivate instead.");

            return;
        }

        $name = $plan->name;
        $plan->delete();

        session()->flash('message', "Plan '{$name}' deleted.");
    }

    public function render(): View
    {
        $plans = Plan::query()
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->where('name', 'like', '%' . $this->search . '%')
                        ->orWhere('slug', 'like', '%' . $this->search . '%');
                });
            })
            ->when($this->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->withCount('subscriptions')
            ->orderBy('sort_order')
            ->orderBy('price_monthly')
            ->paginate(15);

        return view('livewire.superadmin.plans.plan-table', [
            'plans' => $plans,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Subscription Plans',
        ]);
    }
}
