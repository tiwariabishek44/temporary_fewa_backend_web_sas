<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Idempotent: imported tenant DBs (e.g. tenantlak) already carry this
        // table + data from the old fewatech monolith. Only create when absent.
        if (Schema::hasTable('price_item_tiers')) {
            return;
        }

        Schema::create('price_item_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_item_id')
                ->constrained('price_items')
                ->cascadeOnDelete();
            // Tier band the amount applies to.
            $table->enum('tier', ['stockist', 'distributor', 'wholesale', 'retail', 'mrp']);
            $table->decimal('amount_npr', 12, 2)->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes_en')->nullable();
            $table->text('notes_ne')->nullable();
            $table->timestamps();

            $table->unique(
                ['price_item_id', 'tier', 'effective_from', 'effective_to'],
                'price_item_tiers_unique_range'
            );
            $table->index(['price_item_id', 'tier']);
            $table->index('tier');
            $table->index('is_active');
            $table->index(['effective_from', 'effective_to']);
        });
    }

    public function down(): void
    {
        // Intentionally a no-op. up() is idempotent ("ensure the table exists")
        // and is a no-op on imported tenant DBs (e.g. tenantlak) that already
        // carry price_item_tiers + live data. Because we cannot tell whether
        // this migration created the table or merely found it, dropping here
        // would destroy real imported price data on a rollback. A deliberate
        // drop must be done via a dedicated, explicit migration instead.
    }
};
