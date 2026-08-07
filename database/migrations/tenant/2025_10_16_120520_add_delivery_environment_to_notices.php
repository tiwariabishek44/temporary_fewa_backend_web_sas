<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notices', function (Blueprint $table): void {
            if (! Schema::hasColumn('notices', 'delivery_environment')) {
                $table->string('delivery_environment', 32)
                    ->default('production')
                    ->after('priority');
                $table->index('delivery_environment');
            }
        });
    }

    public function down(): void
    {
        Schema::table('notices', function (Blueprint $table): void {
            if (Schema::hasColumn('notices', 'delivery_environment')) {
                $table->dropIndex(['delivery_environment']);
                $table->dropColumn('delivery_environment');
            }
        });
    }
};
