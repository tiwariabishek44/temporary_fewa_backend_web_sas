<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table): void {
            if (! Schema::hasColumn('banners', 'click_count')) {
                $table->unsignedBigInteger('click_count')->default(0)->after('click_url');
                $table->index('click_count');
            }
        });
    }

    public function down(): void
    {
        Schema::table('banners', function (Blueprint $table): void {
            if (Schema::hasColumn('banners', 'click_count')) {
                $table->dropIndex(['click_count']);
                $table->dropColumn('click_count');
            }
        });
    }
};
