<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_method_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->cascadeOnDelete();
            $table->string('label');
            $table->string('account_name_en')->nullable();
            $table->string('account_name_ne')->nullable();
            $table->string('account_number')->nullable();
            $table->string('bank_name_en')->nullable();
            $table->string('bank_name_ne')->nullable();
            $table->string('branch_en')->nullable();
            $table->string('branch_ne')->nullable();
            $table->text('instructions_en')->nullable();
            $table->text('instructions_ne')->nullable();
            $table->foreignId('qr_code_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(10);
            $table->timestamps();

            $table->index(['payment_method_id', 'is_active']);
            $table->index('sort_order');
        });

        Schema::table('payments', function (Blueprint $table): void {
            if (! Schema::hasColumn('payments', 'payment_method_account_id')) {
                $table->foreignId('payment_method_account_id')
                    ->nullable()
                    ->after('payment_method_id')
                    ->constrained('payment_method_accounts')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            if (Schema::hasColumn('payments', 'payment_method_account_id')) {
                $table->dropConstrainedForeignId('payment_method_account_id');
            }
        });

        Schema::dropIfExists('payment_method_accounts');
    }
};
