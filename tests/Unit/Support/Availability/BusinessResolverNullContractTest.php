<?php

namespace Tests\Unit\Support\Availability;

use App\Services\Medicines\MarketBusinessResolver;
use App\Support\Availability\BusinessSourceResolver;
use App\Support\Availability\GenericBusinessSource;
use App\Support\Availability\NcdaBusinessSource;
use Tests\TestCase;

/**
 * Locks the null-safety contract that keeps a deleted business-directory parent
 * from cascading into an HTTP 500 on the availability / medicine-claim paths
 * (audit item 33). Every consumer of these resolvers already treats a null
 * result as "no business" (a safe fallback) rather than dereferencing it; this
 * test pins the resolver side of that contract so a refactor cannot silently
 * turn a missing parent into a throw.
 *
 * DB-free: exercises only the early-return / source-mapping branches, which
 * never touch Schema or the connection.
 */
class BusinessResolverNullContractTest extends TestCase
{
    public function test_source_resolver_never_throws_and_falls_back_to_generic(): void
    {
        $resolver = new BusinessSourceResolver;

        // The NCDA fork resolves to its own adapter…
        $this->assertInstanceOf(
            NcdaBusinessSource::class,
            $resolver->for('ncda_business_listings')
        );

        // …and every other / unknown key degrades to the generic adapter rather
        // than throwing. An unknown key must never blow up a caller.
        $this->assertInstanceOf(
            GenericBusinessSource::class,
            $resolver->for('business_listings')
        );
        $this->assertInstanceOf(
            GenericBusinessSource::class,
            $resolver->for('a_directory_that_does_not_exist')
        );
    }

    public function test_rehydrating_a_missing_business_returns_null_not_a_throw(): void
    {
        $market = new MarketBusinessResolver(new BusinessSourceResolver);

        // A claim / company row whose stored (source, id) pair is incomplete or
        // whose parent listing has since been deleted must resolve to null — the
        // "safe fallback" every caller null-guards on — never an exception.
        $this->assertNull($market->find(null, 5));
        $this->assertNull($market->find('ncda_business_listings', null));
        $this->assertNull($market->find(null, null));
    }
}
