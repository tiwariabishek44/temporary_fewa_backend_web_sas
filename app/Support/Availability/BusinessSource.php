<?php

namespace App\Support\Availability;

interface BusinessSource
{
    public function key(): string;

    public function tableExists(): bool;

    public function find(int $id): ?BusinessRef;

    /**
     * Batch find(), keyed by id. Ids with no surviving listing are absent from
     * the result rather than mapped to null — same contract as find()'s null.
     *
     * @param  list<int>  $ids
     * @return array<int, BusinessRef>
     */
    public function findMany(array $ids): array;

    /** The user's currently-active listing, or null. */
    public function forUser(int $userId): ?BusinessRef;
}
