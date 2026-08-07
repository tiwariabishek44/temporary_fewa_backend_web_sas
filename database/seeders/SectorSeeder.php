<?php

namespace Database\Seeders;

use App\Models\Sector;
use Illuminate\Database\Seeder;

class SectorSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['key' => 'generic',     'name' => 'Generic / All',       'icon' => 'square-3-stack-3d', 'color' => 'gray',   'sort_order' => 0,  'description' => 'Default sector — every module is visible.',       'default_layout_key' => 'generic'],
            ['key' => 'cooperative', 'name' => 'Cooperative',         'icon' => 'user-group',         'color' => 'indigo', 'sort_order' => 10, 'description' => 'Membership-based mutual organizations.',          'default_layout_key' => 'cooperative'],
            ['key' => 'ngo',         'name' => 'NGO / Non-profit',    'icon' => 'heart',              'color' => 'rose',   'sort_order' => 20, 'description' => 'Non-profits, civil-society organizations.',       'default_layout_key' => 'federation'],
            ['key' => 'tourism',     'name' => 'Tourism',             'icon' => 'globe-asia-australia','color' => 'sky',   'sort_order' => 30, 'description' => 'Tourism boards, destinations, hospitality.',      'default_layout_key' => 'federation'],
            ['key' => 'trade',       'name' => 'Trade Association',   'icon' => 'building-office-2', 'color' => 'amber',  'sort_order' => 40, 'description' => 'Industry/trade groups and federations.',          'default_layout_key' => 'federation'],
        ];

        foreach ($rows as $row) {
            Sector::updateOrCreate(['key' => $row['key']], $row);
        }
    }
}
