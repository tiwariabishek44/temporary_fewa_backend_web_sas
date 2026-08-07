<?php
// database/migrations/tenant/2026_06_19_100200_create_product_listings_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_listing_id')->constrained('business_listings')->cascadeOnDelete();
            $table->foreignId('product_category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->boolean('is_negotiable')->default(false);
            $table->boolean('is_available')->default(true);
            $table->enum('status', ['pending', 'active', 'rejected', 'unlisted'])->default('pending');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->text('reject_reason')->nullable();
            $table->timestamp('unlisted_at')->nullable();
            $table->foreignId('unlisted_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->text('unlist_reason')->nullable();
            $table->integer('sort_order')->default(0);
            $table->softDeletes();
            $table->timestamps();
            $table->index(['business_listing_id', 'status']);
            $table->index(['status', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_listings');
    }
};
