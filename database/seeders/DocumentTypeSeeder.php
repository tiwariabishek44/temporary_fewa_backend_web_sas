<?php

namespace Database\Seeders;

use App\Models\DocumentType;
use App\Models\MembershipType;
use Illuminate\Database\Seeder;

/**
 * Seeds document_types from config/registration_schema.php.
 *
 * On initial create, for_membership_type_ids defaults to every active
 * membership type so the application schema endpoint returns the document
 * out-of-the-box. Admins can then narrow the assignment from the admin UI;
 * subsequent runs of this seeder preserve those edits.
 */
class DocumentTypeSeeder extends Seeder
{
    public function run(): void
    {
        $manifest = config('registration_schema.documents', []);

        $defaultMembershipTypeIds = MembershipType::query()
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        foreach ($manifest as $document) {
            $existing = DocumentType::query()
                ->where('code', $document['code'])
                ->first();

            $sharedAttrs = [
                'name_en' => $document['name_en'],
                'name_ne' => $document['name_ne'] ?? null,
                'description_en' => $document['description_en'] ?? null,
                'description_ne' => $document['description_ne'] ?? null,
                'allowed_mime' => $document['allowed_mime'] ?? null,
                'max_size_kb' => $document['max_size_kb'] ?? 4096,
                'order_index' => $document['order_index'] ?? 100,
                'is_active' => $document['is_active'] ?? true,
            ];

            if ($existing === null) {
                DocumentType::query()->create([
                    'code' => $document['code'],
                    ...$sharedAttrs,
                    'for_membership_type_ids' => $defaultMembershipTypeIds,
                ]);
            } else {
                $existing->update($sharedAttrs);
            }
        }
    }
}
