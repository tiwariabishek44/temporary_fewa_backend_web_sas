<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('member_documents')) {
            Schema::table('member_documents', function (Blueprint $t): void {
                if (! Schema::hasColumn('member_documents', 'rejection_reason')) {
                    $t->string('rejection_reason', 500)->nullable()->after('status');
                }
                if (! Schema::hasColumn('member_documents', 'rejected_at')) {
                    $t->timestamp('rejected_at')->nullable()->after('rejection_reason');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('member_documents')) {
            Schema::table('member_documents', function (Blueprint $t): void {
                if (Schema::hasColumn('member_documents', 'rejected_at')) {
                    $t->dropColumn('rejected_at');
                }
                if (Schema::hasColumn('member_documents', 'rejection_reason')) {
                    $t->dropColumn('rejection_reason');
                }
            });
        }
    }
};
