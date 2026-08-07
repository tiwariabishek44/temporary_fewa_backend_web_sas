<?php

namespace App\Services\Documents;

use App\Models\DocumentType;
use App\Models\MembershipType;
use Illuminate\Support\Collection;

class RequirementService
{
    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\DocumentType>
     */
    public function documentTypes(bool $includeInactive = false): Collection
    {
        return DocumentType::query()
            ->when(! $includeInactive, fn ($query) => $query->where('is_active', true))
            ->orderBy('order_index')
            ->orderBy('name_en')
            ->get();
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\MembershipType>
     */
    public function membershipTypes(bool $includeInactive = false): Collection
    {
        return MembershipType::query()
            ->when(! $includeInactive, fn ($query) => $query->where('is_active', true))
            ->orderBy('order_index')
            ->orderBy('code_numeric')
            ->get();
    }

    /**
     * Persist the multi-select "For" assignments for a document type.
     *
     * @param  array<int, int|string>  $membershipTypeIds
     */
    public function setForMembershipTypes(DocumentType $documentType, array $membershipTypeIds): void
    {
        $clean = collect($membershipTypeIds)
            ->map(fn ($v) => (int) $v)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $documentType->forceFill(['for_membership_type_ids' => $clean])->save();
    }

    /**
     * Documents assigned to this membership type, regardless of is_active.
     * Shape preserved from the old matrix API so mobile/web consumers keep
     * the same envelope: `requirement` is always `'required'` in the new
     * binary model.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public function requirementsForMembershipType(int $membershipTypeId): Collection
    {
        return DocumentType::query()
            ->forMembershipType($membershipTypeId)
            ->orderBy('order_index')
            ->orderBy('name_en')
            ->get()
            ->map(fn (DocumentType $document) => $this->shape($document))
            ->values();
    }

    /**
     * Active documents assigned to this membership type. Used by API/web
     * intake flows.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public function activeRequirementsForMembershipType(int $membershipTypeId): Collection
    {
        return DocumentType::query()
            ->forMembershipType($membershipTypeId)
            ->where('is_active', true)
            ->orderBy('order_index')
            ->orderBy('name_en')
            ->get()
            ->map(fn (DocumentType $document) => $this->shape($document))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(DocumentType $document): array
    {
        return [
            'document_type_id' => $document->id,
            'code' => $document->code,
            'name_en' => $document->name_en,
            'name_ne' => $document->name_ne,
            'description_en' => $document->description_en,
            'description_ne' => $document->description_ne,
            'is_active' => $document->is_active,
            'allowed_mime' => $document->allowed_mime,
            'max_size_kb' => $document->max_size_kb,
            'order_index' => $document->order_index,
            // Binary model: a document is in the response iff it's required.
            'requirement' => 'required',
            'notes_en' => null,
            'notes_ne' => null,
        ];
    }
}
