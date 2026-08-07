<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->create('marketing_leads', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['contact', 'newsletter', 'demo_request'])->default('contact');
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->string('organization')->nullable();
            $table->text('message')->nullable();
            $table->string('locale', 5)->default('en');
            $table->string('source_page')->nullable();
            $table->enum('status', ['new', 'contacted', 'converted', 'dismissed'])->default('new');
            $table->text('notes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('type');
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('marketing_leads');
    }
};
