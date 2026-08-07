<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Adds the circular FK forms.member_match_field_id -> form_fields.id.
    // Split out from the create_forms migration because form_fields.form_id
    // already references forms.id; this side of the circle must be added last.
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table): void {
            $table->foreign('member_match_field_id')->references('id')->on('form_fields')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('forms', function (Blueprint $table): void {
            $table->dropForeign(['member_match_field_id']);
        });
    }
};
