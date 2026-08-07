<?php

namespace App\Livewire\Admin\Training;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Training;
use Livewire\Component;
use Livewire\WithPagination;

class TrainingTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public ?string $search = null;

    public function deleteTraining(int $id): void
    {
        Training::query()->findOrFail($id)->delete();
        $this->toastSuccess('Training deleted.');
    }

    public function render()
    {
        $trainings = Training::query()
            ->with('category')
            ->when($this->search, fn ($q) => $q->where('title_en', 'like', "%{$this->search}%"))
            ->orderBy('order_index')
            ->orderByDesc('id')
            ->paginate(20);

        return view('livewire.admin.training.training-table', compact('trainings'))
            ->layout('layouts.dashboard', ['title' => __('training.title')]);
    }
}
