<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('member_categories')) {
            Schema::create('member_categories', function (Blueprint $table): void {
                $table->id();
                $table->string('slug')->unique();
                $table->string('name_en');
                $table->string('name_ne')->nullable();
                $table->unsignedInteger('order_index')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['is_active', 'order_index']);
            });
        }

        if (! Schema::hasTable('member_category_membership_type')) {
            Schema::create('member_category_membership_type', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('member_category_id')
                    ->constrained('member_categories')
                    ->cascadeOnDelete();
                $table->foreignId('membership_type_id')
                    ->constrained('membership_types')
                    ->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['member_category_id', 'membership_type_id'], 'member_category_membership_unique');
            });
        }

        Schema::table('members', function (Blueprint $table): void {
            $table->index(
                ['is_active', 'membership_type_id', 'member_code'],
                'members_active_type_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->dropIndex('members_active_type_index');
        });

        Schema::dropIfExists('member_category_membership_type');
        Schema::dropIfExists('member_categories');
    }
};
