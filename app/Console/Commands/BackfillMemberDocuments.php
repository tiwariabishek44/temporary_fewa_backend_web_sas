<?php

namespace App\Console\Commands;

use App\Models\MembershipRequest;
use App\Services\Membership\MemberDocumentMigrationService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'members:backfill-documents', description: 'Copy approved application documents into member_documents for already-onboarded members.')]
class BackfillMemberDocuments extends Command
{
    protected $signature = 'members:backfill-documents {--chunk=100 : Number of approved requests to process per batch}';

    public function handle(MemberDocumentMigrationService $migration): int
    {
        $chunkSize = (int) $this->option('chunk');
        $migratedTotal = 0;

        MembershipRequest::query()
            ->where('status', 'approved')
            ->whereHas('documents')
            ->whereHas('user.member')
            ->with(['documents', 'user.member.memberships'])
            ->orderBy('id')
            ->chunk($chunkSize, function ($requests) use ($migration, &$migratedTotal): void {
                foreach ($requests as $request) {
                    $member = $request->user?->member;

                    if (! $member) {
                        continue;
                    }

                    // Prefer the term matching the request's membership type; fall
                    // back to the member's latest term.
                    $membership = $member->memberships()
                        ->where('membership_type_id', $request->membership_type_id)
                        ->orderByDesc('term_start')
                        ->first()
                        ?? $member->memberships()
                            ->orderByDesc('term_start')
                            ->first();

                    if (! $membership) {
                        continue;
                    }

                    $count = $migration->migrate($request, $membership);

                    if ($count > 0) {
                        $migratedTotal += $count;
                        $this->components->info(sprintf(
                            'Request #%d → membership #%d: migrated %d document(s).',
                            $request->id,
                            $membership->id,
                            $count
                        ));
                    }
                }
            });

        $this->components->info(sprintf('Done. Migrated %d document(s).', $migratedTotal));

        return self::SUCCESS;
    }
}
