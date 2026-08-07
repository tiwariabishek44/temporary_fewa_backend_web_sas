<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class StorageLinkCheckCommand extends Command
{
    protected $signature = 'files:verify-links';

    protected $description = 'Confirm that the public storage symlink is present and points to the expected directory.';

    public function handle(): int
    {
        $link = public_path('storage');
        $target = storage_path('app/public');

        if (! File::exists($link)) {
            $this->error('The public/storage symlink is missing. Run "php artisan storage:link".');

            return self::FAILURE;
        }

        if (! is_link($link)) {
            $this->error('public/storage exists but is not a symlink. Remove it and run "php artisan storage:link".');

            return self::FAILURE;
        }

        if (realpath($link) !== realpath($target)) {
            $this->error('public/storage symlink points to the wrong target. Recreate the link.');

            return self::FAILURE;
        }

        $this->info('Storage symlink verified.');

        return self::SUCCESS;
    }
}
