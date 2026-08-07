<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE membership_type_document_requirements MODIFY COLUMN requirement VARCHAR(20) NOT NULL DEFAULT 'required'");
    }

    public function down(): void
    {
        DB::table('membership_type_document_requirements')
            ->where('requirement', 'hidden')
            ->update(['requirement' => 'optional']);

        DB::statement("ALTER TABLE membership_type_document_requirements MODIFY COLUMN requirement ENUM('required','optional') NOT NULL DEFAULT 'required'");
    }
};
