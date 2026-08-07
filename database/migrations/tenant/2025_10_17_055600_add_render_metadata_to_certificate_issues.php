<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificate_issues', function (Blueprint $table): void {
            if (! Schema::hasColumn('certificate_issues', 'render_started_at')) {
                $table->timestamp('render_started_at')->nullable()->after('file_id');
            }

            if (! Schema::hasColumn('certificate_issues', 'render_completed_at')) {
                $table->timestamp('render_completed_at')->nullable()->after('render_started_at');
            }

            if (! Schema::hasColumn('certificate_issues', 'render_error')) {
                $table->text('render_error')->nullable()->after('render_completed_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('certificate_issues', function (Blueprint $table): void {
            if (Schema::hasColumn('certificate_issues', 'render_error')) {
                $table->dropColumn('render_error');
            }

            if (Schema::hasColumn('certificate_issues', 'render_completed_at')) {
                $table->dropColumn('render_completed_at');
            }

            if (Schema::hasColumn('certificate_issues', 'render_started_at')) {
                $table->dropColumn('render_started_at');
            }
        });
    }
};
