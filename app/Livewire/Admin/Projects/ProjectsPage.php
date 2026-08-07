<?php

namespace App\Livewire\Admin\Projects;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Project;
use App\Models\ProjectType;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class ProjectsPage extends Component
{
    use InteractsWithToasts;

    #[Url(except: 'projects')]
    public string $tab = 'projects';

    // ── Project Types ──
    public string $typeLabel = '';
    public ?int $editingTypeId = null;
    public string $editingTypeLabel = '';

    // ── Projects ──
    public bool $showCreateForm = false;
    public string $projectTitle = '';
    public ?int $projectTypeId = null;
    public string $projectDescription = '';
    public ?string $projectStartDate = null;
    public ?string $projectDeadline = null;

    public ?int $editingProjectId = null;
    public string $editingProjectTitle = '';
    public ?int $editingProjectTypeId = null;
    public string $editingProjectDescription = '';
    public ?string $editingProjectStartDate = null;
    public ?string $editingProjectDeadline = null;

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['projects', 'project-types'], true)) {
            $this->tab = $tab;
            $this->resetForms();
        }
    }

    // ── Project Type CRUD ──

    public function addType(): void
    {
        $this->validate([
            'typeLabel' => ['required', 'string', 'max:150'],
        ]);

        ProjectType::create([
            'label_en' => trim($this->typeLabel),
        ]);

        $this->typeLabel = '';
        $this->toastSuccess(__('projects.type_created'));
    }

    public function startEditingType(int $id): void
    {
        $type = ProjectType::find($id);
        if (! $type) {
            return;
        }

        $this->editingTypeId = $id;
        $this->editingTypeLabel = $type->label_en;
    }

    public function saveType(): void
    {
        if (! $this->editingTypeId) {
            return;
        }

        $this->validate([
            'editingTypeLabel' => ['required', 'string', 'max:150'],
        ]);

        $type = ProjectType::find($this->editingTypeId);
        if ($type) {
            $type->update([
                'label_en' => trim($this->editingTypeLabel),
            ]);
            $this->toastSuccess(__('projects.type_updated'));
        }

        $this->cancelEditType();
    }

    public function cancelEditType(): void
    {
        $this->editingTypeId = null;
        $this->editingTypeLabel = '';
    }

    public function deleteType(int $id): void
    {
        ProjectType::find($id)?->delete();
        $this->toastSuccess(__('projects.type_deleted'));
    }

    // ── Project CRUD ──

    public function toggleCreateForm(): void
    {
        $this->showCreateForm = ! $this->showCreateForm;
        if (! $this->showCreateForm) {
            $this->resetProjectForm();
        }
    }

    public function addProject(): void
    {
        $this->validate([
            'projectTitle' => ['required', 'string', 'max:255'],
            'projectTypeId' => ['nullable', 'exists:project_types,id'],
            'projectDescription' => ['nullable', 'string', 'max:5000'],
            'projectStartDate' => ['nullable', 'date'],
            'projectDeadline' => ['nullable', 'date'],
        ]);

        Project::create([
            'title' => trim($this->projectTitle),
            'project_type_id' => $this->projectTypeId,
            'description' => trim($this->projectDescription) ?: null,
            'start_date' => $this->projectStartDate ?: null,
            'deadline' => $this->projectDeadline ?: null,
            'created_by' => auth('admin')->id(),
        ]);

        $this->resetProjectForm();
        $this->showCreateForm = false;
        $this->toastSuccess(__('projects.project_created'));
    }

    public function startEditingProject(int $id): void
    {
        $project = Project::find($id);
        if (! $project) {
            return;
        }

        $this->editingProjectId = $id;
        $this->editingProjectTitle = $project->title;
        $this->editingProjectTypeId = $project->project_type_id;
        $this->editingProjectDescription = $project->description ?? '';
        $this->editingProjectStartDate = $project->start_date?->format('Y-m-d');
        $this->editingProjectDeadline = $project->deadline?->format('Y-m-d');
    }

    public function saveProject(): void
    {
        if (! $this->editingProjectId) {
            return;
        }

        $this->validate([
            'editingProjectTitle' => ['required', 'string', 'max:255'],
            'editingProjectTypeId' => ['nullable', 'exists:project_types,id'],
            'editingProjectDescription' => ['nullable', 'string', 'max:5000'],
            'editingProjectStartDate' => ['nullable', 'date'],
            'editingProjectDeadline' => ['nullable', 'date'],
        ]);

        $project = Project::find($this->editingProjectId);
        if ($project) {
            $project->update([
                'title' => trim($this->editingProjectTitle),
                'project_type_id' => $this->editingProjectTypeId,
                'description' => trim($this->editingProjectDescription) ?: null,
                'start_date' => $this->editingProjectStartDate ?: null,
                'deadline' => $this->editingProjectDeadline ?: null,
            ]);
            $this->toastSuccess(__('projects.project_updated'));
        }

        $this->cancelEditProject();
    }

    public function cancelEditProject(): void
    {
        $this->editingProjectId = null;
        $this->editingProjectTitle = '';
        $this->editingProjectTypeId = null;
        $this->editingProjectDescription = '';
        $this->editingProjectStartDate = null;
        $this->editingProjectDeadline = null;
    }

    public function deleteProject(int $id): void
    {
        Project::find($id)?->delete();
        $this->toastSuccess(__('projects.project_deleted'));
    }

    public function render(): View
    {
        $projectTypes = ProjectType::query()->orderBy('label_en')->get();
        $projects = Project::query()
            ->with('projectType')
            ->orderByDesc('created_at')
            ->get();

        return view('livewire.admin.projects.projects-page', [
            'projectTypes' => $projectTypes,
            'projects' => $projects,
        ])->layout('layouts.dashboard', [
            'title' => __('projects.heading'),
        ]);
    }

    private function resetProjectForm(): void
    {
        $this->projectTitle = '';
        $this->projectTypeId = null;
        $this->projectDescription = '';
        $this->projectStartDate = null;
        $this->projectDeadline = null;
    }

    private function resetForms(): void
    {
        $this->resetProjectForm();
        $this->cancelEditProject();
        $this->cancelEditType();
        $this->typeLabel = '';
        $this->showCreateForm = false;
    }
}
