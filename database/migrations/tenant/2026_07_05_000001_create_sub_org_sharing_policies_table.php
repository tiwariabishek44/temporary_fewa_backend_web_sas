<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sub_org_sharing_policies', function (Blueprint $table) {
            $table->id();
            $table->string('module_key');                 // e.g. news, notices, events
            // direction: master_to_suborg | suborg_to_suborg | suborg_to_master
            $table->string('direction');
            // mode: allow | deny | on_approval
            $table->string('mode')->default('deny');
            $table->timestamps();
            $table->unique(['module_key', 'direction']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_org_sharing_policies');
    }
};
