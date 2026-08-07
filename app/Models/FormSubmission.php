<?php

namespace App\Models;

use App\Observers\FormSubmissionObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single anonymous submission to a Form. The `answers` JSON is the source of
 * truth ({field_key: value}); member_id/respondent_phone/respondent_name/
 * submitted_at are denormalized key columns for indexing and listing.
 *
 * The FormSubmissionObserver auto-routes a new submission into a membership
 * request when its form is flagged `feeds_membership` (forms.settings).
 */
#[ObservedBy([FormSubmissionObserver::class])]
class FormSubmission extends Model
{
    /** @use HasFactory<\Database\Factories\FormSubmissionFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'answers' => 'array',
        'submitted_at' => 'datetime',
    ];

    /** @return BelongsTo<Form, FormSubmission> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /** @return BelongsTo<Member, FormSubmission> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
