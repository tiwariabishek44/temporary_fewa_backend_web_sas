<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_todos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->constrained('admin_users')->cascadeOnDelete();
            $table->string('title');
            $table->unsignedInteger('order_index')->default(0);
            $table->enum('status', ['todo', 'done'])->default('todo');
            $table->timestamps();

            $table->index(['admin_user_id', 'status']);
            $table->index(['admin_user_id', 'order_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_todos');
    }
};
