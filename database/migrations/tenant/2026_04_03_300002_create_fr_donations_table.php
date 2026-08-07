<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fr_donations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fr_campaign_id')->constrained('fr_campaigns')->cascadeOnDelete();
            $table->foreignId('fr_campaign_tier_id')->nullable()->constrained('fr_campaign_tiers')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('donor_name', 200)->nullable();
            $table->string('donor_email', 254)->nullable();
            $table->string('donor_phone', 30)->nullable();
            $table->decimal('amount_npr', 10, 2);
            $table->text('message')->nullable();
            $table->boolean('is_anonymous')->default(false);
            $table->enum('status', ['pending_payment', 'pending_review', 'confirmed', 'failed', 'refunded'])->default('pending_payment');
            $table->string('reference_no', 30)->unique();
            $table->timestamps();

            $table->index(['fr_campaign_id', 'status']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fr_donations');
    }
};
