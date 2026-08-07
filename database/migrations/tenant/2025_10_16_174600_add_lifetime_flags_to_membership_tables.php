<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_types', function (Blueprint $table): void {
            if (! Schema::hasColumn('membership_types', 'is_lifetime')) {
                $table->boolean('is_lifetime')->default(false)->after('is_active');
                $table->index('is_lifetime', 'membership_types_is_lifetime_index');
            }
        });

        Schema::table('members', function (Blueprint $table): void {
            if (! Schema::hasColumn('members', 'is_lifetime')) {
                $table->boolean('is_lifetime')->default(false)->after('current_pricing_plan_id');
                $table->index('is_lifetime', 'members_is_lifetime_index');
            }
        });

        Schema::table('memberships', function (Blueprint $table): void {
            if (! Schema::hasColumn('memberships', 'is_lifetime')) {
                $table->boolean('is_lifetime')->default(false)->after('term_end');
                $table->index('is_lifetime', 'memberships_is_lifetime_index');
            }
        });

        $this->backfillLifetimeFlags();
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            if (Schema::hasColumn('memberships', 'is_lifetime')) {
                $table->dropIndex('memberships_is_lifetime_index');
                $table->dropColumn('is_lifetime');
            }
        });

        Schema::table('members', function (Blueprint $table): void {
            if (Schema::hasColumn('members', 'is_lifetime')) {
                $table->dropIndex('members_is_lifetime_index');
                $table->dropColumn('is_lifetime');
            }
        });

        Schema::table('membership_types', function (Blueprint $table): void {
            if (Schema::hasColumn('membership_types', 'is_lifetime')) {
                $table->dropIndex('membership_types_is_lifetime_index');
                $table->dropColumn('is_lifetime');
            }
        });
    }

    private function backfillLifetimeFlags(): void
    {
        // Detect membership types that should be lifetime (code 22 or any pricing plan with 0 period)
        $lifetimeTypeIds = DB::table('membership_types')
            ->leftJoin('pricing_plans', 'pricing_plans.membership_type_id', '=', 'membership_types.id')
            ->where(function ($query): void {
                $query->where('membership_types.code_numeric', '22')
                    ->orWhere('pricing_plans.period_months', 0);
            })
            ->pluck('membership_types.id')
            ->unique();

        if ($lifetimeTypeIds->isNotEmpty()) {
            DB::table('membership_types')
                ->whereIn('id', $lifetimeTypeIds)
                ->update([
                    'is_lifetime' => true,
                ]);
        }

        // Update members based on membership type or current plan
        DB::table('members')
            ->leftJoin('membership_types', 'membership_types.id', '=', 'members.membership_type_id')
            ->leftJoin('pricing_plans', 'pricing_plans.id', '=', 'members.current_pricing_plan_id')
            ->update([
                'members.is_lifetime' => DB::raw(
                    'CASE WHEN membership_types.is_lifetime = 1 OR pricing_plans.period_months = 0 THEN 1 ELSE 0 END'
                ),
            ]);

        // Update memberships based on type, plan or null term_end
        DB::table('memberships')
            ->leftJoin('membership_types', 'membership_types.id', '=', 'memberships.membership_type_id')
            ->leftJoin('pricing_plans', 'pricing_plans.id', '=', 'memberships.pricing_plan_id')
            ->update([
                'memberships.is_lifetime' => DB::raw(
                    'CASE WHEN membership_types.is_lifetime = 1 OR pricing_plans.period_months = 0 OR memberships.term_end IS NULL THEN 1 ELSE 0 END'
                ),
            ]);
    }
};
