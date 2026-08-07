<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('id_card_issues', function (Blueprint $table) {
            $table->string('render_status', 16)->default('pending')->after('status')->index();
            $table->string('cache_hash', 64)->nullable()->after('render_status')->index();
            $table->text('failure_reason')->nullable()->after('cache_hash');
        });
    }

    public function down(): void
    {
        Schema::table('id_card_issues', function (Blueprint $table) {
            $table->dropIndex(['render_status']);
            $table->dropIndex(['cache_hash']);
            $table->dropColumn(['render_status', 'cache_hash', 'failure_reason']);
        });
    }
};
