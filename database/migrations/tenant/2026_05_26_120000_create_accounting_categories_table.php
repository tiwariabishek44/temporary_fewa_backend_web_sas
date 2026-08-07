<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('accounting_categories')) {
            return;
        }

        Schema::create('accounting_categories', function (Blueprint $table): void {
            $table->id();
            // Income or expense — drives form + report grouping.
            $table->enum('type', ['income', 'expense']);
            $table->string('name_en', 150);
            $table->string('name_ne', 150)->nullable();
            $table->string('slug', 160)->unique();
            $table->foreignId('parent_id')
                ->nullable()
                ->constrained('accounting_categories')
                ->restrictOnDelete();
            // Hex colour for chart segments (#RRGGBB).
            $table->string('color', 7)->nullable();
            // Heroicon name.
            $table->string('icon', 50)->nullable();
            $table->unsignedInteger('order_index')->default(100);
            $table->boolean('is_active')->default(true);
            // System-seeded categories cannot be hard-deleted; slug locked.
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->index(['type', 'is_active', 'order_index'], 'acc_cat_type_active_order_idx');
            $table->index('parent_id', 'acc_cat_parent_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_categories');
    }
};
