<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fr_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('title_en', 200);
            $table->string('title_ne', 200)->nullable();
            $table->string('slug', 220)->unique();
            $table->text('summary_en')->nullable();
            $table->text('summary_ne')->nullable();
            $table->longText('body_en')->nullable();
            $table->longText('body_ne')->nullable();
            $table->decimal('goal_amount_npr', 14, 2)->nullable();
            $table->decimal('min_donation_npr', 10, 2)->default(100.00);
            $table->decimal('max_donation_npr', 10, 2)->nullable();
            $table->foreignId('hero_media_id')->nullable()->constrained('files')->nullOnDelete();
            $table->enum('status', ['draft', 'published', 'active', 'completed', 'closed'])->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('allow_guest_donations')->default(true);
            $table->boolean('show_donor_names')->default(true);
            $table->boolean('show_progress_bar')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'published_at']);
            $table->index(['is_featured', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fr_campaigns');
    }
};
