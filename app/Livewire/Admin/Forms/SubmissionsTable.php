<?php

namespace App\Livewire\Admin\Forms;

use App\Models\Form;
use App\Support\Forms\AnswerRenderer;
use App\Support\Forms\FormSubmissionsQuery;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Task 12 — admin spreadsheet-style view of one form's submissions.
 *
 * Columns are derived from the form's fields (header = label(locale)); each row
 * renders its answers through the SHARED AnswerRenderer (the same per-type
 * display layer the export uses). Plus member-link / phone / submitted columns,
 * phone/name search, and an Export button linking to the export route.
 *
 * Authorizes form_generator.submissions.view on mount (Livewire state persists
 * server-side, so the route middleware alone is insufficient — mirrors
 * FormsTable / FieldsConfig).
 */
class SubmissionsTable extends Component
{
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    public Form $form;

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(Form $form): void
    {
        $this->authorizeView();

        $this->form = $form;
    }

    public function updatingSearch(): void
    {
        $this->authorizeView();
        $this->resetPage();
    }

    public function render(FormSubmissionsQuery $query, AnswerRenderer $renderer): View
    {
        $this->authorizeView();

        // Ordered fields define the dynamic columns.
        $fields = $this->form->fields()->get();

        $submissions = $query->paginate($this->form, $this->search);

        return view('livewire.admin.forms.submissions-table', [
            'form' => $this->form,
            'fields' => $fields,
            'submissions' => $submissions,
            'renderer' => $renderer,
        ])->layout('layouts.dashboard');
    }

    private function authorizeView(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'form_generator.submissions.view')) {
            abort(403);
        }
    }
}
