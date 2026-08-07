<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Custom-domain verification support.
 *
 * `verification_token` is the random secret a tenant must publish as a DNS TXT
 * record (at `_fewaoms-verify.<domain>`) to prove ownership before the domain
 * can be marked primary/canonical. It is generated lazily when a custom domain
 * is created and never exposed for auto-verified subdomains.
 *
 * `verified_at` records when verification last succeeded (audit / re-check).
 *
 * Lives in the CENTRAL `domains` table — domains are central-DB resources.
 */
class AddVerificationTokenToDomainsTable extends Migration
{
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table): void {
            $table->string('verification_token', 64)->nullable()->after('is_verified');
            $table->timestamp('verified_at')->nullable()->after('verification_token');
        });
    }

    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table): void {
            $table->dropColumn(['verification_token', 'verified_at']);
        });
    }
}
