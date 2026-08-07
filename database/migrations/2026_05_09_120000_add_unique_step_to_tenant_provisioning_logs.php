<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Defensive dedupe before adding the unique index. Any historical duplicates
        // (e.g. if a step was logged twice across job retries before this migration)
        // collapse to the most recent row, which represents the latest known state.
        $duplicates = DB::connection('central')
            ->table('tenant_provisioning_logs as t1')
            ->select('t1.id')
            ->join('tenant_provisioning_logs as t2', function ($join) {
                $join->on('t1.tenant_id', '=', 't2.tenant_id')
                    ->on('t1.step', '=', 't2.step')
                    ->where('t1.id', '<', DB::raw('t2.id'));
            })
            ->pluck('t1.id');

        if ($duplicates->isNotEmpty()) {
            DB::connection('central')
                ->table('tenant_provisioning_logs')
                ->whereIn('id', $duplicates)
                ->delete();
        }

        Schema::connection('central')->table('tenant_provisioning_logs', function (Blueprint $t) {
            $t->unique(['tenant_id', 'step'], 'tenant_provisioning_logs_tenant_step_unique');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('tenant_provisioning_logs', function (Blueprint $t) {
            $t->dropUnique('tenant_provisioning_logs_tenant_step_unique');
        });
    }
};
