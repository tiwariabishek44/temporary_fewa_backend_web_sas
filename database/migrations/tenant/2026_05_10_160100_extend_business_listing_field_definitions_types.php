<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE business_listing_field_definitions MODIFY COLUMN type ENUM('text','email','number','select','image','url','textarea','phone') NOT NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE business_listing_field_definitions MODIFY COLUMN type ENUM('text','email','number','select','image') NOT NULL");
    }
};
