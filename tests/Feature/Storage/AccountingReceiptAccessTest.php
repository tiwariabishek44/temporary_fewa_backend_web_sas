<?php

namespace Tests\Feature\Storage;

use App\Http\Controllers\Web\PrivateFileDownloadController;
use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Tests the authorization branch added to PrivateFileDownloadController for
 * accounting/receipts/* paths. We exercise the private authorisation method
 * via reflection so the test doesn't depend on the multi-tenant signed-URL
 * pipeline (which has its own tests).
 */
class AccountingReceiptAccessTest extends TestCase
{
    use RefreshDatabase;

    private function callAuthMethod(Request $request, string $path): bool
    {
        $controller = new PrivateFileDownloadController;
        $ref = new \ReflectionClass($controller);
        $method = $ref->getMethod('authorizedForPath');
        $method->setAccessible(true);

        return (bool) $method->invoke($controller, $request, $path);
    }

    private function setupAdminWithPermission(string $permName): AdminUser
    {
        $permission = Permission::query()->updateOrCreate(
            ['name' => $permName],
            ['display_name' => $permName, 'group' => 'accounting']
        );

        $role = Role::query()->firstOrCreate(['name' => 'tester'], ['display_name' => 'Tester']);
        $role->permissions()->syncWithoutDetaching([$permission->id]);

        $admin = AdminUser::factory()->create();
        $admin->roles()->attach($role->id);

        return $admin;
    }

    public function test_admin_with_accounting_view_authorises_receipt(): void
    {
        $admin = $this->setupAdminWithPermission('accounting.view');
        Auth::guard('admin')->setUser($admin);

        $category = AccountingCategory::factory()->income()->create();
        $transaction = AccountingTransaction::factory()->income()->create(['category_id' => $category->id]);

        $request = Request::create('/files/private/accounting/receipts/'.$transaction->id.'/r.pdf');
        $authorised = $this->callAuthMethod($request, 'accounting/receipts/'.$transaction->id.'/r.pdf');

        $this->assertTrue($authorised);
    }

    public function test_admin_without_permission_denied(): void
    {
        $admin = AdminUser::factory()->create();
        Auth::guard('admin')->setUser($admin);

        $category = AccountingCategory::factory()->income()->create();
        $transaction = AccountingTransaction::factory()->income()->create(['category_id' => $category->id]);

        $request = Request::create('/files/private/accounting/receipts/'.$transaction->id.'/r.pdf');
        $authorised = $this->callAuthMethod($request, 'accounting/receipts/'.$transaction->id.'/r.pdf');

        $this->assertFalse($authorised);
    }

    public function test_recorder_admin_authorises_their_receipt(): void
    {
        $admin = AdminUser::factory()->create();
        Auth::guard('admin')->setUser($admin);

        $category = AccountingCategory::factory()->income()->create();
        $transaction = AccountingTransaction::factory()->income()->create([
            'category_id' => $category->id,
            'recorded_by_admin_user_id' => $admin->id,
        ]);

        $request = Request::create('/files/private/accounting/receipts/'.$transaction->id.'/r.pdf');
        $authorised = $this->callAuthMethod($request, 'accounting/receipts/'.$transaction->id.'/r.pdf');

        $this->assertTrue($authorised);
    }

    public function test_missing_transaction_denied(): void
    {
        $admin = $this->setupAdminWithPermission('accounting.view');
        Auth::guard('admin')->setUser($admin);

        $request = Request::create('/files/private/accounting/receipts/99999/r.pdf');
        $authorised = $this->callAuthMethod($request, 'accounting/receipts/99999/r.pdf');

        $this->assertFalse($authorised);
    }

    public function test_member_guard_denied(): void
    {
        // No admin authenticated — only the web (member) guard would be set.
        $category = AccountingCategory::factory()->income()->create();
        $transaction = AccountingTransaction::factory()->income()->create(['category_id' => $category->id]);

        $request = Request::create('/files/private/accounting/receipts/'.$transaction->id.'/r.pdf');
        $authorised = $this->callAuthMethod($request, 'accounting/receipts/'.$transaction->id.'/r.pdf');

        $this->assertFalse($authorised);
    }
}
