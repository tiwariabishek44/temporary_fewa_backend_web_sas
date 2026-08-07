<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * EAV value row: one entry per (NCDA listing × field-definition). Fork of
 * BusinessListingFieldValue.
 *
 * Only the value column matching the definition's type is populated:
 *   text/email/select → value_text
 *   number             → value_number
 *   image              → value_image_path
 *
 * @property int $id
 * @property int $listing_id
 * @property int $field_definition_id
 * @property string|null $value_text
 * @property string|null $value_number
 * @property string|null $value_image_path
 */
class NcdaBusinessListingFieldValue extends Model
{
    protected $table = 'ncda_business_listing_field_values';

    protected $fillable = [
        'listing_id',
        'field_definition_id',
        'value_text',
        'value_number',
        'value_image_path',
    ];

    protected function casts(): array
    {
        return [
            'value_number' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<NcdaBusinessListing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(NcdaBusinessListing::class, 'listing_id');
    }

    /** @return BelongsTo<NcdaBusinessListingFieldDefinition, $this> */
    public function definition(): BelongsTo
    {
        return $this->belongsTo(NcdaBusinessListingFieldDefinition::class, 'field_definition_id');
    }
}
