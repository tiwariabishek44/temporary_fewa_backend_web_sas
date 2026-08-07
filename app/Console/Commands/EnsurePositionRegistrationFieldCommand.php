<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Membership\PositionFieldProvisioner;
use Illuminate\Console\Command;

/**
 * Idempotently provision the `position` (पद) registration custom field for a
 * tenant and attach it to the tenant's membership types. Thin CLI wrapper around
 * PositionFieldProvisioner — resolves the tenant and runs the provisioner inside
 * the tenant DB context.
 *
 * Backs the ID-card `institutional-portrait-v2` slot-map binding `custom:position`.
 * Safe to re-run: firstOrCreate on registration_fields.code, membership-type
 * assignment is merged (never stripped).
 *
 *   php artisan idcards:ensure-position-field
 *   php artisan idcards:ensure-position-field --tenant=rolpali-sewa
 */
class EnsurePositionRegistrationFieldCommand extends Command
{
    protected $signature = 'idcards:ensure-position-field
        {--tenant=rolpali-sewa : Tenant id or slug to provision the field in}';

    protected $description = 'Idempotently ensure the `position` (पद) registration custom field exists and is attached to the tenant\'s membership types (backs the ID-card institutional-portrait-v2 custom:position slot).';

    public function handle(): int
    {
        $identifier = (string) $this->option('tenant');

        $tenant = Tenant::query()
            ->where('id', $identifier)
            ->orWhere('slug', $identifier)
            ->first();

        if (! $tenant) {
            $this->error("Tenant not found: {$identifier}");

            return self::FAILURE;
        }

        /** @var array{field: \App\Models\RegistrationField, created: bool} $result */
        $result = $tenant->run(static fn (): array => app(PositionFieldProvisioner::class)->ensure());

        $field = $result['field'];

        $this->info(sprintf(
            '%s `position` field (id=%d, code=%s) attached to %d membership type(s) in tenant "%s".',
            $result['created'] ? 'Created' : 'Ensured existing',
            $field->id,
            $field->code,
            count($field->for_membership_type_ids ?? []),
            $identifier,
        ));

        return self::SUCCESS;
    }
}
