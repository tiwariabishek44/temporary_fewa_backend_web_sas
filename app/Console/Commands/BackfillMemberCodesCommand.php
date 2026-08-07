<?php

namespace App\Console\Commands;

use App\Models\Membership;
use App\Services\Membership\MemberCodeService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'members:backfill-codes', description: 'Assign member codes to active memberships whose members are missing TTYYSSSSS identifiers.')]
class BackfillMemberCodesCommand extends Command
{
    protected $signature = 'members:backfill-codes {--chunk=100 : Number of memberships to process per batch}';

    public function handle(MemberCodeService $memberCodeService): int
    {
        $chunkSize = (int) $this->option('chunk');

        Membership::query()
            ->with(['member', 'membershipType'])
            ->where('status', 'active')
            ->whereHas('member', function ($query): void {
                $query->whereNull('member_code');
            })
            ->orderBy('id')
            ->chunk($chunkSize, function ($memberships) use ($memberCodeService): void {
                foreach ($memberships as $membership) {
                    $code = $memberCodeService->ensureCode($membership);

                    $this->components->info(sprintf(
                        'Generated %s for member #%d',
                        $code ?? 'n/a',
                        $membership->member_id
                    ));
                }
            });

        $this->components->info('Member code backfill complete.');

        return self::SUCCESS;
    }
}
