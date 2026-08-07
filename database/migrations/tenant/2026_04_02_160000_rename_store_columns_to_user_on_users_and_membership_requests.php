<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('store_name', 'user_name');
            $table->renameColumn('store_address', 'user_address');
            $table->renameColumn('store_lat', 'user_lat');
            $table->renameColumn('store_lng', 'user_lng');
        });

        Schema::table('membership_requests', function (Blueprint $table) {
            $table->renameColumn('store_name', 'user_name');
            $table->renameColumn('store_address', 'user_address');
            $table->renameColumn('store_lat', 'user_lat');
            $table->renameColumn('store_lng', 'user_lng');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('user_name', 'store_name');
            $table->renameColumn('user_address', 'store_address');
            $table->renameColumn('user_lat', 'store_lat');
            $table->renameColumn('user_lng', 'store_lng');
        });

        Schema::table('membership_requests', function (Blueprint $table) {
            $table->renameColumn('user_name', 'store_name');
            $table->renameColumn('user_address', 'store_address');
            $table->renameColumn('user_lat', 'store_lat');
            $table->renameColumn('user_lng', 'store_lng');
        });
    }
};
