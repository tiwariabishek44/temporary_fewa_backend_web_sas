<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('poll_votes')) {
            Schema::create('poll_votes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
                $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
                $table->foreignId('poll_option_id')->constrained('poll_options')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['poll_id', 'member_id', 'poll_option_id'], 'poll_votes_unique_choice');
                $table->index(['poll_id', 'member_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('poll_votes');
    }
};
