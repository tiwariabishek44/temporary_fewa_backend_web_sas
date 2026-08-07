<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $now = now();

        $sectorId = DB::connection('central')->table('sectors')->insertGetId([
            'key' => 'healthcare',
            'name' => 'Healthcare',
            'icon' => 'heart',
            'color' => 'emerald',
            'description' => 'Pharmacy councils, regulators, and healthcare-adjacent organizations.',
            'sort_order' => 50,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $modules = [
            'cms_pages', 'app_slider', 'media_gallery', 'members',
            'certificates', 'training', 'chats', 'admin_mailbox',
            'events', 'payments', 'professionals',
        ];

        $rows = [];
        foreach ($modules as $i => $key) {
            $rows[] = [
                'sector_id' => $sectorId,
                'module_key' => $key,
                'override_default_install' => null,
                'sort_order' => $i * 10,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::connection('central')->table('module_sector')->insert($rows);
    }

    public function down(): void
    {
        $sectorId = DB::connection('central')->table('sectors')->where('key', 'healthcare')->value('id');
        if ($sectorId) {
            DB::connection('central')->table('module_sector')->where('sector_id', $sectorId)->delete();
            DB::connection('central')->table('sectors')->where('id', $sectorId)->delete();
        }
    }
};
