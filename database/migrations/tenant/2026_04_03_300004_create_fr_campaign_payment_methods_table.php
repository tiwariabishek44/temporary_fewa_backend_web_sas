<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fr_campaign_payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fr_campaign_id')->constrained('fr_campaigns')->cascadeOnDelete();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['fr_campaign_id', 'payment_method_id'], 'fr_camp_pm_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fr_campaign_payment_methods');
    }
};
