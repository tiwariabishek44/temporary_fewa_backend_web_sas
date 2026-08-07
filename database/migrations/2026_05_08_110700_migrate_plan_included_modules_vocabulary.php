<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        \App\Support\Modules\TranslatePlanVocabulary::run();
    }

    public function down(): void
    {
        $rows = DB::connection('central')->table('plan_migration_backup')->get();
        foreach ($rows as $row) {
            DB::connection('central')->table('plans')->where('id', $row->plan_id)->update([
                'included_modules' => $row->original_included_modules,
            ]);
        }
    }
};
