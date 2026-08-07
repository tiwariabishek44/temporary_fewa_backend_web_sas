<?php

namespace App\Support\SubOrgs;

class OwnerScope
{
    /** @param int[] $ownerIds */
    public function __construct(
        public readonly bool $applies,
        public readonly bool $includeMaster,
        public readonly array $ownerIds,
    ) {}

    public static function noScope(): self
    {
        return new self(applies: false, includeMaster: true, ownerIds: []);
    }
}
