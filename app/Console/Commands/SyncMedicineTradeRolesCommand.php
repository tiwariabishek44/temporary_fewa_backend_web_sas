<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Medicines\TradeCategoryService;
use App\Support\Medicines\TradeRole;
use App\Support\Medicines\TradeRoleDirectories;
use Illuminate\Console\Command;

/**
 * Seed + reconcile the fixed trade-role business categories for a tenant (§6.1).
 *
 * ## Why a command exists at all
 * SeedTradeRoleCategoriesOnMedicinesInstall only fires on the install TRANSITION.
 * NCDA already has the `medicines` module installed, so that listener will never
 * fire for the one tenant that needs this — the roles would silently never appear.
 * This command is how the existing tenant gets them, and it is the deploy step.
 *
 * Idempotent and safe to re-run: legacy categories (`retail`, `suppliers`,
 * `manufacturer`, and the import command's `Wholesale`/`Retail`) are RENAMED onto
 * their fixed slug IN PLACE, so every listing keeps its category_id and nothing is
 * orphaned.
 *
 *   php artisan medicines:sync-trade-roles --tenant=ncda
 *   php artisan medicines:sync-trade-roles --tenant=ncda --dry-run
 */
class SyncMedicineTradeRolesCommand extends Command
{
    protected $signature = 'medicines:sync-trade-roles
        {--tenant=ncda : Tenant id or slug to seed the trade roles in}
        {--dry-run : Report what would change without writing}';

    protected $description = 'Seed and reconcile the fixed trade-role business categories (Manufacturer, Importer, Wholesaler/Supplier, Retailer, Others) for a tenant running the medicine catalog.';

    public function handle(): int
    {
        $identifier = (string) $this->option('tenant');
        $dryRun = (bool) $this->option('dry-run');

        $tenant = Tenant::query()
            ->where('id', $identifier)
            ->orWhere('slug', $identifier)
            ->first();

        if (! $tenant instanceof Tenant) {
            $this->error("Tenant not found: {$identifier}");

            return self::FAILURE;
        }

        $report = $tenant->run(function () use ($dryRun): array {
            $sources = TradeRoleDirectories::activeSources();
            $service = app(TradeCategoryService::class);
            $out = [];

            foreach ($sources as $source) {
                $model = $service->modelFor($source);

                $before = $model::query()
                    ->orderBy('slug')
                    ->get(['slug', 'is_system'])
                    ->map(fn ($c): string => $c->slug.($c->is_system ? ' [system]' : ''))
                    ->all();

                if (! $dryRun) {
                    $service->seedFor($source);
                }

                $after = $dryRun
                    ? ['(dry run — not written)']
                    : $model::query()
                        ->orderBy('slug')
                        ->get(['slug', 'is_system'])
                        ->map(fn ($c): string => $c->slug.($c->is_system ? ' [system]' : ''))
                        ->all();

                $out[$source] = ['before' => $before, 'after' => $after];
            }

            return $out;
        });

        if ($report === []) {
            $this->warn("Tenant \"{$identifier}\" has no business directory module enabled — nothing to seed.");

            return self::SUCCESS;
        }

        foreach ($report as $source => $rows) {
            $this->line("<info>{$source}</info>");
            $this->line('  before: '.implode(', ', $rows['before']));
            $this->line('  after:  '.implode(', ', $rows['after']));
        }

        $this->newLine();
        $this->info(sprintf(
            '%s trade roles (%s) for tenant "%s".',
            $dryRun ? 'Would seed' : 'Seeded',
            implode(', ', TradeRole::system()),
            $identifier,
        ));

        return self::SUCCESS;
    }
}
