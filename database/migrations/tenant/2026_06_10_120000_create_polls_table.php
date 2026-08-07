<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('polls')) {
            Schema::create('polls', function (Blueprint $table): void {
                $table->id();
                $table->string('title');
                $table->text('description')->nullable();
                // status: draft | published | closed
                $table->string('status', 20)->default('draft')->index();
                $table->unsignedInteger('max_selections')->default(1);
                $table->boolean('allow_revote')->default(false);
                $table->json('audience_filters')->nullable();
                $table->timestamp('opens_at')->nullable();
                $table->timestamp('closes_at')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->foreignId('created_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('polls');
    }
};
