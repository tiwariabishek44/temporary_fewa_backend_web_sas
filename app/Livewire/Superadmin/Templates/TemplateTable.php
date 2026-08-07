<?php

namespace App\Livewire\Superadmin\Templates;

use App\Models\SeedTemplate;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class TemplateTable extends Component
{
    use WithPagination;

    public string $search = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function makeDefault(int $id): void
    {
        SeedTemplate::on('central')->where('is_default', true)->update(['is_default' => false]);
        SeedTemplate::on('central')->whereKey($id)->update(['is_default' => true]);

        session()->flash('message', 'Default template updated.');
    }

    public function delete(int $id): void
    {
        $template = SeedTemplate::on('central')->find($id);
        if ($template === null) {
            return;
        }

        if ($template->is_default) {
            session()->flash('error', 'Cannot delete the default template. Promote another template first.');
            return;
        }

        $template->delete();
        session()->flash('message', "Template '{$template->name}' deleted.");
    }

    public function render(): View
    {
        $query = SeedTemplate::on('central')->orderByDesc('is_default')->orderBy('name');

        if ($this->search !== '') {
            $query->where('name', 'like', '%' . $this->search . '%');
        }

        return view('livewire.superadmin.templates.template-table', [
            'templates' => $query->paginate(25),
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Templates',
        ]);
    }
}
