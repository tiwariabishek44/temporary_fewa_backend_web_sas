<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->ensureBannerSlotsTable();
        $this->ensureBannersTable();
        $this->ensureBannerSlotAssignmentsTable();
    }

    public function down(): void
    {
        Schema::dropIfExists('banner_slot_assignments');
        Schema::dropIfExists('banners');
        Schema::dropIfExists('banner_slots');
    }

    private function ensureBannerSlotsTable(): void
    {
        if (Schema::hasTable('banner_slots')) {
            return;
        }

        Schema::create('banner_slots', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->unsignedTinyInteger('max_items')->default(1);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    private function ensureBannersTable(): void
    {
        if (Schema::hasTable('banners')) {
            return;
        }

        Schema::create('banners', function (Blueprint $table): void {
            $table->id();
            $table->string('title_en', 160)->nullable();
            $table->string('title_ne', 160)->nullable();
            $table->string('alt_text_en', 160)->nullable();
            $table->string('alt_text_ne', 160)->nullable();
            $table->foreignId('image_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('click_url', 1024)->nullable();
            $table->enum('publish_status', ['draft', 'published', 'archived'])->default('draft')->index();
            $table->dateTime('valid_from')->nullable()->index();
            $table->dateTime('valid_to')->nullable()->index();
            $table->dateTime('published_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });
    }

    private function ensureBannerSlotAssignmentsTable(): void
    {
        if (! Schema::hasTable('banner_slot_assignments')) {
            Schema::create('banner_slot_assignments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('banner_id')->constrained('banners')->cascadeOnDelete();
                $table->foreignId('banner_slot_id')->constrained('banner_slots')->cascadeOnDelete();
                $table->unsignedMediumInteger('weight')->default(100);
                $table->unsignedInteger('order_index')->default(100);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['banner_id', 'banner_slot_id'], 'banner_slot_unique');
                $table->index(['banner_slot_id', 'is_active', 'order_index'], 'banner_slot_assignments_slot_active_order_index');
                $table->index(['banner_slot_id', 'is_active', 'weight'], 'banner_slot_assignments_slot_active_weight_index');
            });

            return;
        }

        Schema::table('banner_slot_assignments', function (Blueprint $table): void {
            if (! $this->indexExists('banner_slot_assignments', 'banner_slot_assignments_slot_active_order_index')) {
                $table->index(['banner_slot_id', 'is_active', 'order_index'], 'banner_slot_assignments_slot_active_order_index');
            }

            if (! $this->indexExists('banner_slot_assignments', 'banner_slot_assignments_slot_active_weight_index')) {
                $table->index(['banner_slot_id', 'is_active', 'weight'], 'banner_slot_assignments_slot_active_weight_index');
            }
        });
    }

    private function indexExists(string $table, string $index): bool
    {
        $connection = Schema::getConnection();
        $database = $connection->getDatabaseName();
        $result = $connection->selectOne(
            'SELECT COUNT(1) as aggregate FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ?',
            [$database, $table, $index],
        );

        if (is_array($result)) {
            return (int) ($result['aggregate'] ?? 0) > 0;
        }

        return (int) ($result->aggregate ?? 0) > 0;
    }
};
