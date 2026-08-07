<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Associates module — Phase 1 foundation.
 *
 * Promotes "associates" from a child of `home_pages` to a first-class,
 * sitewide-placeable feature with its own type taxonomy. This migration:
 *   1. creates `associate_types` (per-type placement) and `associates`,
 *   2. seeds a default "Partners" type and copies every existing
 *      `home_page_associates` row into `associates` under it (no data loss),
 *   3. drops the now-redundant `home_page_associates` table.
 *
 * down() fully reverses the move: it recreates `home_page_associates` in its
 * original shape and copies the associates back, attaching every row to the
 * tenant's single `home_pages` row, then drops the two new tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('associate_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            // One of config('associates.placements') keys. Default 'home_section'
            // mirrors the legacy behaviour (associates rendered on the home page).
            $table->string('placement')->default('home_section')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('order_index')->default(100)->index();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('associates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('associate_type_id')->constrained('associate_types')->cascadeOnDelete();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('logo_path');
            $table->string('logo_alt_en')->nullable();
            $table->string('logo_alt_ne')->nullable();
            $table->string('link_url')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('order_index')->default(100)->index();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        // ── Data migration ────────────────────────────────────────────────
        // Only migrate when the legacy table exists (every established tenant);
        // brand-new tenants provisioned after this migration won't have it.
        if (! Schema::hasTable('home_page_associates')) {
            return;
        }

        $legacy = DB::table('home_page_associates')->orderBy('order_index')->orderBy('id')->get();

        // Always create the default "Partners" bucket so the type taxonomy is
        // never empty and the legacy rows have a home.
        $now = now();
        $typeId = DB::table('associate_types')->insertGetId([
            'name_en' => 'Partners',
            'name_ne' => 'साझेदार',
            'placement' => 'home_section',
            'is_active' => true,
            'order_index' => 100,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ($legacy as $row) {
            DB::table('associates')->insert([
                'associate_type_id' => $typeId,
                'name_en' => $row->name_en,
                'name_ne' => $row->name_ne,
                'logo_path' => $row->logo_path,
                'logo_alt_en' => $row->logo_alt_en,
                'logo_alt_ne' => $row->logo_alt_ne,
                'link_url' => $row->link_url,
                'is_active' => $row->is_active,
                'order_index' => $row->order_index,
                'created_by' => $row->created_by ?? null,
                'updated_by' => $row->updated_by ?? null,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
        }

        Schema::dropIfExists('home_page_associates');
    }

    public function down(): void
    {
        // Recreate the legacy table in its original shape.
        if (! Schema::hasTable('home_page_associates')) {
            Schema::create('home_page_associates', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('home_page_id')->constrained('home_pages')->cascadeOnDelete();
                $table->string('name_en');
                $table->string('name_ne')->nullable();
                $table->string('logo_path');
                $table->string('logo_alt_en')->nullable();
                $table->string('logo_alt_ne')->nullable();
                $table->string('link_url')->nullable();
                $table->unsignedInteger('order_index')->default(100)->index();
                $table->boolean('is_active')->default(true)->index();
                $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // Copy associates back, attaching to the tenant's single home_pages row.
        // If no home page exists there is nothing meaningful to attach to, so we
        // simply skip the copy (the legacy table just stays empty).
        $homePageId = Schema::hasTable('home_pages')
            ? DB::table('home_pages')->orderBy('id')->value('id')
            : null;

        if ($homePageId && Schema::hasTable('associates')) {
            $associates = DB::table('associates')->orderBy('order_index')->orderBy('id')->get();

            foreach ($associates as $row) {
                DB::table('home_page_associates')->insert([
                    'home_page_id' => $homePageId,
                    'name_en' => $row->name_en,
                    'name_ne' => $row->name_ne,
                    'logo_path' => $row->logo_path,
                    'logo_alt_en' => $row->logo_alt_en,
                    'logo_alt_ne' => $row->logo_alt_ne,
                    'link_url' => $row->link_url,
                    'order_index' => $row->order_index,
                    'is_active' => $row->is_active,
                    'created_by' => $row->created_by ?? null,
                    'updated_by' => $row->updated_by ?? null,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }
        }

        Schema::dropIfExists('associates');
        Schema::dropIfExists('associate_types');
    }
};
