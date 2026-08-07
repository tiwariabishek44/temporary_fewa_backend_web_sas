<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recall_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('recall_notice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('recall_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->constrained('users');
            $t->string('pharmacy_name', 255);
            $t->string('address', 500);
            $t->string('contact_no', 50);
            $t->string('email', 255);
            $t->string('contact_person_name', 255)->nullable();
            $t->string('product_name', 255);
            $t->string('batch_number', 100);
            $t->unsignedInteger('received_qty');
            $t->unsignedInteger('sold_qty');
            $t->unsignedInteger('stock_in_qty');
            $t->unsignedInteger('returned_qty')->nullable();
            $t->string('vendor', 255)->nullable();
            $t->text('remarks')->nullable();
            $t->timestamp('submitted_at');
            $t->string('ip_address', 45)->nullable();
            $t->timestamps();

            $t->index(['recall_notice_id', 'submitted_at']);
            $t->index(['user_id', 'submitted_at']);
            $t->index('batch_number');
            $t->index('submitted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recall_reports');
    }
};
