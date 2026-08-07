<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestDocument;
use App\Models\MembershipType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DevelopmentMembershipSeeder extends Seeder
{
    public function run(): void
    {
        $admin = AdminUser::query()->first();
        $regular = MembershipType::query()->where('code_numeric', '11')->first();
        $lifetime = MembershipType::query()->where('code_numeric', '22')->first();
        $board = MembershipType::query()->where('code_numeric', '33')->first();

        if (! $regular || ! $lifetime || ! $board) {
            return;
        }

        $categoryMap = collect([$regular, $lifetime, $board])
            ->filter()
            ->mapWithKeys(function (MembershipType $type): array {
                $slugSource = $type->name_en ?: $type->code_numeric ?: 'membership-type-'.$type->id;
                $slug = Str::slug($slugSource) ?: 'membership-type-'.$type->id;

                $category = MemberCategory::query()->updateOrCreate(
                    ['slug' => $slug],
                    [
                        'name_en' => $type->name_en ?? $slugSource,
                        'name_ne' => $type->name_ne,
                        'order_index' => $type->order_index ?? 0,
                        'is_active' => true,
                    ],
                );

                $category->membershipTypes()->syncWithoutDetaching([$type->id]);

                return [$type->id => $category];
            });

        $members = [
            [
                'name' => 'Arjun Distillery',
                'email' => 'arjun@example.com',
                'phone' => '+977-1-5550001',
                'type' => $regular,
                'term_status' => 'active',
                'term_end' => now()->addMonths(6),
                'account_source' => 'admin_manual',
            ],
            [
                'name' => 'Bhumi Imports',
                'email' => 'bhumi@example.com',
                'phone' => '+977-1-5550002',
                'type' => $lifetime,
                'term_status' => 'expired',
                'term_end' => now()->subMonths(2),
                'account_source' => 'admin_import',
            ],
            [
                'name' => 'Chandra Beverages',
                'email' => 'chandra@example.com',
                'phone' => '+977-1-5550003',
                'type' => $board,
                'term_status' => 'pending',
                'term_end' => null,
                'account_source' => 'self_service',
            ],
            [
                'name' => 'Dhaulagiri Traders',
                'email' => 'dhaulagiri@example.com',
                'phone' => '+977-1-5550004',
                'type' => $regular,
                'term_status' => 'suspended',
                'term_end' => now()->addMonths(3),
                'account_source' => 'admin_manual',
            ],
        ];

        foreach ($members as $config) {
            $isLifetime = (bool) $config['type']->is_lifetime;

            $termEnd = $isLifetime ? null : ($config['term_end'] ? $config['term_end']->copy() : null);
            $graceExpiresAt = $termEnd ? $termEnd->copy()->endOfDay()->addDays(7) : null;
            $user = User::query()->updateOrCreate(
                ['email' => $config['email']],
                [
                    'name' => $config['name'],
                    'phone' => $config['phone'],
                    'password' => Hash::make('password'),
                    'preferred_locale' => 'en',
                ],
            );

            // is_member / is_active are not mass-assignable — set explicitly.
            $user->forceFill([
                'is_member' => true,
                'is_active' => $config['term_status'] !== 'expired',
            ])->save();

            $member = Member::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'membership_type_id' => $config['type']->id,
                    'account_source' => $config['account_source'],
                    'is_lifetime' => $isLifetime,
                ],
            );

            // is_active / created_by_admin_id are not mass-assignable — set explicitly.
            $member->forceFill([
                'is_active' => $config['term_status'] !== 'expired',
                'created_by_admin_id' => $admin?->id,
            ])->save();

            $membership = Membership::query()->firstOrCreate(
                [
                    'member_id' => $member->id,
                    'membership_type_id' => $config['type']->id,
                    'status' => $config['term_status'],
                ],
                [
                    'term_start' => now()->subYear(),
                    'term_end' => $termEnd,
                    'is_lifetime' => $isLifetime,
                    'grace_expires_at' => $graceExpiresAt,
                    'approved_by' => $admin?->id,
                    'approved_at' => $config['term_status'] === 'active' ? now()->subMonths(1) : null,
                    'term_generation_source' => 'seeder',
                ],
            );

            if (in_array($config['term_status'], ['suspended', 'expired'], true) && ! $isLifetime) {
                $membership->forceFill([
                    'term_end' => $termEnd,
                    'grace_expires_at' => $graceExpiresAt,
                ])->save();
            }

            $request = MembershipRequest::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'membership_type_id' => $config['type']->id,
                    'name' => $config['name'],
                    'phone' => $config['phone'],
                    'email' => $config['email'],
                    'status' => $config['term_status'] === 'pending' ? 'pending_review' : 'approved',
                    'payment_status' => $config['term_status'] === 'active' ? 'paid' : 'pending',
                    'submitted_at' => now()->subMonths(2),
                    'reviewed_at' => now()->subMonth(),
                    'reviewer_id' => $admin?->id,
                    'review_notes' => $config['term_status'] === 'pending' ? 'Awaiting final documents.' : 'Auto-approved via seeder.',
                    'submitted_via' => $config['account_source'],
                    'created_by_admin_id' => $admin?->id,
                    'auto_verified_at' => now()->subMonth(),
                    'status_changed_at' => now()->subMonth(),
                    'awaiting_payment_at' => $config['term_status'] === 'active' ? now()->subMonths(1) : null,
                    'needs_more_info_reason' => null,
                ],
            );

            $this->ensureSampleDocument($request);
        }
    }

    private function ensureSampleDocument(MembershipRequest $request): void
    {
        $placeholder = public_path('placeholders/sample.pdf');

        if (! file_exists($placeholder)) {
            return;
        }

        $documentTypeId = $request->membershipType?->documentRequirements()->value('document_type_id');

        if (! $documentTypeId) {
            return;
        }

        $documentPath = 'membership_requests/'.$request->id.'/sample.pdf';

        if (! Storage::disk('private')->exists($documentPath)) {
            Storage::disk('private')->put($documentPath, file_get_contents($placeholder));
        }

        MembershipRequestDocument::query()->firstOrCreate(
            [
                'membership_request_id' => $request->id,
                'document_type_id' => $documentTypeId,
            ],
            [
                'filepath' => $documentPath,
                'original_name' => 'sample.pdf',
                'mime_type' => 'application/pdf',
                'filesize' => filesize($placeholder),
                'status' => 'approved',
                'verified_at' => now()->subMonth(),
                'verified_by' => $request->reviewer_id,
            ],
        );
    }
}
