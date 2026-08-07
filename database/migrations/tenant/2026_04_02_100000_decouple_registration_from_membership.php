<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('registered_at')->nullable()->after('profile_completed_at');
            $table->string('membership_application_status', 20)->nullable()->after('registered_at')
                ->comment('Denormalized: null (never applied), pending, approved, rejected');
            $table->index('membership_application_status');
        });

        // Backfill registered_at from created_at for all existing users
        DB::table('users')->whereNull('registered_at')->update([
            'registered_at' => DB::raw('created_at'),
        ]);

        // Backfill membership_application_status for members
        DB::table('users')
            ->where('is_member', true)
            ->update(['membership_application_status' => 'approved']);

        // Backfill pending applications (users with non-terminal requests)
        $pendingStatuses = ['draft', 'pending_review', 'needs_more_info', 'awaiting_payment'];
        DB::table('users')
            ->where('is_member', false)
            ->whereExists(function ($query) use ($pendingStatuses) {
                $query->select(DB::raw(1))
                    ->from('membership_requests')
                    ->whereColumn('membership_requests.user_id', 'users.id')
                    ->whereIn('membership_requests.status', $pendingStatuses);
            })
            ->update(['membership_application_status' => 'pending']);

        // Backfill rejected applications (users whose latest request is rejected, no pending ones)
        DB::table('users')
            ->where('is_member', false)
            ->whereNull('membership_application_status')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('membership_requests')
                    ->whereColumn('membership_requests.user_id', 'users.id')
                    ->where('membership_requests.status', 'rejected');
            })
            ->update(['membership_application_status' => 'rejected']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['membership_application_status']);
            $table->dropColumn(['registered_at', 'membership_application_status']);
        });
    }
};
