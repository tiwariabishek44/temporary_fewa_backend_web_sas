<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Step 1: Add period_months to membership_types
        Schema::table('membership_types', function (Blueprint $table): void {
            if (! Schema::hasColumn('membership_types', 'period_months')) {
                $table->unsignedSmallInteger('period_months')
                    ->default(12)
                    ->after('default_renewal_charge');
            }
        });

        // Step 2: Backfill period_months from pricing_plans (lowest order_index per type wins)
        if (Schema::hasTable('pricing_plans')) {
            $backfill = DB::table('pricing_plans')
                ->select('membership_type_id', 'period_months', 'amount_npr')
                ->whereIn('id', function ($query): void {
                    $query->select(DB::raw('MIN(id)'))
                        ->from('pricing_plans')
                        ->where('is_active', true)
                        ->groupBy('membership_type_id');
                })
                ->get();

            foreach ($backfill as $row) {
                $updates = ['period_months' => $row->period_months];

                // Also sync default_renewal_charge if it's 0 but plan has a real amount
                $type = DB::table('membership_types')->find($row->membership_type_id);
                if ($type && (float) $type->default_renewal_charge === 0.0 && (float) $row->amount_npr > 0) {
                    $updates['default_renewal_charge'] = $row->amount_npr;
                }

                DB::table('membership_types')
                    ->where('id', $row->membership_type_id)
                    ->update($updates);
            }
        }

        // Step 3: Drop pricing_plan foreign keys from related tables
        Schema::table('memberships', function (Blueprint $table): void {
            if (Schema::hasColumn('memberships', 'pricing_plan_id')) {
                // Drop the foreign key first
                $table->dropForeign(['pricing_plan_id']);
                $table->dropColumn('pricing_plan_id');
            }
        });

        Schema::table('membership_requests', function (Blueprint $table): void {
            if (Schema::hasColumn('membership_requests', 'requested_plan_id')) {
                $table->dropForeign(['requested_plan_id']);
                $table->dropColumn('requested_plan_id');
            }
        });

        Schema::table('members', function (Blueprint $table): void {
            if (Schema::hasColumn('members', 'current_pricing_plan_id')) {
                if ($this->hasForeignKey('members', 'current_pricing_plan_id')) {
                    $table->dropForeign(['current_pricing_plan_id']);
                }
                $table->dropColumn('current_pricing_plan_id');
            }
        });

        // Step 4: Drop pricing_plans table
        Schema::dropIfExists('pricing_plans');

        // Step 5: Drop 'mixed' from payment_mode (collapse to free/paid only)
        // Types currently set to 'mixed' become 'paid' (safe default)
        DB::table('membership_types')
            ->where('payment_mode', 'mixed')
            ->update(['payment_mode' => 'paid']);
    }

    public function down(): void
    {
        // Re-create pricing_plans table
        if (! Schema::hasTable('pricing_plans')) {
            Schema::create('pricing_plans', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('membership_type_id')->constrained()->cascadeOnDelete();
                $table->string('name_en');
                $table->string('name_ne')->nullable();
                $table->decimal('amount_npr', 12, 2);
                $table->unsignedSmallInteger('period_months')->default(12);
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('order_index')->default(100)->index();
                $table->text('notes_en')->nullable();
                $table->text('notes_ne')->nullable();
                $table->timestamps();
                $table->index(['membership_type_id', 'is_active']);
            });
        }

        // Re-add FKs
        Schema::table('members', function (Blueprint $table): void {
            if (! Schema::hasColumn('members', 'current_pricing_plan_id')) {
                $table->foreignId('current_pricing_plan_id')
                    ->nullable()
                    ->constrained('pricing_plans')
                    ->nullOnDelete();
            }
        });

        Schema::table('membership_requests', function (Blueprint $table): void {
            if (! Schema::hasColumn('membership_requests', 'requested_plan_id')) {
                $table->foreignId('requested_plan_id')
                    ->nullable()
                    ->after('membership_type_id')
                    ->constrained('pricing_plans')
                    ->nullOnDelete();
            }
        });

        Schema::table('memberships', function (Blueprint $table): void {
            if (! Schema::hasColumn('memberships', 'pricing_plan_id')) {
                $table->foreignId('pricing_plan_id')
                    ->nullable()
                    ->after('membership_type_id')
                    ->constrained('pricing_plans')
                    ->nullOnDelete();
            }
        });

        // Re-seed pricing_plans from membership_types
        $types = DB::table('membership_types')->get();
        foreach ($types as $type) {
            DB::table('pricing_plans')->insert([
                'membership_type_id' => $type->id,
                'name_en' => $type->name_en.' Default',
                'amount_npr' => $type->default_renewal_charge ?? 0,
                'period_months' => $type->period_months ?? 12,
                'is_active' => true,
                'order_index' => 10,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('membership_types', function (Blueprint $table): void {
            if (Schema::hasColumn('membership_types', 'period_months')) {
                $table->dropColumn('period_months');
            }
        });
    }

    private function hasForeignKey(string $table, string $column): bool
    {
        try {
            $foreignKeys = Schema::getForeignKeys($table);
            foreach ($foreignKeys as $key) {
                if (in_array($column, $key['columns'])) {
                    return true;
                }
            }
        } catch (\Throwable) {
            // Fallback: assume it exists
            return true;
        }

        return false;
    }
};
