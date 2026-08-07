<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fr_campaign_tiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fr_campaign_id')->constrained('fr_campaigns')->cascadeOnDelete();
            $table->string('label_en', 100);
            $table->string('label_ne', 100)->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->decimal('amount_npr', 10, 2);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['fr_campaign_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fr_campaign_tiers');
    }
};
