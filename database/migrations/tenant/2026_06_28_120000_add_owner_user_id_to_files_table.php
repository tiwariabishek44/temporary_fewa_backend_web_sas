<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add an explicit uploader-owner column to `files`.
 *
 * Background: `files` previously had NO column identifying the end user who
 * uploaded a private file (only `created_by`, which targets `admin_users`).
 * Authorization for registration-field (`file` type) downloads had to be
 * inferred by walking value rows back to a request's owner — a brittle path
 * that let whoever *referenced* a file id first "own" it for authz, enabling a
 * cross-applicant download IDOR (the PR#140 gap).
 *
 * `owner_user_id` records the authenticated end user (web `web` guard / mobile
 * sanctum) who uploaded a self-service file. It is nullable: admin-uploaded
 * files (admin guard, no `users` row) and all legacy rows stay null. Ownership
 * checks treat a null owner as "not owned by any applicant".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('files', function (Blueprint $table): void {
            $table->foreignId('owner_user_id')
                ->nullable()
                ->after('created_by')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table): void {
            // dropConstrainedForeignId drops both the FK + the column (and its
            // implicit index), keeping the down() fully reversible.
            $table->dropConstrainedForeignId('owner_user_id');
        });
    }
};
