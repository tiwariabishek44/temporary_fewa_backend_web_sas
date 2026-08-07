<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Drop FKs that depend on indexes we will drop / on user_id (since
        // we are about to add a unique(user_id) which will be the new
        // covering index for the FK). Done in raw SQL with IF EXISTS-style
        // guards so re-running after a partial failure is safe.
        $this->dropForeignIfExists('business_listings', 'business_listings_user_id_foreign');
        $this->dropForeignIfExists('business_listings', 'business_listings_unlisted_by_foreign');
        $this->dropIndexIfExists('business_listings', 'biz_listings_owner_idx');

        Schema::table('business_listings', function (Blueprint $table) {
            $table->dropColumn([
                'owner_name',
                'phone_secondary',
                'email',
                'details_en',
                'details_ne',
                'address_line',
                'banner_path',
                'profile_path',
            ]);
        });

        // Widen the status enum: pending | active | rejected | unlisted.
        DB::statement("ALTER TABLE business_listings MODIFY COLUMN status ENUM('pending','active','rejected','unlisted') NOT NULL DEFAULT 'pending'");

        Schema::table('business_listings', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('status');
            $table->timestamp('approved_at')->nullable()->after('submitted_at');
            $table->foreignId('approved_by')->nullable()->after('approved_at')
                ->constrained('admin_users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('approved_by');
            $table->foreignId('rejected_by')->nullable()->after('rejected_at')
                ->constrained('admin_users')->nullOnDelete();
            $table->text('reject_reason')->nullable()->after('rejected_by');

            // One business listing per member — also serves as covering
            // index for the user_id FK which we re-add below.
            $table->unique('user_id', 'biz_listings_user_unique');

            // Re-add the FKs that were dropped above.
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('unlisted_by')->references('id')->on('admin_users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('business_listings', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
            $table->dropForeign(['rejected_by']);
            $table->dropForeign(['unlisted_by']);
            $table->dropForeign(['user_id']);
            $table->dropUnique('biz_listings_user_unique');
            $table->dropColumn([
                'submitted_at',
                'approved_at',
                'approved_by',
                'rejected_at',
                'rejected_by',
                'reject_reason',
            ]);
        });

        DB::statement("ALTER TABLE business_listings MODIFY COLUMN status ENUM('active','unlisted') NOT NULL DEFAULT 'active'");

        Schema::table('business_listings', function (Blueprint $table) {
            $table->string('owner_name', 120)->nullable();
            $table->string('phone_secondary', 32)->nullable();
            $table->string('email', 160)->nullable();
            $table->text('details_en')->nullable();
            $table->text('details_ne')->nullable();
            $table->string('address_line', 255)->nullable();
            $table->string('banner_path', 255)->nullable();
            $table->string('profile_path', 255)->nullable();

            $table->index(['user_id', 'status'], 'biz_listings_owner_idx');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('unlisted_by')->references('id')->on('admin_users')->nullOnDelete();
        });
    }

    private function dropForeignIfExists(string $table, string $constraint): void
    {
        $database = DB::connection()->getDatabaseName();
        $exists = DB::selectOne(
            'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = "FOREIGN KEY"',
            [$database, $table, $constraint]
        );
        if ($exists) {
            DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$constraint}`");
        }
    }

    private function dropIndexIfExists(string $table, string $index): void
    {
        $database = DB::connection()->getDatabaseName();
        $exists = DB::selectOne(
            'SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            [$database, $table, $index]
        );
        if ($exists) {
            DB::statement("ALTER TABLE `{$table}` DROP INDEX `{$index}`");
        }
    }
};
