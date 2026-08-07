<?php

namespace App\Livewire\Superadmin\Templates;

use App\Models\SeedTemplate;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

class TemplateForm extends Component
{
    public ?int $templateId = null;

    public string $name = '';

    public ?string $description = null;

    public bool $is_default = false;

    /** @var array<int, string> */
    public array $selectedSeeders = [];

    public bool $editing = false;

    public function mount(?string $template = null): void
    {
        if ($template !== null) {
            $model = SeedTemplate::on('central')->findOrFail($template);
            $this->templateId = $model->id;
            $this->name = $model->name;
            $this->description = $model->description;
            $this->is_default = (bool) $model->is_default;
            $this->selectedSeeders = $model->seeders();
            $this->editing = true;
        } else {
            // Pre-populate the catalog with the platform default for new templates.
            $this->selectedSeeders = SeedTemplate::defaultSeederList();
        }
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('central.seed_templates', 'name')->ignore($this->templateId)],
            'description' => ['nullable', 'string', 'max:500'],
            'is_default' => ['boolean'],
            'selectedSeeders' => ['array'],
            'selectedSeeders.*' => ['string', Rule::in(SeedTemplate::availableSeeders())],
        ]);

        $payload = [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'is_default' => (bool) $validated['is_default'],
            'config' => ['seeders' => array_values($validated['selectedSeeders'] ?? [])],
        ];

        if ($this->editing) {
            $template = SeedTemplate::on('central')->findOrFail($this->templateId);
            $template->update($payload);
        } else {
            $template = SeedTemplate::create($payload);
        }

        if ($payload['is_default']) {
            SeedTemplate::on('central')->where('id', '!=', $template->id)->update(['is_default' => false]);
        }

        session()->flash('message', "Template '{$template->name}' saved.");

        $this->redirect(route('superadmin.templates.index'), navigate: true);
    }

    public function render(): View
    {
        return view('livewire.superadmin.templates.template-form', [
            'availableSeeders' => SeedTemplate::availableSeeders(),
            'defaultSeederList' => SeedTemplate::defaultSeederList(),
        ])->layout('layouts.superadmin-dashboard', [
            'title' => $this->editing ? 'Edit template' : 'New template',
        ]);
    }
}
