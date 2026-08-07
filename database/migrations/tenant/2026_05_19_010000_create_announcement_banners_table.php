<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcement_banners', function (Blueprint $table): void {
            $table->id();

            $table->string('title', 200)->comment('Admin-facing label and modal heading');

            // At least one of image_file_id / pdf_file_id must be set (validation enforced at app level)
            $table->foreignId('image_file_id')
                ->nullable()
                ->constrained('files')
                ->nullOnDelete()
                ->comment('Inline image shown in the modal');

            $table->foreignId('pdf_file_id')
                ->nullable()
                ->constrained('files')
                ->nullOnDelete()
                ->comment('Inline PDF rendered via iframe/pdfx in the modal');

            $table->string('link_url', 1024)->nullable()->comment('Optional click-through URL');
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('display_order')->default(0)->comment('Carousel order (ascending)');

            // Optional scheduling window; null = open-ended
            $table->dateTime('starts_at')->nullable()->index()->comment('Null = no lower bound');
            $table->dateTime('ends_at')->nullable()->index()->comment('Null = no upper bound');

            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'starts_at', 'ends_at'], 'ann_banners_active_window_idx');
            $table->index('display_order', 'ann_banners_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_banners');
    }
};
