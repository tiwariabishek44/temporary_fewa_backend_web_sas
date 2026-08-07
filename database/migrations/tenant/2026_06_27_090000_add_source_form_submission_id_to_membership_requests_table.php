<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('membership_requests', 'source_form_submission_id')) {
                $table->unsignedBigInteger('source_form_submission_id')->nullable()->after('submitted_via');
                $table->index('source_form_submission_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('membership_requests', function (Blueprint $table) {
            if (Schema::hasColumn('membership_requests', 'source_form_submission_id')) {
                $table->dropIndex(['source_form_submission_id']);
                $table->dropColumn('source_form_submission_id');
            }
        });
    }
};
