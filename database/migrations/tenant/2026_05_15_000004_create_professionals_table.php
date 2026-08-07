<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('professionals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('professional_category_id')
                ->constrained('professional_categories')
                ->restrictOnDelete();
            $table->foreignId('user_id')
                ->nullable()
                ->unique()
                ->constrained('users')
                ->nullOnDelete();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');

            $table->string('full_name', 200);
            $table->string('email', 191);
            $table->string('phone', 32)->nullable();
            $table->string('license_number', 64);
            $table->string('photo_path')->nullable();

            $table->string('address', 255)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('district', 80)->nullable();

            $table->json('custom_fields')->nullable();

            $table->text('rejection_reason')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')
                ->nullable()
                ->constrained('admin_users')
                ->nullOnDelete();

            $table->softDeletes();
            $table->timestamps();

            $table->index('status');
            $table->index(['professional_category_id', 'status']);
            $table->index('email');
            $table->index('license_number');
            $table->index('city');
            $table->fullText('full_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('professionals');
    }
};
