<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class StorageLinkCheckCommandTest extends TestCase
{
    protected function tearDown(): void
    {
        $link = public_path('storage');
        if (is_link($link)) {
            File::delete($link);
        }

        parent::tearDown();
    }

    public function test_files_verify_links_reports_missing_symlink(): void
    {
        $link = public_path('storage');
        if (file_exists($link)) {
            File::delete($link);
        }

        $this->artisan('files:verify-links')
            ->expectsOutput('The public/storage symlink is missing. Run "php artisan storage:link".')
            ->assertExitCode(1);
    }

    public function test_files_verify_links_passes_when_symlink_is_valid(): void
    {
        $link = public_path('storage');
        $target = storage_path('app/public');

        if (file_exists($link)) {
            File::delete($link);
        }

        File::ensureDirectoryExists($target);
        symlink($target, $link);

        $this->artisan('files:verify-links')
            ->expectsOutput('Storage symlink verified.')
            ->assertExitCode(0);
    }
}
