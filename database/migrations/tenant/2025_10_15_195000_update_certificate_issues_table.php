<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificate_issues', function (Blueprint $table): void {
            if (! Schema::hasColumn('certificate_issues', 'visible_to_member')) {
                $table->boolean('visible_to_member')->default(true)->after('status');
            }

            if (! Schema::hasColumn('certificate_issues', 'member_signature_file_id')) {
                $table->foreignId('member_signature_file_id')
                    ->nullable()
                    ->after('visible_to_member')
                    ->constrained('files')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('certificate_issues', function (Blueprint $table): void {
            if (Schema::hasColumn('certificate_issues', 'member_signature_file_id')) {
                $table->dropConstrainedForeignId('member_signature_file_id');
            }

            if (Schema::hasColumn('certificate_issues', 'visible_to_member')) {
                $table->dropColumn('visible_to_member');
            }
        });
    }
};
