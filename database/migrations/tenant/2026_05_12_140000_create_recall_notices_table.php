<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recall_notices', function (Blueprint $t) {
            $t->id();
            $t->string('title_en', 255);
            $t->string('title_ne', 255);
            $t->text('description_en')->nullable();
            $t->text('description_ne')->nullable();
            $t->string('reason_en', 500)->nullable();
            $t->string('reason_ne', 500)->nullable();
            $t->enum('status', ['draft', 'published', 'withdrawn'])->default('draft');
            $t->enum('audience_scope_at_publish', ['registered', 'members_only'])->nullable();
            $t->unsignedBigInteger('attachment_file_id')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('withdrawn_at')->nullable();
            $t->string('withdrawn_reason', 500)->nullable();
            $t->unsignedBigInteger('created_by_admin_id');
            $t->timestamps();

            $t->index(['status', 'published_at']);
            $t->index('created_by_admin_id');
            $t->foreign('attachment_file_id')->references('id')->on('files')->nullOnDelete();
            $t->foreign('created_by_admin_id')->references('id')->on('admin_users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recall_notices');
    }
};
