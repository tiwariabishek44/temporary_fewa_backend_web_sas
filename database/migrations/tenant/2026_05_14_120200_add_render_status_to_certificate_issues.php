<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificate_issues', function (Blueprint $table) {
            $table->string('render_status', 16)->default('pending')->after('status')->index();
            $table->string('cache_hash', 64)->nullable()->after('render_status')->index();
            $table->unsignedBigInteger('pdf_file_id')->nullable()->after('cache_hash');
            $table->text('failure_reason')->nullable()->after('pdf_file_id');

            $table->foreign('pdf_file_id')->references('id')->on('files')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('certificate_issues', function (Blueprint $table) {
            $table->dropForeign(['pdf_file_id']);
            $table->dropIndex(['render_status']);
            $table->dropIndex(['cache_hash']);
            $table->dropColumn(['render_status', 'cache_hash', 'pdf_file_id', 'failure_reason']);
        });
    }
};
