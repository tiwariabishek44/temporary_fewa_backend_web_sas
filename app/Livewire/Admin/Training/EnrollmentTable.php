<?php

namespace App\Livewire\Admin\Training;

use App\Models\Training;
use App\Models\TrainingEnrollment;
use Livewire\Component;
use Livewire\WithPagination;

class EnrollmentTable extends Component
{
    use WithPagination;

    public int $trainingId;

    public string $filter = 'all'; // all | completed | pending

    public Training $training;

    public function mount(int $trainingId): void
    {
        $this->trainingId = $trainingId;
        $this->training = Training::query()->findOrFail($trainingId);
    }

    public function render()
    {
        $enrollments = TrainingEnrollment::query()
            ->where('training_id', $this->trainingId)
            ->with(['user', 'member', 'certificateIssue.file'])
            ->when($this->filter === 'completed', fn ($q) => $q->whereNotNull('completed_at'))
            ->when($this->filter === 'pending', fn ($q) => $q->whereNull('completed_at'))
            ->latest('enrolled_at')
            ->paginate(50);

        return view('livewire.admin.training.enrollment-table', compact('enrollments'))
            ->layout('layouts.dashboard', ['title' => __('training.title_enrollments')]);
    }
}
