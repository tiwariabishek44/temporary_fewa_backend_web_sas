<?php

namespace App\Livewire\Admin\Dashboard;

use App\Models\AdminNote;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class DashboardNotes extends Component
{
    public bool $showModal = false;

    public string $newTitle = '';

    public string $newBody = '';

    public function openModal(): void
    {
        $this->showModal = true;
        $this->newTitle = '';
        $this->newBody = '';
        $this->resetValidation();
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->newTitle = '';
        $this->newBody = '';
        $this->resetValidation();
    }

    public function addNote(): void
    {
        $this->validate([
            'newTitle' => ['required', 'string', 'max:255'],
            'newBody' => ['nullable', 'string', 'max:5000'],
        ]);

        $adminId = auth('admin')->id();

        AdminNote::query()
            ->where('admin_user_id', $adminId)
            ->increment('order_index');

        AdminNote::create([
            'admin_user_id' => $adminId,
            'title' => trim($this->newTitle),
            'body' => trim($this->newBody) ?: null,
            'order_index' => 0,
        ]);

        $this->closeModal();
    }

    public function render(): View
    {
        $notes = AdminNote::query()
            ->where('admin_user_id', auth('admin')->id())
            ->orderBy('order_index')
            ->take(8)
            ->get();

        return view('livewire.admin.dashboard.dashboard-notes', [
            'notes' => $notes,
        ]);
    }
}
