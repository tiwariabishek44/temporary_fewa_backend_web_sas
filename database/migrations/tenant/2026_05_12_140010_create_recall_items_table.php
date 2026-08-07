<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recall_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('recall_notice_id')->constrained()->cascadeOnDelete();
            $t->string('medicine_name', 255);
            $t->string('batch_number', 100);
            $t->date('mfg_date');
            $t->date('exp_date');
            $t->string('manufacturer_name', 255);
            $t->string('item_reason', 500)->nullable();
            $t->unsignedSmallInteger('order_index')->default(0);
            $t->timestamps();

            $t->index(['recall_notice_id', 'order_index']);
            $t->index('batch_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recall_items');
    }
};
