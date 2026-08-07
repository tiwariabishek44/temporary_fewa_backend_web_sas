<?php

namespace App\Support\Forms;

use App\Models\Form;
use App\Models\FormSubmission;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read model for a form's submissions: the single place that scopes to a form,
 * applies the phone/name search, eager-loads the linked member (+ its user, for
 * the display name), and orders newest-first. Shared base for the admin table
 * (paginated) and the export (full stream via builder()).
 */
class FormSubmissionsQuery
{
    /**
     * Base query for one form's submissions, with optional phone/name search and
     * the member relation (and its user) eager-loaded for the link column.
     *
     * @return Builder<FormSubmission>
     */
    public function builder(Form $form, string $search = ''): Builder
    {
        return FormSubmission::query()
            ->where('form_id', $form->id)
            ->with('member.user')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $term = '%'.$search.'%';
                $query->where(function (Builder $q) use ($term): void {
                    $q->where('respondent_phone', 'like', $term)
                        ->orWhere('respondent_name', 'like', $term);
                });
            })
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');
    }

    /**
     * @return LengthAwarePaginator<FormSubmission>
     */
    public function paginate(Form $form, string $search = '', int $perPage = 25): LengthAwarePaginator
    {
        return $this->builder($form, $search)->paginate($perPage);
    }
}
