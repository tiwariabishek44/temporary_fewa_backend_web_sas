<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('posted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();

            $table->string('category', 32)->comment('From AlertCategoryCatalog::KEYS');
            $table->enum('severity', ['alert', 'normal'])->default('alert');
            $table->enum('status', ['pending', 'active', 'resolved', 'false_alarm', 'archived', 'hidden'])
                ->default('pending');

            $table->string('title_en', 200);
            $table->string('title_ne', 200);
            $table->text('body_en');
            $table->text('body_ne');

            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('address_text', 255)->nullable();

            $table->boolean('show_phone')->default(false);
            $table->string('contact_phone', 32)->nullable()->comment('Snapshot of poster phone at publish time');

            $table->timestamp('published_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('expires_at')->nullable()->comment('Auto-archive when published_at + archive_after_days is reached');

            $table->string('hidden_reason', 255)->nullable();

            $table->softDeletes();
            $table->timestamps();

            $table->index(['status', 'published_at']);
            $table->index(['category', 'status']);
            $table->index('expires_at');
        });

        Schema::create('alert_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('alert_id')->constrained('alerts')->cascadeOnDelete();
            $table->string('path', 255)->comment('Private storage path under storage/app/private/alerts/{id}/');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['alert_id', 'sort_order']);
        });

        Schema::create('alert_audit_log', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('alert_id')->constrained('alerts')->cascadeOnDelete();
            $table->foreignId('actor_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('action', [
                'submitted', 'approved', 'hidden', 'restored',
                'marked_resolved', 'marked_false_alarm', 'edited', 'archived',
            ]);
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['alert_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_audit_log');
        Schema::dropIfExists('alert_photos');
        Schema::dropIfExists('alerts');
    }
};
