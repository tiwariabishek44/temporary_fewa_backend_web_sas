<?php

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Guards the retirement of the orphaned Board/Founding ADMIN management code.
 *
 * The board/founding showcase moved to the curated "member types" system, so the
 * dedicated admin Livewire components + their own routes were removed. The legacy
 * BoardMember/FoundingMember MODELS and their tables are intentionally KEPT as a
 * safety net (a later migration drops the tables), and the public API controllers
 * + mobile/home-feed/id-card consumers that read those models are untouched.
 *
 * Tenant-web HTTP routes 404 locally (no tenant context), so this asserts at the
 * route-registration and class-existence level rather than via HTTP.
 */
class RetiredBoardFoundingTest extends TestCase
{
    /**
     * @return array<string, array{0:string}>
     */
    public static function retiredRouteProvider(): array
    {
        return [
            'board index'     => ['admin.board.members.index'],
            'board create'    => ['admin.board.members.create'],
            'board edit'      => ['admin.board.members.edit'],
            'founding index'  => ['admin.founding.members.index'],
            'founding create' => ['admin.founding.members.create'],
            'founding edit'   => ['admin.founding.members.edit'],
        ];
    }

    /**
     * @dataProvider retiredRouteProvider
     */
    public function test_retired_admin_route_is_no_longer_registered(string $routeName): void
    {
        $this->assertFalse(
            Route::has($routeName),
            "Route [{$routeName}] should have been removed with the orphaned board/founding admin code.",
        );
    }

    /**
     * Source-file paths (relative to the app base) for the deleted classes/views.
     *
     * We assert on file absence rather than class_exists(): a stale Composer
     * classmap (dump-autoload is intentionally NOT run in this worktree) makes
     * class_exists() throw an include() ErrorException for a since-deleted file,
     * which would be a false negative. The source files are the real source of
     * truth for "this code is gone".
     *
     * @return array<string, array{0:string}>
     */
    public static function retiredFileProvider(): array
    {
        return [
            'board form component'     => ['app/Livewire/Admin/Board/MemberForm.php'],
            'board table component'    => ['app/Livewire/Admin/Board/MemberTable.php'],
            'founding form component'  => ['app/Livewire/Admin/Founding/MemberForm.php'],
            'founding table component' => ['app/Livewire/Admin/Founding/MemberTable.php'],
            'board seeder'             => ['database/seeders/BoardSeeder.php'],
            'board table view'         => ['resources/views/livewire/admin/board/member-table.blade.php'],
            'board form view'          => ['resources/views/livewire/admin/board/member-form.blade.php'],
            'founding table view'      => ['resources/views/livewire/admin/founding/member-table.blade.php'],
            'founding form view'       => ['resources/views/livewire/admin/founding/member-form.blade.php'],
            'board create wrapper'     => ['resources/views/admin/board/members/create.blade.php'],
            'founding create wrapper'  => ['resources/views/admin/founding/members/create.blade.php'],
        ];
    }

    /**
     * @dataProvider retiredFileProvider
     */
    public function test_retired_source_file_no_longer_exists(string $relativePath): void
    {
        $this->assertFileDoesNotExist(
            base_path($relativePath),
            "File [{$relativePath}] should have been deleted as part of the board/founding admin retirement.",
        );
    }

    public function test_legacy_models_and_backfill_are_kept_as_safety_net(): void
    {
        $this->assertTrue(
            class_exists(\App\Models\BoardMember::class),
            'BoardMember model must be KEPT as a safety net.',
        );
        $this->assertTrue(
            class_exists(\App\Models\FoundingMember::class),
            'FoundingMember model must be KEPT as a safety net.',
        );
        $this->assertTrue(
            class_exists(\App\Console\Commands\BackfillMemberTypeEntries::class),
            'BackfillMemberTypeEntries reads the legacy tables and must be KEPT.',
        );
    }
}
