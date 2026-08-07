<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Modules\ModuleStateService;
use Illuminate\Console\Command;

class CutoverNcdaBusinessDirectoryCommand extends Command
{
    protected $signature = 'ncda:business-directory:cutover {--tenant=ncda : Tenant slug} {--enable-fork : Install ncda_business_directory} {--disable-generic : Uninstall business_directory}';

    protected $description = 'Flip NCDA module state: enable the fork and/or disable the generic business_directory.';

    public function handle(ModuleStateService $modules): int
    {
        $slug = (string) $this->option('tenant');
        if ($slug !== 'ncda') {
            $this->error("Refusing to run for tenant '{$slug}': this fork is NCDA-only.");

            return self::FAILURE;
        }

        $tenant = Tenant::where('slug', $slug)->first();
        if ($tenant === null) {
            $this->error("Tenant '{$slug}' not found.");

            return self::FAILURE;
        }

        if (! $this->option('enable-fork') && ! $this->option('disable-generic')) {
            $this->error('Nothing to do — pass --enable-fork and/or --disable-generic.');

            return self::FAILURE;
        }

        if ($this->option('enable-fork')) {
            $modules->setInstalled($tenant, 'ncda_business_directory', true);
            $this->info('Enabled ncda_business_directory for NCDA.');
        }

        if ($this->option('disable-generic')) {
            $modules->setInstalled($tenant, 'business_directory', false);
            $this->info('Disabled business_directory for NCDA.');
        }

        return self::SUCCESS;
    }
}
