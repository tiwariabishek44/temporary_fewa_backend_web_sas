<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->boolean('documents_pending')->default(false)->after('account_source')
                ->comment('True when member was imported without documents and still needs uploads');
            $table->foreignId('import_batch_id')->nullable()->after('documents_pending')
                ->constrained('membership_import_batches')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->dropForeign(['import_batch_id']);
            $table->dropColumn(['documents_pending', 'import_batch_id']);
        });
    }
};
