<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sector_pharma_dda_info', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')
                ->constrained('members')
                ->cascadeOnDelete()
                ->unique();
            $table->string('dda_license_no', 64)->nullable()->index();
            $table->string('pharmacist_in_charge_name', 255)->nullable();
            $table->string('pharmacist_in_charge_phone', 32)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sector_pharma_dda_info');
    }
};
