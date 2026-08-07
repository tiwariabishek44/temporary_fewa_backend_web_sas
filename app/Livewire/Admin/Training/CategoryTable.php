<?php

namespace App\Livewire\Admin\Training;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\TrainingCategory;
use Livewire\Component;
use Livewire\WithPagination;

class CategoryTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public function deleteCategory(int $id): void
    {
        $cat = TrainingCategory::query()->findOrFail($id);

        if ($cat->trainings()->exists()) {
            $this->toastError('Cannot delete: trainings still belong to this category.');

            return;
        }

        $cat->delete();
        $this->toastSuccess('Category deleted.');
    }

    public function render()
    {
        return view('livewire.admin.training.category-table', [
            'categories' => TrainingCategory::query()
                ->orderBy('order_index')
                ->orderBy('id')
                ->paginate(20),
        ])->layout('layouts.dashboard', ['title' => __('training.title_categories')]);
    }
}
