<?php

namespace App\Services\Membership;

use App\Models\Member;
use App\Models\MemberCodeSequence;
use App\Models\Membership;
use App\Support\Settings\Settings;
use Carbon\CarbonInterface;
use Illuminate\Database\DatabaseManager;
use RuntimeException;

class MemberCodeService
{
    public function __construct(
        private readonly DatabaseManager $db
    ) {}

    /**
     * Ensure the given member has a TTYYSSSSS code. Returns the code when generated/present.
     */
    public function ensureCode(Membership $membership): ?string
    {
        $membership->loadMissing(['member', 'membershipType', 'member.membershipType']);

        $member = $membership->member;

        if (! $member instanceof Member) {
            return null;
        }

        if ($member->member_code) {
            return $member->member_code;
        }

        $membershipType = $membership->membershipType ?? $member->membershipType;

        if (! $membershipType || empty($membershipType->code_numeric)) {
            return null;
        }

        $typeCode = str_pad(substr($membershipType->code_numeric, 0, 2), 2, '0', STR_PAD_LEFT);

        $activationDate = $this->resolveActivationDate($membership);
        $yy = $this->resolveYearCode($activationDate);

        return $this->db->transaction(function () use ($member, $typeCode, $yy) {
            /** @var MemberCodeSequence|null $sequence */
            $sequence = MemberCodeSequence::query()
                ->where('type_code', $typeCode)
                ->where('yy', $yy)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = MemberCodeSequence::query()->create([
                    'type_code' => $typeCode,
                    'yy' => $yy,
                    'last_number' => 0,
                ]);
            }

            if ($sequence->last_number >= 99999) {
                throw new RuntimeException("Member code sequence exhausted for {$typeCode}{$yy}");
            }

            $next = $sequence->last_number + 1;
            $sequence->forceFill(['last_number' => $next])->save();

            $code = $typeCode.$yy.str_pad((string) $next, 5, '0', STR_PAD_LEFT);

            $member->forceFill(['member_code' => $code])->save();

            return $code;
        });
    }

    private function resolveActivationDate(Membership $membership): CarbonInterface
    {
        if ($membership->term_start instanceof CarbonInterface) {
            return $membership->term_start;
        }

        if ($membership->approved_at instanceof CarbonInterface) {
            return $membership->approved_at;
        }

        return now();
    }

    private function resolveYearCode(CarbonInterface $activationDate): string
    {
        $established = Settings::getInt('org.established_year', now()->year);

        $diff = max(0, min(99, $activationDate->year - $established));

        return str_pad((string) $diff, 2, '0', STR_PAD_LEFT);
    }
}
