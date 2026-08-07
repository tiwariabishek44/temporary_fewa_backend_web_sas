<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $t) {
            $t->foreignId('sector_id')->nullable()->after('admin_name')->constrained('sectors')->nullOnDelete();
        });

        // Ensure 'generic' sector exists; if running before SectorSeeder, insert directly.
        $genericId = DB::connection('central')->table('sectors')->where('key', 'generic')->value('id');
        if (! $genericId) {
            DB::connection('central')->table('sectors')->insert([
                'key' => 'generic', 'name' => 'Generic / All', 'icon' => 'square-3-stack-3d',
                'color' => 'gray', 'sort_order' => 0, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $genericId = DB::connection('central')->table('sectors')->where('key', 'generic')->value('id');
        }

        DB::connection('central')->table('tenants')->whereNull('sector_id')->update(['sector_id' => $genericId]);
    }

    public function down(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $t) {
            $t->dropConstrainedForeignId('sector_id');
        });
    }
};
