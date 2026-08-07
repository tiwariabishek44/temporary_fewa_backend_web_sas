<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        \App\Support\Modules\BackfillTenantModuleFromAppSettings::run();
    }

    public function down(): void
    {
        // No-op
    }
};
