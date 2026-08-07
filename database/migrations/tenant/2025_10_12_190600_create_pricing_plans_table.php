<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pricing_plans')) {
            Schema::create('pricing_plans', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('membership_type_id')->constrained()->cascadeOnDelete();
                $table->string('name_en');
                $table->string('name_ne')->nullable();
                $table->decimal('amount_npr', 12, 2);
                $table->unsignedSmallInteger('period_months')->default(12);
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('order_index')->default(100)->index();
                $table->text('notes_en')->nullable();
                $table->text('notes_ne')->nullable();
                $table->timestamps();

                $table->index(['membership_type_id', 'is_active']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pricing_plans');
    }
};
