<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add a per-member public-visibility flag. The public members directory and the
 * /members/{id} show page are driven by the `Member` row (the `publiclyListed()`
 * scope), NOT the `User` row — so account-anonymize/data-removal had no clean
 * lever to hide a person from the directory. `is_public` is that lever.
 *
 * Default `true` so every currently-visible member stays visible after the
 * migration; the removal actions flip it to `false` to de-list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            if (! Schema::hasColumn('members', 'is_public')) {
                $table->boolean('is_public')->default(true)->index()->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            if (Schema::hasColumn('members', 'is_public')) {
                $table->dropColumn('is_public');
            }
        });
    }
};
