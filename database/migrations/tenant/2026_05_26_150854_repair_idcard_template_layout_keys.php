<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('id_card_templates')) {
            return;
        }

        $validKeys = array_keys(config('id-cards.presets', []));

        if (empty($validKeys)) {
            return;
        }

        $default = in_array('horizontal-photo-left', $validKeys, true)
            ? 'horizontal-photo-left'
            : $validKeys[0];

        DB::table('id_card_templates')->orderBy('id')->each(function ($row) use ($validKeys, $default): void {
            $effective = $row->layout_key ?: $row->preset_key;
            $target = in_array($effective, $validKeys, true) ? $effective : $default;

            if ($row->layout_key !== $target) {
                DB::table('id_card_templates')
                    ->where('id', $row->id)
                    ->update([
                        'layout_key' => $target,
                        'updated_at' => now(),
                    ]);
            }
        });
    }

    public function down(): void
    {
        // No-op: data repair, reversal would re-introduce broken state.
    }
};
