<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('member_code_sequences')) {
            Schema::create('member_code_sequences', function (Blueprint $table): void {
                $table->id();
                $table->char('type_code', 2);
                $table->char('yy', 2);
                $table->unsignedInteger('last_number')->default(0);
                $table->timestamps();

                $table->unique(['type_code', 'yy'], 'member_code_sequences_unique');
            });
        }

        if (! Schema::hasTable('memberships')) {
            Schema::create('memberships', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('member_id')->constrained()->cascadeOnDelete();
                $table->foreignId('membership_type_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('pricing_plan_id')->nullable()->index();
                $table->date('term_start');
                $table->date('term_end')->nullable();
                $table->enum('status', ['pending', 'active', 'expired', 'suspended'])->default('pending')->index();
                $table->foreignId('approved_by')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();

                $table->index(['member_id', 'status'], 'memberships_member_status_index');
                $table->index('term_end');
            });
        }

        Schema::table('members', function (Blueprint $table): void {
            if (! Schema::hasColumn('members', 'member_code')) {
                $table->char('member_code', 9)->nullable()->unique()->after('membership_type_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            if (Schema::hasColumn('members', 'member_code')) {
                $table->dropUnique('members_member_code_unique');
                $table->dropColumn('member_code');
            }
        });

        Schema::dropIfExists('memberships');
        Schema::dropIfExists('member_code_sequences');
    }
};
