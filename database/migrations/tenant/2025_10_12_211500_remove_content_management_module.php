<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remove content management tables and associated permissions.
     */
    public function up(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('name', ['content.pages.manage', 'content.pages.publish'])
            ->pluck('id')
            ->all();

        if (! empty($permissionIds)) {
            DB::table('role_has_permissions')
                ->whereIn('permission_id', $permissionIds)
                ->delete();

            DB::table('admin_user_has_permissions')
                ->whereIn('permission_id', $permissionIds)
                ->delete();

            DB::table('permissions')
                ->whereIn('id', $permissionIds)
                ->delete();
        }

        Schema::dropIfExists('content_section_fields');
        Schema::dropIfExists('content_sections');
        Schema::dropIfExists('content_pages');
    }

    /**
     * Recreate tables and permissions if the migration is rolled back.
     */
    public function down(): void
    {
        Schema::create('content_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('internal_title');
            $table->string('title_en');
            $table->string('title_ne')->nullable();
            $table->json('meta_json')->nullable();
            $table->boolean('is_system')->default(false)->index();
            $table->unsignedSmallInteger('display_order')->nullable()->index();
            $table->string('publish_status', 20)->default('draft')->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('content_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_page_id')->constrained('content_pages')->cascadeOnDelete();
            $table->string('section_key');
            $table->string('component_type', 100);
            $table->unsignedInteger('order_index')->default(100)->index();
            $table->string('layout_variant', 100)->nullable();
            $table->string('background_variant', 100)->nullable();
            $table->json('settings_json')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['content_page_id', 'section_key']);
        });

        Schema::create('content_section_fields', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_section_id')->constrained('content_sections')->cascadeOnDelete();
            $table->string('field_key');
            $table->string('field_type', 100);
            $table->longText('value_en')->nullable();
            $table->longText('value_ne')->nullable();
            $table->json('value_json')->nullable();
            $table->string('media_path', 2048)->nullable();
            $table->string('media_alt_en')->nullable();
            $table->string('media_alt_ne')->nullable();
            $table->unsignedInteger('order_index')->default(100)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->unique(['content_section_id', 'field_key', 'order_index'], 'content_section_fields_unique_field_order');
        });

        $permissions = [
            ['name' => 'content.pages.manage', 'display_name' => 'Manage content pages', 'group' => 'content'],
            ['name' => 'content.pages.publish', 'display_name' => 'Publish content pages', 'group' => 'content'],
        ];

        $permissionIds = [];

        foreach ($permissions as $data) {
            /** @var Permission $permission */
            $permission = Permission::query()->updateOrCreate(
                ['name' => $data['name']],
                [
                    'display_name' => $data['display_name'],
                    'group' => $data['group'],
                ]
            );

            $permissionIds[] = $permission->id;
        }

        if (! empty($permissionIds)) {
            $roles = DB::table('roles')
                ->whereIn('name', ['superadmin', 'board_editor'])
                ->pluck('id', 'name')
                ->all();

            if (! empty($roles['superadmin'])) {
                $superadminPermissions = Permission::query()->pluck('id')->all();
                if (! empty($superadminPermissions)) {
                    DB::table('role_has_permissions')
                        ->where('role_id', $roles['superadmin'])
                        ->delete();

                    DB::table('role_has_permissions')->insert(
                        array_map(fn (int $id) => [
                            'role_id' => $roles['superadmin'],
                            'permission_id' => $id,
                        ], $superadminPermissions)
                    );
                }
            }

            if (! empty($roles['board_editor'])) {
                foreach ($permissionIds as $permissionId) {
                    DB::table('role_has_permissions')->updateOrInsert([
                        'role_id' => $roles['board_editor'],
                        'permission_id' => $permissionId,
                    ]);
                }
            }
        }
    }
};
