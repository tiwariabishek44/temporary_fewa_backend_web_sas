<?php
// database/migrations/tenant/2026_06_19_100500_add_product_listing_id_to_chat_messages_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->foreignId('product_listing_id')->nullable()->after('attachment_file_id')
                ->constrained('product_listings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('product_listing_id');
        });
    }
};
