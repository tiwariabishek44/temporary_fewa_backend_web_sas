<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saving_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('saving_scheme_category_id')
                ->constrained('saving_scheme_categories')
                ->restrictOnDelete();
            $table->string('name_en', 200);
            $table->string('name_ne', 200);
            $table->decimal('interest_rate', 5, 2)->default(0); // annual %
            $table->text('deposit_terms_en')->nullable();       // deposit/maturity duration (पुगिकरण अवधि)
            $table->text('deposit_terms_ne')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->enum('status', ['draft', 'active', 'closed'])->default('active');
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by_admin_id')->nullable()
                ->constrained('admin_users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['saving_scheme_category_id', 'is_published']);
            $table->index(['status', 'is_published']);
            $table->index('sort_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saving_schemes');
    }
};
