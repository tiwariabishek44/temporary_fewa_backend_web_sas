<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->table('plans', function (Blueprint $table) {
            $table->boolean('is_public')->default(false)->after('is_trial_default');
            $table->unsignedInteger('public_sort_order')->default(0)->after('is_public');
            $table->json('marketing_features_en')->nullable()->after('public_sort_order');
            $table->json('marketing_features_ne')->nullable()->after('marketing_features_en');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('plans', function (Blueprint $table) {
            $table->dropColumn(['is_public', 'public_sort_order', 'marketing_features_en', 'marketing_features_ne']);
        });
    }
};
