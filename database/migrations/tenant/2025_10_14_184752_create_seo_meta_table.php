<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('seo_meta', function (Blueprint $table) {
            $table->id();

            // Polymorphic relation to attach meta to any model
            $table->string('metable_type');
            $table->unsignedBigInteger('metable_id');
            $table->index(['metable_type', 'metable_id']);

            // Route name for static pages (e.g., 'public.home', 'public.about')
            $table->string('route_name')->nullable()->unique();

            // Basic SEO
            $table->string('meta_title_en')->nullable();
            $table->string('meta_title_ne')->nullable();
            $table->text('meta_description_en')->nullable();
            $table->text('meta_description_ne')->nullable();
            $table->text('meta_keywords_en')->nullable();
            $table->text('meta_keywords_ne')->nullable();

            // Open Graph (Facebook)
            $table->string('og_title_en')->nullable();
            $table->string('og_title_ne')->nullable();
            $table->text('og_description_en')->nullable();
            $table->text('og_description_ne')->nullable();
            $table->string('og_image')->nullable(); // Path to uploaded image
            $table->string('og_type')->default('website'); // website, article, etc.
            $table->string('og_locale_en')->default('en_US');
            $table->string('og_locale_ne')->default('ne_NP');

            // Twitter Card
            $table->string('twitter_card')->default('summary_large_image');
            $table->string('twitter_site')->nullable();
            $table->string('twitter_creator')->nullable();
            $table->string('twitter_title_en')->nullable();
            $table->string('twitter_title_ne')->nullable();
            $table->text('twitter_description_en')->nullable();
            $table->text('twitter_description_ne')->nullable();
            $table->string('twitter_image')->nullable();

            // Additional Meta
            $table->string('canonical_url')->nullable();
            $table->boolean('no_index')->default(false);
            $table->boolean('no_follow')->default(false);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seo_meta');
    }
};
