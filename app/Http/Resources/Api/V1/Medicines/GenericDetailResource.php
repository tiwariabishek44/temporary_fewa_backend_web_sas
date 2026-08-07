<?php

namespace App\Http\Resources\Api\V1\Medicines;

use App\Models\Generic;
use App\Support\Medicines\CatalogVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Generic
 */
class GenericDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $indicationGroups = ['indication' => [], 'contra_indication' => []];

        if ($this->relationLoaded('indications')) {
            foreach ($this->indications as $ind) {
                $indicationGroups[$ind->pivot->type][] = [
                    'id' => $ind->id,
                    'name' => $ind->name,
                    'slug' => $ind->slug,
                ];
            }
        }

        // §7.3 `brands` — "brands under each generic" is a flag in its own right,
        // and it is the one gate that CANNOT be route middleware: the brands are a
        // sub-list INSIDE a generic response the viewer is otherwise entitled to.
        // So the rows are dropped HERE, at the serialisation boundary. A Blade/
        // client-side @if would leave them sitting in the JSON — visible to anyone
        // who opens devtools, which is not a gate.
        $showBrands = CatalogVisibility::allows(CatalogVisibility::BRANDS, $request);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'adult_dose' => $this->adult_dose,
            'child_dose' => $this->child_dose,
            'renal_dose' => $this->renal_dose,
            'general_dose' => $this->general_dose,
            'side_effects' => $this->side_effects,
            'precautions' => $this->precautions,
            'administration' => $this->administration,
            'mode_of_action' => $this->mode_of_action,
            'interactions' => $this->interactions,

            // Prose, straight from DIMS. Deliberately kept alongside the pivot
            // lists below: the prose is what a pharmacist reads, the lists are
            // what the search filter queries.
            'indication_text' => $this->indication_text,
            'contra_indication_text' => $this->contra_indication_text,

            // Key and shape unchanged (the mobile app reads it) — now fed from the
            // primary row of generic_therapeutic, not the dropped scalar column.
            'therapeutic' => $this->whenLoaded('primaryTherapeutic', fn () => $this->primaryTherapeutic ? [
                'id' => $this->primaryTherapeutic->id,
                'name' => $this->primaryTherapeutic->name,
                'slug' => $this->primaryTherapeutic->slug,
                'systemic' => $this->primaryTherapeutic->relationLoaded('systemic') && $this->primaryTherapeutic->systemic ? [
                    'id' => $this->primaryTherapeutic->systemic->id,
                    'name' => $this->primaryTherapeutic->systemic->name,
                    'slug' => $this->primaryTherapeutic->systemic->slug,
                ] : null,
            ] : null),

            // Additive: the full class list. 291 of the 1,853 DIMS generics carry
            // 2-5 classes, which the single `therapeutic` above cannot express.
            'therapeutics' => $this->whenLoaded('therapeutics', fn () => $this->therapeutics->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'slug' => $t->slug,
                'is_primary' => (bool) $t->pivot->is_primary,
                'systemic' => $t->relationLoaded('systemic') && $t->systemic ? [
                    'id' => $t->systemic->id,
                    'name' => $t->systemic->name,
                    'slug' => $t->systemic->slug,
                ] : null,
            ])->all()),

            'pregnancy_category' => $this->whenLoaded('pregnancyCategory', fn () => $this->pregnancyCategory ? [
                'id' => $this->pregnancyCategory->id,
                'code' => $this->pregnancyCategory->code,
                'note' => $this->pregnancyCategory->note,
            ] : null),

            'indications' => $indicationGroups['indication'],
            'contra_indications' => $indicationGroups['contra_indication'],

            // Appendix B decision #7: generic detail → `brands[]`. This is the
            // CANONICAL key and the v2 client prefers it.
            'brands' => $showBrands
                ? MedicineResource::collection($this->whenLoaded('medicines'))
                : [],

            // @deprecated `medicines[]` — the SAME rows under the pre-v2 key.
            //
            // Appendix B says to emit exactly one shape so the client can drop its
            // defensive parsing. It also says, twice and in bold, that the SHIPPED
            // names win over the frozen contract when a live build disagrees — and
            // one does: apps/ncda/lib/features/medicine/models/generic_detail.dart:30
            // reads `json['medicines']`, with no `brands` fallback. That v1 browse
            // is in production TODAY and is not retired until Wave 5.
            //
            // Dropping the key now would blank the brand list for every user on the
            // current build. So both ship until Wave 5 retires v1 browse; THEN this
            // key goes, and the client drops its fallback in the same release.
            // Same rule that saved `medicines/search`, applied one layer down.
            'medicines' => $showBrands
                ? MedicineResource::collection($this->whenLoaded('medicines'))
                : [],
        ];
    }
}
