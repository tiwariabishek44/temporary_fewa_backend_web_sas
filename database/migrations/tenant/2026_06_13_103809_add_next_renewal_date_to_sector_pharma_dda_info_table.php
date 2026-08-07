<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sector_pharma_dda_info', function (Blueprint $table) {
            // Optional DDA pharmacy-license renewal date. Drives the real
            // renewal countdown shown on the NCDA mobile Home card (replacing
            // the former hardcoded dummy). Nullable: members may not have set
            // it yet, in which case the mobile shows a prompt-to-add card.
            $table->date('next_renewal_date')->nullable()->after('pharmacist_in_charge_phone');
        });
    }

    public function down(): void
    {
        Schema::table('sector_pharma_dda_info', function (Blueprint $table) {
            $table->dropColumn('next_renewal_date');
        });
    }
};
