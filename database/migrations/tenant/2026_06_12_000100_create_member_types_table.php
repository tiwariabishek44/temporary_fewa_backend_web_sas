<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('member_types')) {
            Schema::create('member_types', function (Blueprint $table): void {
                $table->id();
                $table->string('slug')->unique();
                $table->string('name_en');
                $table->string('name_ne')->nullable();
                $table->enum('mode', ['curated', 'registration']);
                $table->foreignId('membership_type_id')
                    ->nullable()
                    ->constrained('membership_types')
                    ->nullOnDelete();
                $table->string('icon')->nullable();
                $table->string('color_token')->nullable();
                $table->unsignedInteger('order_index')->default(0);
                $table->boolean('is_active')->default(true);
                $table->boolean('public_visible')->default(true);
                $table->boolean('registration_open')->default(false);
                $table->text('description_en')->nullable();
                $table->text('description_ne')->nullable();
                $table->json('field_schema')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->index('mode');
                $table->index(['is_active', 'public_visible', 'order_index'], 'member_types_visibility_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('member_types');
    }
};
