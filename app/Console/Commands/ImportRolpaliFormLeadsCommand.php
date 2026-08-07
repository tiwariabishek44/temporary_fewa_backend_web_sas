<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Form;
use App\Models\MembershipType;
use App\Models\Tenant;
use App\Services\Membership\FormSubmissionMembershipImporter;
use Illuminate\Console\Command;

/**
 * One-time, idempotent import of a tenant's custom Form #1 submissions into the
 * membership-request review pipeline. Thin CLI wrapper around
 * FormSubmissionMembershipImporter — resolves the tenant, runs the importer
 * inside the tenant DB context, and prints a mapping table.
 *
 * Designed to be safe to re-run: already-imported submissions are skipped
 * (guarded on membership_requests.source_form_submission_id). --dry-run writes
 * nothing. --close-form (only outside dry-run) closes the source form and
 * deactivates the placeholder "Default" type so registration offers only the
 * two real types.
 *
 *   php artisan forms:import-rolpali-leads --dry-run
 *   php artisan forms:import-rolpali-leads --close-form
 *   php artisan forms:import-rolpali-leads --tenant=rolpali-sewa --form=1 --skip=1,2,4,5
 */
class ImportRolpaliFormLeadsCommand extends Command
{
    protected $signature = 'forms:import-rolpali-leads
        {--tenant=rolpali-sewa : Tenant id or slug to import into}
        {--form=1 : Source form id}
        {--skip=1,2,4,5 : Comma-separated submission ids to skip (junk)}
        {--dry-run : Print the mapping table without writing anything}
        {--close-form : After import, close the form + deactivate the Default type}';

    protected $description = 'One-time import of a tenant custom-form submissions into membership requests (idempotent).';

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

        $formId = (int) $this->option('form');
        $skip = array_values(array_filter(
            array_map('intval', explode(',', (string) $this->option('skip'))),
            static fn (int $id): bool => $id > 0,
        ));
        $dryRun = (bool) $this->option('dry-run');
        $closeForm = (bool) $this->option('close-form');

        $exit = self::SUCCESS;

        $tenant->run(function () use ($formId, $skip, $dryRun, $closeForm, &$exit): void {
            $form = Form::query()->find($formId);

            if (! $form) {
                $this->error("Form not found: {$formId}");
                $exit = self::FAILURE;

                return;
            }

            $rows = app(FormSubmissionMembershipImporter::class)->import($form, $skip, $dryRun);

            $this->table(
                ['sub', 'name', 'email', 'type', 'pay', 'due', 'slip', 'action'],
                array_map(static fn (array $r): array => [
                    $r['submission_id'],
                    mb_strimwidth((string) $r['name'], 0, 24, '…'),
                    $r['email'],
                    $r['type'],
                    $r['payment_status'],
                    $r['amount_due'],
                    $r['has_slip'] ? 'Y' : '',
                    $r['action'],
                ], $rows),
            );

            $created = collect($rows)->where('action', 'created')->count();
            $would = collect($rows)->where('action', 'would_create')->count();
            $existed = collect($rows)->where('action', 'skipped_exists')->count();
            $junk = collect($rows)->where('action', 'skipped_junk')->count();

            $this->info($dryRun
                ? "DRY-RUN: would create {$would} request(s); {$junk} junk skipped (no writes)."
                : "Created {$created} request(s); {$existed} already imported; {$junk} junk skipped.");

            if (! $dryRun && $closeForm) {
                $form->update(['status' => 'closed']);
                MembershipType::query()->where('name_en', 'Default')->update(['is_active' => false]);
                $this->info('Form closed; "Default" membership type deactivated.');
            }
        });

        return $exit;
    }
}
